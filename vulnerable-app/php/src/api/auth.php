<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ════════════════════════
// POST /api/auth.php?action=login
// ════════════════════════
if ($method === 'POST' && $action === 'login') {
    $body     = json_decode(file_get_contents('php://input'), true);
    $username = trim($body['username'] ?? '');
    $password = $body['password'] ?? '';
    $ip       = $_SERVER['REMOTE_ADDR'];

    if (!$username || !$password) jsonErr('아이디와 비밀번호를 입력하세요.');

    // FDS: 로그인 잠금 체크
    $lockKey = "fds:login_fail:{$ip}:{$username}";
    $failCnt = (int)(getRedis()->get($lockKey) ?? 0);
    if ($failCnt >= FDS_LOGIN_FAIL_LIMIT) {
        $ttl = getRedis()->ttl($lockKey);
        jsonErr("로그인이 잠겼습니다. {$ttl}초 후 다시 시도하세요.", 429);
    }

    $sql = "SELECT * FROM users WHERE username = '$username' AND password = '$password'";

    try {
        $user = getDB()->query($sql)->fetch();
    } catch (Exception $e) {
        jsonErr("SQL Error: " . $e->getMessage());
    }

    if (!$user) {
        // FDS: 실패 카운트 증가
        getRedis()->incr($lockKey);
        getRedis()->expire($lockKey, FDS_LOGIN_LOCK_SEC);
        $remain = FDS_LOGIN_FAIL_LIMIT - ((int)getRedis()->get($lockKey));
        jsonErr("아이디 또는 비밀번호가 올바르지 않습니다. (잔여 시도: {$remain}회)");
    }

    // FDS: 성공 시 카운터 초기화
    getRedis()->del($lockKey);

    // 계좌 조회
    $accStmt = getDB()->prepare('SELECT * FROM accounts WHERE user_id = ?');
    $accStmt->execute([$user['id']]);
    $account = $accStmt->fetch();

    // 세션 생성
    $token = bin2hex(random_bytes(32));
    $sessData = json_encode([
        'user_id'    => $user['id'],
        'username'   => $user['username'],
        'name'       => $user['username'],
        'email'      => $user['email'],
        'phone'      => $user['phone'] ?? '',
        'role'       => $user['role'],
        'account_no' => $account['account_number'] ?? '',
        'balance'    => $account['balance'] ?? 0,
        'ip'         => $ip,
        'created'    => time(),
    ]);

    // 프론트엔드 타이머(10분)와 동일하게 600초 유지
    getRedis()->setex('sess:' . $token, 600, $sessData);

    // 쿠키 설정
    setcookie('nb_token', $token, [
        'expires'  => time() + 600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    setcookie('user_id', $user['id'], time() + 600, '/');
    setcookie('role', $user['role'], time() + 600, '/');

    jsonOk([
        'user' => [
            'id'             => $user['id'],
            'username'       => $user['username'],
            'email'          => $user['email'],
            'phone'          => $user['phone'] ?? '',
            'role'           => $user['role'],
            'account_no'     => $account['account_number'] ?? '',
            'balance'        => (float)($account['balance'] ?? 0),
            'joined'         => $user['created_at'],
            'postcode'       => $user['postcode'] ?? '',
            'address'        => $user['address'] ?? '',
            'address_detail' => $user['address_detail'] ?? '',
        ]
    ]);
}

// ════════════════════════
// POST /api/auth.php?action=register
// ════════════════════════
if ($method === 'POST' && $action === 'register') {
    $body     = json_decode(file_get_contents('php://input'), true);
    $username = trim($body['username'] ?? '');
    $password = $body['password'] ?? '';
    $email    = trim($body['email'] ?? '');
    $address2 = $body['address_detail'] ?? '';

    if (!$username || !$password || !$email) {
        jsonErr('모든 항목을 입력해주세요.');
        exit;
    }

    // 'admin' 문자열 필터링 (대소문자 무관)
    if (preg_match('/admin/i', $address2)) {
        jsonErr("보안 정책: 'admin' 계정 권한을 직접 입력할 수 없습니다.");
        exit;
    }

    $db = getDB();
    try {
        if (!$db->inTransaction()) $db->beginTransaction();

        $query = "INSERT INTO users (username, password, email, phone, postcode, address, address_detail, role) 
                  VALUES ('$username', '$password', '$email', '010-0000-0000', '12345', '서울', '$address2', 'user')";

        $result = $db->query($query);

        if ($result) {
            $db->commit();
            jsonOk(['message' => '회원가입 성공']);
        } else {
            throw new Exception("Query Failed");
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $errorMsg = $e->getMessage();

        // 공격 키워드 감지 및 Hex 힌트
        if (strpos($address2, ';') !== false || stripos($address2, 'select') !== false) {
            jsonErr("오류: '{$address2}' 이후의 컬럼 값이 올바르지 않습니다. (Next Column: Expected '72 6f 6c 65' metadata)");
        } 
        else if (stripos($address2, 'role') !== false) {
            jsonErr("시스템 경고: 'role' 컬럼에 대한 비정상적인 접근이 감지되었습니다.");
        }
        // 일반 구문 오류
        else if (strpos($errorMsg, 'SQL syntax') !== false) {
            jsonErr("데이터베이스 오류가 발생했습니다. 입력을 확인하세요.");
        } 
        else {
            jsonErr("DB Error: " . $errorMsg);
        }
    }
    exit;
}

// ════════════════════════
// POST /api/auth.php?action=reset_password
// 아이디 + 이메일 일치 확인 후 비밀번호 즉시 변경
// ════════════════════════
if ($method === 'POST' && $action === 'reset_password') {
    $body         = json_decode(file_get_contents('php://input'), true);
    $username     = trim($body['username']     ?? '');
    $email        = trim($body['email']        ?? '');
    $new_password = $body['new_password']      ?? '';
    $ip           = $_SERVER['REMOTE_ADDR'];

    // ── 입력값 검증 ──────────────────────────
    if (!$username || !$email || !$new_password) {
        jsonErr('모든 항목을 입력해주세요.');
    }
    if (strlen($new_password) < 6) {
        jsonErr('비밀번호는 6자 이상이어야 합니다.');
    }

    // ── FDS: 비밀번호 찾기 시도 횟수 제한 ──────
    // IP + username 기준으로 10분 내 5회 초과 시 잠금
    $fpLockKey = "fds:fp_fail:{$ip}:{$username}";
    $fpFailCnt = (int)(getRedis()->get($fpLockKey) ?? 0);
    if ($fpFailCnt >= 5) {
        $ttl = getRedis()->ttl($fpLockKey);
        jsonErr("잠시 후 다시 시도해주세요. ({$ttl}초 후 가능)", 429);
    }

    // ── 아이디 + 이메일 일치 확인 ───────────────
    $stmt = getDB()->prepare('SELECT id FROM users WHERE username = ? AND email = ?');
    $stmt->execute([$username, $email]);
    $user = $stmt->fetch();

    if (!$user) {
        // 실패 카운트 증가 (10분 잠금)
        getRedis()->incr($fpLockKey);
        getRedis()->expire($fpLockKey, 600);
        $remain = 5 - (int)getRedis()->get($fpLockKey);
        jsonErr("아이디 또는 이메일이 일치하지 않습니다. (잔여 시도: {$remain}회)");
    }

    // ── 비밀번호 변경 ────────────────────────
    $upStmt = getDB()->prepare('UPDATE users SET password = ? WHERE id = ?');
    $upStmt->execute([$new_password, $user['id']]);

    // 성공 시 실패 카운터 초기화
    getRedis()->del($fpLockKey);


    jsonOk(['message' => '비밀번호가 변경되었습니다.']);
}

// ════════════════════════
// POST /api/auth.php?action=test_webhook
// 🚨 [보안 취약점 고의 생성] 개발자 웹훅 테스트 (SSRF)
// ════════════════════════
if ($method === 'POST' && $action === 'test_webhook') {
    $sess = requireAuth();
    $body = json_decode(file_get_contents('php://input'), true);
    $url  = $body['webhook_url'] ?? '';

    if (!$url) jsonErr('Webhook URL을 입력하세요.');

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    // Webhook 테스트용 더미 데이터 전송
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['event' => 'ping', 'timestamp' => time()]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

    $response = curl_exec($ch);
    $info     = curl_getinfo($ch);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($error) {
        // 취약점: 상세 에러 메시지를 노출하여 내부망 상태 추측 허용
        jsonErr("Endpoint Connection Failed: " . $error);
    }

    // 성공 시 또는 응답이 있을 시 정보 노출 (실습을 위해 응답 본문 일부 포함)
    jsonOk([
        'message' => 'Webhook 엔드포인트에 성공적으로 ping을 전송했습니다.',
        'debug_info' => [
            'http_code'    => $info['http_code'],
            'content_type' => $info['content_type'],
            'url'          => $url,
            'response'     => mb_strimwidth($response, 0, 500, '... [More]') 
        ]
    ]);
}

// ════════════════════════
// POST /api/auth.php?action=logout
// ════════════════════════
if ($method === 'POST' && $action === 'logout') {
    $token = $_COOKIE['nb_token'] ?? '';
    if ($token) {
        getRedis()->del('sess:' . $token);
        setcookie('nb_token', '', time() - 3600, '/');
    }
    jsonOk(['message' => '로그아웃 되었습니다.']);
}

// ════════════════════════
// GET /api/auth.php?action=me
// ════════════════════════
if ($method === 'GET' && $action === 'me') {
    $sess = requireAuth();
    // 최신 잔액 조회
    $stmt = getDB()->prepare('SELECT balance FROM accounts WHERE user_id = ?');
    $stmt->execute([$sess['user_id']]);
    $acc = $stmt->fetch();
    $sess['balance'] = (float)($acc['balance'] ?? 0);
    jsonOk(['user' => $sess]);
}

// ════════════════════════
// POST /api/auth.php?action=verify_password
// 마이페이지 진입 전 비밀번호 재확인
// ════════════════════════
if ($method === 'POST' && $action === 'verify_password') {
    $sess     = requireAuth();
    $body     = json_decode(file_get_contents('php://input'), true);
    $password = $body['password'] ?? '';

    if (!$password) jsonErr('비밀번호를 입력하세요.');

    $stmt = getDB()->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([$sess['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['password'] !== $password) {
        jsonErr('비밀번호가 올바르지 않습니다.');
    }

    jsonOk(['message' => '인증 성공']);
}

jsonErr('잘못된 요청입니다.');
