<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';

$pdo = db_connect();
bootstrap_database($pdo);

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(404);
    exit;
}

$user = user_find_by_id($pdo, $id);
$path = $user !== null && !empty($user['avatar_path']) ? (string) $user['avatar_path'] : '';
if ($path === '' || !str_starts_with($path, 'uploads/avatars/')) {
    http_response_code(404);
    exit;
}

$full = __DIR__ . '/' . str_replace(['../', '..\\'], '', $path);
if (!is_file($full)) {
    http_response_code(404);
    exit;
}

$mime = match (strtolower(pathinfo($full, PATHINFO_EXTENSION))) {
    'jpg', 'jpeg' => 'image/jpeg',
    'png'        => 'image/png',
    'gif'        => 'image/gif',
    'webp'       => 'image/webp',
    default      => 'application/octet-stream',
};

header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=3600');
readfile($full);
