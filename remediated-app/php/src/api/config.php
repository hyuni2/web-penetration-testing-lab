<?php
define('DB_HOST', getenv('DB_HOST') ?: 'mysql');
define('DB_NAME', getenv('DB_NAME') ?: 'finweb');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASSWORD') ?: 'change-me');

define('REDIS_HOST', getenv('REDIS_HOST') ?: 'redis');
define('REDIS_PORT', 6379);

define('FDS_LOGIN_FAIL_LIMIT',   5);
define('FDS_LOGIN_LOCK_SEC',     300);
define('FDS_TX_PER_MINUTE',      20);
define('FDS_DAILY_MAX',          10000000);
define('FDS_SUSPICIOUS_AMOUNT',  5000000);

function getDB(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => true, // 🚨 [보안 취약점 고의 생성] 다중 쿼리 실행 허용
        ]);
        $pdo->exec("SET NAMES utf8mb4");
    }
    return $pdo;
}

function getRedis(): Redis {
    static $redis = null;
    if (!$redis) {
        $redis = new Redis();
        $redis->connect(REDIS_HOST, REDIS_PORT);
    }
    return $redis;
}

function jsonOk(array $data = []): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonErr(string $msg, int $code = 400): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function requireAuth(): array {
    $token = $_COOKIE['nb_token'] ?? '';
    if (!$token) jsonErr('로그인이 필요합니다.', 401);
    $data = getRedis()->get('sess:' . $token);
    if (!$data) jsonErr('세션이 만료되었습니다. 다시 로그인해주세요.', 401);
    $sess = json_decode($data, true);
    getRedis()->expire('sess:' . $token, 600);
    return $sess;
}

// header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
