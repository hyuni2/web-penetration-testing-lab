<?php
require_once __DIR__ . '/config.php';

$sess   = requireAuth();
$userId = $sess['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $check = getDB()->prepare('SELECT id FROM accounts WHERE user_id = ?');
    $check->execute([$userId]);
    if ($check->fetch()) jsonErr('이미 계좌가 개설되어 있습니다.');

    $db = getDB();
    try {
        $db->beginTransaction();
        $accNo = '1000-' . str_pad($userId, 4, '0', STR_PAD_LEFT);
        $db->prepare('INSERT INTO accounts (user_id, account_number, balance) VALUES (?,?,?)')
           ->execute([$userId, $accNo, 700000]);
        $db->commit();

        $token    = $_COOKIE['nb_token'] ?? '';
        $redis    = getRedis();
        $sessData = json_decode($redis->get('sess:' . $token), true);
        if ($sessData) {
            $sessData['account_no'] = $accNo;
            $sessData['balance']    = 700000;
            $redis->setex('sess:' . $token, 600, json_encode($sessData));
        }

        jsonOk(['message' => '계좌가 개설되었습니다.', 'account_no' => $accNo]);
    // } catch (Exception $e) {
    //     $db->rollBack();
    //     jsonErr('계좌 개설 중 오류가 발생했습니다.');
    // }
    } catch (Exception $e) {
        $db->rollBack();
        header('Location: /error.html');
        exit;
    }
}

$stmt = getDB()->prepare('SELECT * FROM accounts WHERE user_id = ?');
$stmt->execute([$userId]);
$account = $stmt->fetch();
if (!$account) jsonErr('계좌 정보를 찾을 수 없습니다.', 404);

$stats = getDB()->prepare('
    SELECT
        SUM(CASE WHEN to_account   = ? AND status = "success" THEN amount ELSE 0 END) AS total_in,
        SUM(CASE WHEN from_account = ? AND status = "success" THEN amount ELSE 0 END) AS total_out,
        COUNT(*) AS tx_count
    FROM transactions
    WHERE from_account = ? OR to_account = ?
');
$stats->execute([
    $account['account_number'],
    $account['account_number'],
    $account['account_number'],
    $account['account_number'],
]);
$s = $stats->fetch();

jsonOk([
    'account' => [
        'account_number' => $account['account_number'],
        'balance'        => (float)$account['balance'],
        'created_at'     => $account['created_at'],
    ],
    'stats' => [
        'total_in'  => (float)($s['total_in']  ?? 0),
        'total_out' => (float)($s['total_out'] ?? 0),
        'tx_count'  => (int)($s['tx_count']    ?? 0),
    ],
]);