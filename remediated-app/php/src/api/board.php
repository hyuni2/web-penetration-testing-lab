<?php
require_once __DIR__ . '/config.php';

$sess   = requireAuth();
$userId = $sess['user_id'];
$role   = $_COOKIE['role'] ?? 'user';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET' && !isset($_GET['id'])) {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 15;
    $offset  = ($page - 1) * $perPage;
    $role    = $_COOKIE['role'] ?? 'user';

    if ($role === 'admin') {
        $countStmt = getDB()->prepare('SELECT COUNT(*) FROM board');
        $countStmt->execute();
        $listStmt = getDB()->prepare('
            SELECT b.*, u.username FROM board b
            LEFT JOIN users u ON b.user_id = u.id
            ORDER BY b.created_at DESC LIMIT ? OFFSET ?
        ');
        $listStmt->execute([$perPage, $offset]);
    } else {
        $countStmt = getDB()->prepare('SELECT COUNT(*) FROM board WHERE user_id = ?');
        $countStmt->execute([$userId]);
        $listStmt = getDB()->prepare('
            SELECT b.*, u.username FROM board b
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.user_id = ? ORDER BY b.created_at DESC LIMIT ? OFFSET ?
        ');
        $listStmt->execute([$userId, $perPage, $offset]);
    }

    $total = $countStmt->fetchColumn();
    $posts = $listStmt->fetchAll();
    jsonOk([
        'posts' => $posts,
        'pagination' => [
            'total'    => (int)$total,
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => ceil($total / $perPage),
        ],
    ]);
}

if ($method === 'GET' && isset($_GET['id'])) {
    $id   = (int)$_GET['id'];
    $stmt = getDB()->prepare('
        SELECT b.*, u.username FROM board b
        LEFT JOIN users u ON b.user_id = u.id
        WHERE b.id = ?
    ');
    $stmt->execute([$id]);
    $post = $stmt->fetch();
    if (!$post) jsonErr('게시글을 찾을 수 없습니다.', 404);
    jsonOk(['post' => $post]);
}

if ($method === 'POST') {
    $title   = trim($_POST['title']   ?? '');
    $content = trim($_POST['content'] ?? '');
    if (!$title || !$content) jsonErr('제목과 내용을 입력하세요.');

    $filePath = null;

    if (isset($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['file']['error'] === UPLOAD_ERR_INI_SIZE) jsonErr('파일이 너무 큽니다.');
        if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) jsonErr('파일 업로드 오류. 에러코드: ' . $_FILES['file']['error']);

        $uploadDir    = __DIR__ . '/../uploads/';
        $originalName = $_FILES['file']['name'];
        $tmpPath      = $_FILES['file']['tmp_name'];
        $fileSize     = $_FILES['file']['size'];

        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        if ($fileSize > 10 * 1024 * 1024) jsonErr('파일 크기는 10MB 이하만 가능합니다.');

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'zip', 'txt'];

        if (!in_array($ext, $allowed)) {
            jsonErr("업로드 불가능한 형식입니다. (허용: " . implode(', ', $allowed) . ")");
        }

        $saveName = uniqid() . '.' . $ext;
        $savePath     = $uploadDir . $saveName;
        if (!move_uploaded_file($tmpPath, $savePath)) jsonErr('파일 업로드에 실패했습니다.');

        $filePath = 'uploads/' . $saveName;
    }

    getDB()->prepare('
        INSERT INTO board (user_id, title, content, file_path)
        VALUES (?, ?, ?, ?)
    ')->execute([$userId, $title, $content, $filePath]);

    jsonOk(['message' => '문의가 등록되었습니다.']);
}

jsonErr('잘못된 요청입니다.');
