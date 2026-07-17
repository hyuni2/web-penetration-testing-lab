<?php
// csp 추가
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:;");
require_once __DIR__ . '/config.php';

$sess   = requireAuth();
$userId = $sess['user_id'];
$ip     = $_SERVER['REMOTE_ADDR'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonErr('POST 요청만 허용됩니다.');

// 🚨 [보안 취약점 고의 생성] CSRF 공격(HTML Form)을 허용하기 위해 $_POST 데이터도 수용합니다.
$body    = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$toAcc   = trim($body['to_account'] ?? '');
// ✅ [XSS 방어] htmlspecialchars + trim 적용
$toName  = htmlspecialchars(trim($body['to_name'] ?? ''), ENT_QUOTES, 'UTF-8');
$amount  = (int)($body['amount']    ?? 0);
// ✅ [XSS 방어] htmlspecialchars + trim 적용
$memo    = htmlspecialchars(trim($body['memo']    ?? ''), ENT_QUOTES, 'UTF-8');
$bank    = trim($body['bank']       ?? '');
$receiptUrl = $body['receipt_url'] ?? '';

if (!$toAcc || !$toName) jsonErr('수취 계좌, 이름을 입력하세요.');

// 🚨 [보안 취약점 고의 생성] W-18 서버 측 요청 위조(SSRF)
// 사용자가 제공한 URL에 대해 어떠한 검증(도메인 제한 등) 없이 서버가 직접 요청을 보냅니다.
if ($receiptUrl) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $receiptUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 2);
    $ssrfResult = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // 공격자가 내부망 응답을 확인할 수 있도록 결과를 에러 메시지에 노출함 (Error-Based SSRF 유도)
    if ($ssrfResult === false) {
        // 취약점: 연결 실패 시 상세 이유를 보여줌
    } else if (strpos($receiptUrl, 'localhost') !== false || strpos($receiptUrl, '127.0.0.1') !== false || strpos($receiptUrl, 'redis') !== false) {
        // 내부망 접근 성공 시 응답 일부를 보여줌 (실습용)
        $debugMsg = " [SSRF Debug] Internal Resource Accessed. Response Code: " . $httpCode;
    }
}
// 🚨 [보안 취약점 고의 생성] 프로세스 검증 누락: 금액($amount)에 대한 유효성(음수 등) 검증을 제거했습니다.

$redis = getRedis();

// ════════════════════════
// FDS 검사
// ════════════════════════

// 1. 분당 송금 횟수 (🚨 Race Condition 취약점 생성)
$rateKey = "fds:tx_rate:{$userId}:" . date('YmdHi');
$currentCnt = (int)($redis->get($rateKey) ?: 0); // 현재 카운트 읽기

if ($currentCnt >= FDS_TX_PER_MINUTE) {
    fdsLog($userId, 'rate_limit', $ip, $amount, 80, 1, '분당 송금 횟수 초과');
    jsonErr('분당 송금 횟수(3회)를 초과했습니다. 잠시 후 다시 시도하세요.', 429);
}

// 🚨 취약점: 위에서 체크한 후 여기서 숫자를 올리기 전에 다른 요청이 들어오면 체크를 통과함
$redis->set($rateKey, $currentCnt + 1);
$redis->expire($rateKey, 60);

// 2. 일일 한도
$dailyKey   = "fds:daily:{$userId}:" . date('Ymd');
$dailyTotal = (int)($redis->get($dailyKey) ?? 0);
// 🚨 [보안 취약점 고의 생성] 음수 금액에 대한 한도 체크 로직을 우회하도록 수정 (절댓값 처리 누락)
if ($amount > 0 && $dailyTotal + $amount > FDS_DAILY_MAX) {
    fdsLog($userId, 'daily_limit', $ip, $amount, 90, 1, '일일 한도 초과');
    jsonErr('일일 송금 한도를 초과했습니다.');
}

// 3. 야간 고액 송금 (23:00 ~ 06:00, 100만원 이상)
$hour = (int)date('H');
if (($hour >= 23 || $hour < 6) && $amount >= 1000000) {
    fdsLog($userId, 'night_transfer', $ip, $amount, 70, 1, '야간 고액 송금');
    jsonErr('야간(23시~06시)에는 100만원 이상 송금이 제한됩니다.');
}

