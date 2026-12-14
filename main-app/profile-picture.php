<?php
require_once __DIR__ . '/auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

$userId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false || ($_SESSION['role'] !== 'admin' && (int) $userId !== (int) $_SESSION['user_id'])) {
    http_response_code(404);
    exit;
}
session_write_close();

$statement = $pdo->prepare('SELECT profile_picture_data,profile_picture_mime,profile_picture FROM users WHERE id=? LIMIT 1');
$statement->execute([(int) $userId]);
$user = $statement->fetch();
if (!$user) {
    http_response_code(404);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');

$allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
if (!empty($user['profile_picture_data']) && in_array($user['profile_picture_mime'], $allowedTypes, true)) {
    header('Content-Type: ' . $user['profile_picture_mime']);
    echo $user['profile_picture_data'];
    exit;
}

$legacyPath = (string) ($user['profile_picture'] ?? '');
if (preg_match('#^profiles/[a-f0-9]{32}\.(jpg|png|webp)$#D', $legacyPath)) {
    $filePath = __DIR__ . '/uploads/' . $legacyPath;
    if (is_file($filePath)) {
        $image = @getimagesize($filePath);
        if ($image && in_array($image['mime'] ?? '', $allowedTypes, true)) {
            header('Content-Type: ' . $image['mime']);
            readfile($filePath);
            exit;
        }
    }
}

header('Content-Type: image/svg+xml; charset=utf-8');
readfile(__DIR__ . '/images/icons/profile-default.svg');
