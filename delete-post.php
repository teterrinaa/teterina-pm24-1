<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Удаление доступно только через форму.');
}
if (empty($_SESSION['userId'])) {
    http_response_code(401);
    exit('Для удаления поста войдите в аккаунт.');
}
$token = $_POST['csrfToken'] ?? '';
if (!is_string($token) || !hash_equals($_SESSION['csrfToken'] ?? '', $token) || $token === '') {
    http_response_code(403);
    exit('Обновите страницу и попробуйте ещё раз.');
}
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('Неверный номер поста.');
}

require __DIR__ . '/db.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();
    $result = $pdo->prepare('SELECT user_id FROM posts WHERE id = :id FOR UPDATE');
    $result->execute(['id' => $id]);
    $ownerId = $result->fetchColumn();
    if ($ownerId === false || (int) $ownerId !== (int) $_SESSION['userId']) {
        $pdo->rollBack();
        http_response_code($ownerId === false ? 404 : 403);
        exit('Удалять можно только свои посты.');
    }
    $result = $pdo->prepare('SELECT file_path FROM post_files WHERE post_id = :id');
    $result->execute(['id' => $id]);
    $paths = $result->fetchAll(PDO::FETCH_COLUMN);
    $result = $pdo->prepare('DELETE FROM posts WHERE id = :id AND user_id = :user_id');
    $result->execute(['id' => $id, 'user_id' => $_SESSION['userId']]);
    $pdo->commit();

    // Удаляем только вложения из папки uploads; строки post_files удаляются каскадно.
    $uploadDirectory = realpath(__DIR__ . '/uploads');
    foreach ($paths as $path) {
        $absolutePath = realpath(__DIR__ . '/' . $path);
        if ($absolutePath && dirname($absolutePath) === $uploadDirectory && is_file($absolutePath)) {
            if (!unlink($absolutePath)) {
                error_log('Не удалось удалить вложение: ' . $absolutePath);
            }
        }
    }
    $_SESSION['notice'] = 'Ваш пост удалён';
    header('Location: index.php');
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($exception->getMessage());
    http_response_code(500);
    exit('Не удалось удалить пост. Попробуйте ещё раз.');
}