// 4. 고액 거래 플래그 (500만원 이상 — 허용하되 로그)
$flagged    = 0;
$riskScore  = 10;
$flagReason = '';
if ($amount >= FDS_SUSPICIOUS_AMOUNT) {
    $flagged    = 1;
    $riskScore  = 60;
    $flagReason = '고액 송금 모니터링';
    $redis->lpush('fds:alert_queue', json_encode([
        'user_id' => $userId, 'amount' => $amount,
        'to_acc'  => $toAcc,  'ip'     => $ip,
        'time'    => date('Y-m-d H:i:s'),
    ]));
    $redis->ltrim('fds:alert_queue', 0, 999);
}

// ════════════════════════
// DB 트랜잭션
// ════════════════════════
$db = getDB();
try {
    $db->beginTransaction();

    // 출금 계좌 잔액 확인 (동시성 제어 제거됨)
    $stmt = $db->prepare('SELECT id, balance, account_number FROM accounts WHERE user_id = ?');
    $stmt->execute([$userId]);
    $myAcc = $stmt->fetch();

    if (!$myAcc)                          { $db->rollBack(); jsonErr('계좌 정보를 찾을 수 없습니다.'); }
    // [취약점 고의 생성] 잔액 검증 로직 제거
    // if ($myAcc['balance'] < $amount)      { $db->rollBack(); jsonErr('잔액이 부족합니다.'); }
    if ($myAcc['account_number'] === $toAcc) { $db->rollBack(); jsonErr('자신의 계좌로는 송금할 수 없습니다.'); }

    // 잔액 차감
    $db->prepare('UPDATE accounts SET balance = balance - ? WHERE user_id = ?')
       ->execute([$amount, $userId]);

    // 수취 계좌가 같은 DB 내에 있으면 입금 처리
    $toStmt = $db->prepare('SELECT user_id FROM accounts WHERE account_number = ?');
    $toStmt->execute([$toAcc]);
    $toAccRow = $toStmt->fetch();
    if ($toAccRow) {
        $db->prepare('UPDATE accounts SET balance = balance + ? WHERE account_number = ?')
           ->execute([$amount, $toAcc]);
    }

    // 🚨 [보안 취약점 고의 생성] SQL 인젝션 공격이 가능하도록 문자열 결합 방식으로 변경합니다.
    $m_from   = $myAcc['account_number'];
    $m_to     = $toAcc;
    $m_toName = $toName;
    $m_memo   = $memo;

    $sql = "INSERT INTO transactions (from_account, to_account, to_name, amount, memo, status) " .
           "VALUES ('{$m_from}', '{$m_to}', '{$m_toName}', {$amount}, '{$m_memo}', 'success')";
    $db->exec($sql);
    $db->commit();

    // FDS 일일 누적 갱신
    $redis->incrby($dailyKey, $amount);
    $redis->expireAt($dailyKey, strtotime('tomorrow'));

    // FDS 로그 기록
    fdsLog($userId, 'transfer', $ip, $amount, $riskScore, $flagged, $flagReason ?: '정상');

    // 최신 잔액 조회
    $newBal = $db->prepare('SELECT balance FROM accounts WHERE user_id = ?');
    $newBal->execute([$userId]);
    $newBalance = $newBal->fetchColumn();

    // 세션 잔액 업데이트
    $sessData = json_decode($redis->get('sess:' . ($_COOKIE['nb_token'] ?? '')), true);
    if ($sessData) {
        $sessData['balance'] = (float)$newBalance;
        $redis->setex('sess:' . $_COOKIE['nb_token'], 3600, json_encode($sessData));
    }

    // ✅ [XSS 방어] jsonOk 출력 시 toName은 이미 htmlspecialchars 처리됨
    jsonOk([
        'message'     => "{$toName}님께 " . number_format($amount) . "원 송금 완료",
        'new_balance' => (float)$newBalance,
    ]);

} catch (Exception $e) {
    $db->rollBack();
    error_log('Transfer error: ' . $e->getMessage());
    // 🚨 [보안 취약점 고의 생성] 예외 처리 미흡을 통한 정보 노출 (Detailed Error Message)
    jsonErr('송금 처리 중 오류 발생: ' . $e->getMessage(), 500);
}

// ── FDS 로그 헬퍼 ─────────────────────────────
function fdsLog(int $userId, string $action, string $ip, int $amount, int $risk, int $flagged, string $reason): void {
    try {
        getDB()->prepare('INSERT INTO fds_log (user_id, action, ip_address, amount, risk_score, flagged, reason) VALUES (?,?,?,?,?,?,?)')
               ->execute([$userId, $action, $ip, $amount, $risk, $flagged, $reason]);
    } catch (Exception $e) {
        error_log('FDS log error: ' . $e->getMessage());
    }
}
