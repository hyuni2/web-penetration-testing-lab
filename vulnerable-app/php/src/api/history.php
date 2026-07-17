<?php
// ════════════════════════════════════════
// history.php — 거래 내역
// GET /api/history.php?filter=all|in|out&page=1
// ════════════════════════════════════════
require_once __DIR__ . '/config.php';

$sess      = requireAuth();
$userId    = $sess['user_id'];
$filter    = $_GET['filter'] ?? 'all';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 20;
$offset    = ($page - 1) * $perPage;

// 계좌번호 및 현재 잔액 조회
$stmt = getDB()->prepare('SELECT account_number, balance FROM accounts WHERE user_id = ?');
$stmt->execute([$userId]);
$acc = $stmt->fetch();
if (!$acc) jsonErr('계좌 정보를 찾을 수 없습니다.', 404);
$accNo          = $acc['account_number'];
$currentBalance = (float)$acc['balance'];

// 필터 조건
switch ($filter) {
    case 'in':
        $where     = "to_account = ?";
        $countParam = [$accNo];
        break;
    case 'out':
        $where     = "from_account = ?";
        $countParam = [$accNo];
        break;
    default:
        $where     = "(from_account = ? OR to_account = ?)";
        $countParam = [$accNo, $accNo];
        break;
}

// 전체 건수
$countStmt = getDB()->prepare("SELECT COUNT(*) FROM transactions WHERE {$where}");
$countStmt->execute($countParam);
$total = (int)$countStmt->fetchColumn();

// 거래 내역 조회 (최신순)
if ($filter === 'in') {
    $sql       = "SELECT * FROM transactions WHERE to_account = ? ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $listParam = [$accNo, $perPage, $offset];
} elseif ($filter === 'out') {
    $sql       = "SELECT * FROM transactions WHERE from_account = ? ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $listParam = [$accNo, $perPage, $offset];
} else {
    $sql       = "SELECT * FROM transactions WHERE (from_account = ? OR to_account = ?) ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $listParam = [$accNo, $accNo, $perPage, $offset];
}

$listStmt = getDB()->prepare($sql);
$listStmt->execute($listParam);
$rows = $listStmt->fetchAll();

// ── 잔액 역산 계산 ──────────────────────────────
// 현재 잔액에서 최신 거래부터 역으로 빼거나 더해서 각 시점의 잔액을 계산
// rows는 이미 최신순(DESC)으로 정렬되어 있음
$runningBalance = $currentBalance;

// 현재 페이지 이후(더 최신)의 거래 합산값을 구해서 시작 잔액 보정
// → 1페이지가 아닌 경우 offset 이전 거래들의 영향을 빼줘야 함
if ($offset > 0) {
    if ($filter === 'in') {
        $prevSql   = "SELECT * FROM transactions WHERE to_account = ? ORDER BY created_at DESC LIMIT ?";
        $prevParam = [$accNo, $offset];
    } elseif ($filter === 'out') {
        $prevSql   = "SELECT * FROM transactions WHERE from_account = ? ORDER BY created_at DESC LIMIT ?";
        $prevParam = [$accNo, $offset];
    } else {
        $prevSql   = "SELECT * FROM transactions WHERE (from_account = ? OR to_account = ?) ORDER BY created_at DESC LIMIT ?";
        $prevParam = [$accNo, $accNo, $offset];
    }
    $prevStmt = getDB()->prepare($prevSql);
    $prevStmt->execute($prevParam);
    $prevRows = $prevStmt->fetchAll();

    foreach ($prevRows as $pr) {
        if ($pr['to_account'] === $accNo) {
            $runningBalance -= (float)$pr['amount']; // 입금 역산
        } else {
            $runningBalance += (float)$pr['amount']; // 출금 역산
        }
    }
}

// 각 거래에 잔액 붙이기
foreach ($rows as &$row) {
    $row['direction']       = ($row['to_account'] === $accNo) ? 'in' : 'out';
    $row['balance_after']   = round($runningBalance, 2);

    // 다음(이전 시점) 잔액 계산을 위해 역산
    if ($row['to_account'] === $accNo) {
        $runningBalance -= (float)$row['amount']; // 입금이었으므로 빼기
    } else {
        $runningBalance += (float)$row['amount']; // 출금이었으므로 더하기
    }
}
unset($row);

jsonOk([
    'transactions' => $rows,
    'pagination'   => [
        'total'    => $total,
        'page'     => $page,
        'per_page' => $perPage,
        'pages'    => (int)ceil($total / $perPage),
    ],
]);