<?php
// ════════════════════════════════════════
// download.php — 파일 다운로드 API (🚨 취약점 포함)
// ════════════════════════════════════════
require_once __DIR__ . '/config.php';

// 최소한의 인증은 유지 (로그인한 사용자만 공격 가능하도록 설정)
$sess = requireAuth();

$file = $_GET['file'] ?? '';

if (!$file) {
    die('파일이 지정되지 않았습니다.');
}

// 🚨 [보안 취약점 고의 생성] Path Traversal 취약점
// 입력값에 대한 검증(basename 사용, ../ 차단 등)이 전혀 없음
$baseDir = __DIR__ . '/../'; 
$filePath = $baseDir . $file;

if (file_exists($filePath)) {
    // 파일 다운로드를 위한 헤더 설정
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($filePath));
    
    // 파일을 읽어서 출력
    readfile($filePath);
    exit;
} else {
    http_response_code(404);
    die('파일을 찾을 수 없습니다: ' . htmlspecialchars($file));
}
