<?php

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['message' => 'Используйте форму регистрации.'], JSON_UNESCAPED_UNICODE);
    die();
}

$errors = [];
$data = [];

// Принимаем строки: вместо значения поля нельзя передать массив.
foreach (['name', 'email', 'phone', 'password', 'passwordConfirm', 'agree'] as $field) {
    $data[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
}

$name = trim($data['name']);
$email = trim($data['email']);
$phone = trim($data['phone']);
$password = $data['password'];
$passwordConfirm = $data['passwordConfirm'];

if ($name === '') {
    $errors['name'] = 'Введите имя';
} elseif (mb_strlen($name, 'UTF-8') > 100 || !preg_match('/^[А-Яа-яЁё\s-]+$/u', $name)) {
    $errors['name'] = 'Имя: до 100 символов, только русские буквы, пробелы и дефисы';
}

if ($email === '') {
    $errors['email'] = 'Введите email';
} elseif (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Введите корректный email';
}

$phoneDigits = preg_replace('/\D/', '', $phone);

if ($phone === '') {
    $errors['phone'] = 'Введите телефон';
} elseif (
    !preg_match('/^[+\d\s()-]+$/', $phone)
    || !preg_match('/^[78]9\d{9}$/', $phoneDigits)
) {
    $errors['phone'] = 'Введите мобильный номер, например +7 912 345-67-89';
}

if ($password === '') {
    $errors['password'] = 'Введите пароль';
} elseif (mb_strlen($password, 'UTF-8') < 6) {
    $errors['password'] = 'Минимум 6 символов';
} elseif (strlen($password) > 72) {
    $errors['password'] = 'Пароль слишком длинный: максимум 72 байта';
} elseif (strpos($password, "\0") !== false) {
    $errors['password'] = 'Пароль содержит недопустимый символ';
} elseif (preg_match('/^\d+$/', $password)) {
    $errors['password'] = 'Пароль не может состоять только из цифр';
}

if ($passwordConfirm === '') {
    $errors['passwordConfirm'] = 'Повторите пароль';
} elseif ($passwordConfirm !== $password) {
    $errors['passwordConfirm'] = 'Пароли не совпадают';
}

if ($data['agree'] !== 'on') {
    $errors['agree'] = 'Подтвердите согласие на обработку персональных данных';
}

if (!empty($errors)) {
    echo json_encode(['errors' => $errors], JSON_UNESCAPED_UNICODE);
    die();
}

require_once __DIR__ . '/db.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $result = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $result->execute(['email' => $email]);

    if ($result->fetchColumn()) {
        echo json_encode(['errors' => ['email' => 'Этот email уже зарегистрирован']], JSON_UNESCAPED_UNICODE);
        die();
    }

    // Запускаем сессию до сохранения пользователя и до вывода ответа.
    if (!session_start() || !session_regenerate_id(true)) {
        throw new RuntimeException('Не удалось запустить сессию');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    // Регистрация всегда создаёт обычного пользователя, независимо от полей запроса.
    $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'user'")->fetchColumn();
    if (!$roleId) {
        throw new RuntimeException('Не настроена роль пользователя');
    }
    $result = $pdo->prepare(
        'INSERT INTO users (name, email, phone, password_hash, role_id) VALUES (:name, :email, :phone, :password_hash, :role_id)'
    );
    $result->execute([
        'name' => $name,
        'email' => $email,
        'phone' => '+7' . substr($phoneDigits, 1),
        'password_hash' => $passwordHash,
        'role_id' => $roleId,
    ]);

    $_SESSION['userId'] = (int) $pdo->lastInsertId();
    $_SESSION['userName'] = $name;
    $_SESSION['role'] = 'user';
    $_SESSION['roleId'] = $roleId;

    echo json_encode(['success' => true]);
} catch (PDOException $exception) {
    // Уникальный индекс защищает и от двух одновременных регистраций одного email.
    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        echo json_encode(['errors' => ['email' => 'Этот email уже зарегистрирован']], JSON_UNESCAPED_UNICODE);
    } else {
        error_log($exception->getMessage());
        http_response_code(500);
        echo json_encode(['message' => 'Не удалось зарегистрироваться. Попробуйте позже.'], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Не удалось зарегистрироваться. Попробуйте позже.'], JSON_UNESCAPED_UNICODE);
}
