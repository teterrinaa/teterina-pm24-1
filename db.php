<?php

try {
    $configPath = __DIR__ . '/config/parametrs.ini';
    $config = is_file($configPath) ? parse_ini_file($configPath, true) : false;
    if ($config === false || !isset($config['db'])) {
        throw new RuntimeException('Не найден файл с параметрами БД');
    }
    $db = $config['db'];
    $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset={$db['charset']}"; //имя источника данных
    $pdo = new PDO($dsn, $db["login"], $db["password"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $jsonResponse = false;
    foreach (headers_list() as $responseHeader) {
        if (stripos($responseHeader, 'Content-Type: application/json') === 0) {
            $jsonResponse = true;
        }
    }
    $message = 'Не удалось подключиться к базе данных. Проверьте, запущен ли MySQL в XAMPP.';
    echo $jsonResponse ? json_encode(['message' => $message], JSON_UNESCAPED_UNICODE) : $message;
    exit;
}
