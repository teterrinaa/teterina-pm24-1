<?php

session_start();

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($isPost) {
    header('Content-Type: application/json; charset=utf-8');
}

if (empty($_SESSION['userId'])) {
    if ($isPost) {
        http_response_code(401);
        echo json_encode(['message' => 'Для публикации поста войдите в аккаунт.'], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: index.php?login=1&next=add-post.php');
    }
    exit;
}

$_SESSION['csrfToken'] ??= bin2hex(random_bytes(32));

if ($isPost) {
    $errors = [];
    $token = $_POST['csrfToken'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrfToken'], $token)) {
        http_response_code(403);
        echo json_encode(['message' => 'Обновите страницу и попробуйте ещё раз.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $title = isset($_POST['title']) && is_string($_POST['title']) ? trim($_POST['title']) : '';
    $content = isset($_POST['content']) && is_string($_POST['content']) ? trim($_POST['content']) : '';

    if ($title === '' || mb_strlen($title, 'UTF-8') > 255) {
        $errors['title'] = 'Введите название длиной до 255 символов';
    }
    if ($content === '' || strlen($content) > 60000) {
        $errors['content'] = 'Введите описание размером до 60 КБ';
    }

    $files = $_FILES['files'] ?? [];
    $uploads = [];
    $allowed = ['zip', 'doc', 'docx', 'xls', 'xlsx', 'pdf', 'jpg', 'png'];

    if (!isset($files['error']) || !is_array($files['error']) || count($files['error']) > 10) {
        $errors['files'] = 'Добавьте от 1 до 10 файлов';
    } else {
        $totalSize = 0;
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($files['error'] as $key => $error) {
            $originalName = $files['name'][$key] ?? '';
            $tmpName = $files['tmp_name'][$key] ?? '';
            $size = $files['size'][$key] ?? 0;

            if (!is_string($originalName) || !is_string($tmpName) || !is_int($size)) {
                $errors['files'] = 'Некорректные данные файлов';
                break;
            }
            if ($error !== UPLOAD_ERR_OK || $size <= 0 || $size > 10 * 1024 * 1024) {
                $errors['files'] = 'Каждый файл должен быть непустым и не больше 10 МБ';
                break;
            }
            $totalSize += $size;
            if ($totalSize > 30 * 1024 * 1024) {
                $errors['files'] = 'Общий размер файлов не должен превышать 30 МБ';
                break;
            }

            $originalName = basename(str_replace('\\', '/', $originalName));
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if (
                !in_array($extension, $allowed, true)
                || preg_match('/[\x00-\x1F\x7F]/', $originalName)
                || mb_strlen($originalName, 'UTF-8') > 255
                || !is_uploaded_file($tmpName)
            ) {
                $errors['files'] = 'Допустимые типы файлов: zip, doc, docx, xls, xlsx, pdf, jpg, png';
                break;
            }

            // Проверяем содержимое, а не только расширение имени.
            $mime = $finfo->file($tmpName);
            $validType = false;
            if (in_array($extension, ['jpg', 'png'], true)) {
                $validType = $mime === ($extension === 'jpg' ? 'image/jpeg' : 'image/png')
                    && getimagesize($tmpName) !== false;
            } elseif ($extension === 'pdf') {
                $validType = $mime === 'application/pdf';
            } elseif (in_array($extension, ['doc', 'xls'], true)) {
                $validType = file_get_contents($tmpName, false, null, 0, 8) === hex2bin('D0CF11E0A1B11AE1');
            } else {
                $zip = new ZipArchive();
                if ($zip->open($tmpName) === true) {
                    $validType = $extension === 'zip' || (
                        $zip->locateName('[Content_Types].xml') !== false
                        && $zip->locateName($extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml') !== false
                    );
                    $zip->close();
                }
            }

            if (!$validType) {
                $errors['files'] = 'Содержимое файла не соответствует допустимому формату';
                break;
            }
            $uploads[] = ['name' => $originalName, 'tmp' => $tmpName, 'size' => $size];
        }
        if (!$uploads && !isset($errors['files'])) {
            $errors['files'] = 'Добавьте хотя бы один файл';
        }
    }

    if (!empty($errors)) {
        echo json_encode(['errors' => $errors], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require __DIR__ . '/db.php';
    $savedPaths = [];

    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->beginTransaction();
        $result = $pdo->prepare('INSERT INTO posts (user_id, title, content) VALUES (:user_id, :title, :content)');
        $result->execute(['user_id' => $_SESSION['userId'], 'title' => $title, 'content' => $content]);
        $postId = (int) $pdo->lastInsertId();

        // Одна вставка для всех файлов, без запросов в цикле.
        $values = [];
        $params = [];
        foreach ($uploads as $upload) {
            $relativePath = 'uploads/' . bin2hex(random_bytes(20)) . '.bin';
            $absolutePath = __DIR__ . '/' . $relativePath;
            if (!move_uploaded_file($upload['tmp'], $absolutePath)) {
                throw new RuntimeException('Не удалось сохранить загруженный файл');
            }
            $savedPaths[] = $absolutePath;
            $values[] = '(?, ?, ?, ?)';
            array_push($params, $postId, $upload['name'], $relativePath, round($upload['size'] / 1048576, 1));
        }
        $result = $pdo->prepare(
            'INSERT INTO post_files (post_id, original_name, file_path, size_mb) VALUES ' . implode(', ', $values)
        );
        $result->execute($params);
        $pdo->commit();

        $_SESSION['notice'] = 'Ваш пост опубликован';
        echo json_encode(['success' => true, 'url' => 'material.php?id=' . $postId]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($savedPaths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        error_log($exception->getMessage());
        http_response_code(500);
        echo json_encode(['message' => 'Не удалось опубликовать пост. Попробуйте ещё раз.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Новый пост — Студенческий файлообменник</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap&subset=cyrillic" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="container">
    <?php require __DIR__ . '/header.php'; ?>
    <main>
      <form id="post-form" class="post-editor" method="post" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="csrfToken" value="<?= htmlspecialchars($_SESSION['csrfToken'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="post-editor__head">
          <div class="post-editor__field">
            <label class="visually-hidden" for="post-title">Название</label>
            <textarea id="post-title" class="post-editor__title" name="title" placeholder="Название" rows="1" maxlength="255" required aria-describedby="title-error"></textarea>
            <span id="title-error" class="post-error" data-post-error="title" aria-live="polite"></span>
          </div>
          <a href="index.php" class="btn btn--outline btn--add" aria-label="Назад к списку">
            <img src="assets/back.svg" width="20" height="20" alt="">
            <span class="btn__text">Назад к списку</span>
          </a>
        </div>
        <div class="post-editor__field post-editor__description">
          <label class="visually-hidden" for="post-content">Описание</label>
          <textarea id="post-content" name="content" class="post-editor__content" placeholder="Описание" maxlength="15000" required aria-describedby="content-error"></textarea>
          <span id="content-error" class="post-error" data-post-error="content" aria-live="polite"></span>
        </div>
        <div class="upload-box" id="upload-box" title="До 10 файлов, до 10 МБ каждый и до 30 МБ всего">
          <div class="upload-box__row">
            <ul id="selected-files" class="selected-files" aria-label="Выбранные файлы"></ul>
            <button type="button" id="pick-files" class="upload-box__add"><span aria-hidden="true">＋</span>Добавить файл</button>
          </div>
          <input type="file" id="post-files" name="files[]" accept=".zip,.doc,.docx,.xls,.xlsx,.pdf,.jpg,.png" multiple hidden>
          <p class="upload-box__hint">Допустимые типы файлов: zip, doc, docx, xls, xlsx, pdf, jpg, png</p>
          <span class="post-error" data-post-error="files" aria-live="polite"></span>
        </div>
        <div class="post-editor__actions">
          <button class="btn btn--primary" id="publish-post" type="submit" disabled>
            <img class="publish-spinner" src="assets/preload.svg" width="20" height="20" alt="" hidden>
            Опубликовать пост
          </button>
          <p class="post-editor__note"><img src="assets/info.svg" width="20" height="20" alt="">Все поля обязательны для заполнения</p>
        </div>
        <p class="post-error post-editor__message" id="post-message" role="alert"></p>
      </form>
    </main>
    <footer class="footer">
      <a href="mailto:info@gmail.com" class="footer__mail">info@gmail.com</a>
      <a href="#" class="footer__dev">Информация о разработчике</a>
    </footer>
  </div>
  <script src="main.js"></script>
</body>
</html>
