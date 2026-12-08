<?php

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['message' => 'Используйте форму входа.'], JSON_UNESCAPED_UNICODE);
    die();
}

$errors = [];
$email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

if ($email === '') {
    $errors['email'] = 'Введите email';
} elseif (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Введите корректный email';
}

if ($password === '') {
    $errors['password'] = 'Введите пароль';
} elseif (strlen($password) > 72 || strpos($password, "\0") !== false) {
    $errors['password'] = 'Неверный email или пароль';
}

if (!empty($errors)) {
    echo json_encode(['errors' => $errors], JSON_UNESCAPED_UNICODE);
    die();
}

require_once __DIR__ . '/db.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $result = $pdo->prepare(
        'SELECT u.id, u.name, u.password_hash, u.role_id, r.code AS role_code
         FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = :email LIMIT 1'
    );
    $result->execute(['email' => $email]);
    $user = $result->fetch(PDO::FETCH_ASSOC);

    // Проверяем введённый пароль по хешу из базы, как требуется в задании.
    if (!$user || !password_verify($password, $user['password_hash'])) {
        echo json_encode(['errors' => ['password' => 'Неверный email или пароль']], JSON_UNESCAPED_UNICODE);
        die();
    }

    // Сессия запускается до вывода ответа; сохраняем данные проверенного пользователя.
    if (!session_start() || !session_regenerate_id(true)) {
        throw new RuntimeException('Не удалось запустить сессию');
    }

    $_SESSION['userId'] = (int) $user['id'];
    $_SESSION['userName'] = $user['name'];
    $_SESSION['role'] = $user['role_code'];
    $_SESSION['roleId'] = (int) $user['role_id'];

    echo json_encode(['success' => true]);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Не удалось войти. Попробуйте позже.'], JSON_UNESCAPED_UNICODE);
}
