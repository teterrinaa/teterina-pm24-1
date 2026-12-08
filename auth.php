<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/db.php';

// Перечитываем роль из БД: изменение прав действует и для уже открытой сессии.
$currentUser = null;
if (!empty($_SESSION['userId'])) {
    $userQuery = $pdo->prepare(
        'SELECT u.id, u.name, u.role_id, r.code AS role_code, r.name AS role_name
         FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id'
    );
    $userQuery->execute(['id' => $_SESSION['userId']]);
    $currentUser = $userQuery->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($currentUser) {
        $_SESSION['userName'] = $currentUser['name'];
        $_SESSION['role'] = $currentUser['role_code'];
        $_SESSION['roleId'] = (int) $currentUser['role_id'];
    } else {
        unset($_SESSION['userId'], $_SESSION['userName'], $_SESSION['role'], $_SESSION['roleId']);
    }
}
$_SESSION['csrfToken'] ??= bin2hex(random_bytes(32));

function canAccessAdmin(?array $user): bool
{
    return $user && in_array($user['role_code'], ['admin', 'moderator'], true);
}

function canManageTable(?array $user, string $table): bool
{
    return canAccessAdmin($user) && ($table !== 'users' || $user['role_code'] === 'admin');
}

function escapeHtml(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function validCsrfToken(mixed $token): bool
{
    return is_string($token) && $token !== '' && hash_equals($_SESSION['csrfToken'], $token);
}

function removeUnusedUploads(PDO $pdo, array $paths): void
{
    $paths = array_values(array_unique($paths));
    if (!$paths) {
        return;
    }
    $query = $pdo->prepare('SELECT file_path FROM post_files WHERE file_path IN (' . implode(',', array_fill(0, count($paths), '?')) . ')');
    $query->execute($paths);
    $stillUsed = $query->fetchAll(PDO::FETCH_COLUMN);
    $directory = realpath(__DIR__ . '/uploads');
    foreach (array_diff($paths, $stillUsed) as $path) {
        $absolute = realpath(__DIR__ . '/' . $path);
        if ($absolute && $directory && dirname($absolute) === $directory && basename($absolute) !== '.htaccess' && is_file($absolute)) {
            if (!unlink($absolute)) {
                error_log('Не удалось удалить вложение: ' . $absolute);
            }
        }
    }
}
