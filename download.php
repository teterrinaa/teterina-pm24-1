<?php

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('Неверный номер файла.');
}

require __DIR__ . '/db.php';
$result = $pdo->prepare('SELECT original_name, file_path FROM post_files WHERE id = :id');
$result->execute(['id' => $id]);
$file = $result->fetch(PDO::FETCH_ASSOC);
$path = $file ? realpath(__DIR__ . '/' . $file['file_path']) : false;
$uploadDirectory = realpath(__DIR__ . '/uploads');

if (!$path || dirname($path) !== $uploadDirectory || !is_file($path)) {
    http_response_code(404);
    exit('Файл не найден.');
}

header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="download"; filename*=UTF-8\'\'' . rawurlencode($file['original_name']));
header('Content-Length: ' . filesize($path));
readfile($path);
