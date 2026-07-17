<?php
// ════════════════════════════════════════
// 로그 수집 - os 코드 인젝션 용
// ════════════════════════════════════════
$logDir = __DIR__ . '/../logs';
$logFile = $logDir . '/fds_access.log';

if (!is_dir($logDir)) mkdir($logDir, 0777, true);

$logEntry = sprintf("[%s] IP: %s | Action: %s\n", 
    date('Y-m-d H:i:s'), 
    $_SERVER['REMOTE_ADDR'], 
    $_GET['action'] ?? 'unknown'
);
file_put_contents($logFile, $logEntry, FILE_APPEND);


// ════════════════════════════════════════
// admin.php — 관리자 API
// ════════════════════════════════════════
require_once __DIR__ . '/config.php';

$sess = requireAuth();
if ($sess['role'] !== 'admin') jsonErr('관리자 권한이 필요합니다.', 403);

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

// ── 대시보드 통계 ─────────────────────────────
if ($action === 'stats') {
    $db = getDB();

    $userCount = $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $txCount   = $db->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
    $txVolume  = $db->query('SELECT COALESCE(SUM(amount),0) FROM transactions WHERE status="success"')->fetchColumn();
    $fdsCount  = $db->query('SELECT COUNT(*) FROM fds_log WHERE flagged=1')->fetchColumn();
    $boardCount= $db->query('SELECT COUNT(*) FROM board')->fetchColumn();

    // 최근 7일 일별 거래량
    $daily = $db->query('
        SELECT DATE(created_at) as day, COUNT(*) as cnt, COALESCE(SUM(amount),0) as vol
        FROM transactions
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY day ASC
    ')->fetchAll();

    // 최근 가입자
    $recentUsers = $db->query('
        SELECT id, username, email, role, created_at FROM users
        ORDER BY created_at DESC LIMIT 5
    ')->fetchAll();

    jsonOk([
        'user_count'   => (int)$userCount,
        'tx_count'     => (int)$txCount,
        'tx_volume'    => (float)$txVolume,
        'fds_count'    => (int)$fdsCount,
        'board_count'  => (int)$boardCount,
        'daily_tx'     => $daily,
        'recent_users' => $recentUsers,
    ]);
}

// ── 회원 목록 ─────────────────────────────────
if ($action === 'users') {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 15;
    $offset  = ($page - 1) * $perPage;
    $search  = trim($_GET['q'] ?? '');

    if ($search) {
        $stmt = getDB()->prepare('
            SELECT u.*, a.account_number, a.balance
            FROM users u LEFT JOIN accounts a ON u.id = a.user_id
            WHERE u.username LIKE ? OR u.email LIKE ?
            ORDER BY u.created_at DESC LIMIT ? OFFSET ?
        ');
        $stmt->execute(["%$search%", "%$search%", $perPage, $offset]);
        $total = getDB()->prepare('SELECT COUNT(*) FROM users WHERE username LIKE ? OR email LIKE ?');
        $total->execute(["%$search%", "%$search%"]);
    } else {
        $stmt = getDB()->prepare('
            SELECT u.*, a.account_number, a.balance
            FROM users u LEFT JOIN accounts a ON u.id = a.user_id
            ORDER BY u.created_at DESC LIMIT ? OFFSET ?
        ');
        $stmt->execute([$perPage, $offset]);
        $total = getDB()->query('SELECT COUNT(*) FROM users');
    }

    jsonOk([
        'users' => $stmt->fetchAll(),
        'total' => (int)$total->fetchColumn(),
        'page'  => $page,
    ]);
}

// ── 회원 상태 변경 (잠금/활성화) ───────────────
if ($action === 'user_status' && $method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $userId = (int)($body['user_id'] ?? 0);
    $status = $body['status'] ?? '';
    if (!in_array($status, ['active', 'locked'])) jsonErr('잘못된 상태값입니다.');
    if ($userId === $sess['user_id']) jsonErr('자기 자신의 상태는 변경할 수 없습니다.');

    getDB()->prepare('UPDATE users SET role = ? WHERE id = ?')
           ->execute([$status === 'locked' ? 'locked' : 'user', $userId]);
    jsonOk(['message' => '상태가 변경되었습니다.']);
}

// ── 회원 삭제 ─────────────────────────────────
if ($action === 'delete_user' && $method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $userId = (int)($body['user_id'] ?? 0);
    if ($userId === $sess['user_id']) jsonErr('자기 자신은 삭제할 수 없습니다.');

    getDB()->prepare('DELETE FROM accounts WHERE user_id = ?')->execute([$userId]);
    getDB()->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
    jsonOk(['message' => '회원이 삭제되었습니다.']);
}

// ── 전체 거래 내역 ────────────────────────────
if ($action === 'transactions') {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 20;
    $offset  = ($page - 1) * $perPage;
    $filter  = $_GET['filter'] ?? 'all'; // all | flagged

    if ($filter === 'flagged') {
        $stmt = getDB()->prepare('
            SELECT t.*, u.username
            FROM transactions t
            LEFT JOIN accounts a ON t.from_account = a.account_number
            LEFT JOIN users u ON a.user_id = u.id
            JOIN fds_log f ON f.user_id = u.id AND f.action = "transfer" AND f.flagged = 1
            ORDER BY t.created_at DESC LIMIT ? OFFSET ?
        ');
    } else {
        $stmt = getDB()->prepare('
            SELECT t.*, u.username
            FROM transactions t
            LEFT JOIN accounts a ON t.from_account = a.account_number
            LEFT JOIN users u ON a.user_id = u.id
            ORDER BY t.created_at DESC LIMIT ? OFFSET ?
        ');
    }
    $stmt->execute([$perPage, $offset]);

    $total = getDB()->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
    jsonOk([
        'transactions' => $stmt->fetchAll(),
        'total'        => (int)$total,
        'page'         => $page,
    ]);
}

// ── FDS 로그 ──────────────────────────────────
if ($action === 'fds') {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 20;
    $offset  = ($page - 1) * $perPage;
    $flagged = $_GET['flagged'] ?? ''; // 1 = 위험만

    if ($flagged === '1') {
        $stmt = getDB()->prepare('
            SELECT f.*, u.username FROM fds_log f
            LEFT JOIN users u ON f.user_id = u.id
            WHERE f.flagged = 1
            ORDER BY f.created_at DESC LIMIT ? OFFSET ?
        ');
        $total = getDB()->query('SELECT COUNT(*) FROM fds_log WHERE flagged=1')->fetchColumn();
    } else {
        $stmt = getDB()->prepare('
            SELECT f.*, u.username FROM fds_log f
            LEFT JOIN users u ON f.user_id = u.id
            ORDER BY f.created_at DESC LIMIT ? OFFSET ?
        ');
        $total = getDB()->query('SELECT COUNT(*) FROM fds_log')->fetchColumn();
    }
    $stmt->execute([$perPage, $offset]);

    jsonOk([
        'logs'  => $stmt->fetchAll(),
        'total' => (int)$total,
        'page'  => $page,
    ]);
}


// ── 로그 출력 ──────────────
if ($action === 'monitor' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    $input = $body['command'] ?? '';

    if (!$input) jsonErr('명령어를 입력하세요.');

    // 단순 URL 인코딩은 차단
    if (preg_match('/%[0-9a-f]{2}/i', $input) && !str_contains($input, '%25')) {
        jsonErr('보안 정책: 인코딩된 문자는 사용할 수 없습니다.');
    }

    // 블랙리스트 검사
    $blacklist = ['id', 'ls', 'cat', 'python', 'flag', 'bin', 'sh'];
    foreach ($blacklist as $word) {
        if (stripos($input, $word) !== false) {
            jsonErr("보안 정책: 위험한 키워드('$word')가 감지되었습니다.");
        }
    }

    $input = str_replace(['../', '..\\'], '', $input);

    // 더블인코딩은 허용
    $final_input = urldecode(urldecode($input)); 

    $basePath = "/var/www/html/logs/";
    $limitSuffix = " | head -n 10"; 
    
    $final_cmd = "cd $basePath && " . $final_input . $limitSuffix;
    $output = shell_exec($final_cmd . " 2>&1");

    jsonOk([
        'message' => '보안 정밀 진단 완료',
        'output' => $output
    ]);
}
// =============================================================


// ── 게시판 목록 + 삭제 ────────────────────────
if ($action === 'board') {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 15;
    $offset  = ($page - 1) * $perPage;

    $stmt = getDB()->prepare('
        SELECT b.*, u.username FROM board b
        LEFT JOIN users u ON b.user_id = u.id
        ORDER BY b.created_at DESC LIMIT ? OFFSET ?
    ');
    $stmt->execute([$perPage, $offset]);
    $total = getDB()->query('SELECT COUNT(*) FROM board')->fetchColumn();

    jsonOk([
        'posts' => $stmt->fetchAll(),
        'total' => (int)$total,
        'page'  => $page,
    ]);
}

if ($action === 'delete_post' && $method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $postId = (int)($body['post_id'] ?? 0);
    getDB()->prepare('DELETE FROM board WHERE id = ?')->execute([$postId]);
    jsonOk(['message' => '게시글이 삭제되었습니다.']);
}

// ── 잔액 수동 조정 ────────────────────────────
if ($action === 'adjust_balance' && $method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $userId = (int)($body['user_id'] ?? 0);
    $amount = (float)($body['amount'] ?? 0);
    $reason = trim($body['reason'] ?? '관리자 조정');

    if ($amount == 0) jsonErr('금액을 입력하세요.');

    $db = getDB();
    $db->prepare('UPDATE accounts SET balance = balance + ? WHERE user_id = ?')
       ->execute([$amount, $userId]);

    // FDS 로그
    $db->prepare('INSERT INTO fds_log (user_id, action, ip_address, amount, risk_score, flagged, reason) VALUES (?,?,?,?,?,?,?)')
       ->execute([$userId, 'admin_adjust', $_SERVER['REMOTE_ADDR'], abs($amount), 0, 0, $reason]);

    jsonOk(['message' => '잔액이 조정되었습니다.']);
}

jsonErr('잘못된 요청입니다.');