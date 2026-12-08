<?php
session_start();
$_SESSION['csrfToken'] ??= bin2hex(random_bytes(32));

require __DIR__ . '/auth.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(400);
    die("Получен неверный id");
}

$sql = "select p.id, p.user_id, p.title, p.content, p.created_at, u.name as author
        from posts p
        join users u on u.id = p.user_id
        where p.id = :id";
$result = $pdo->prepare($sql);
$result->bindParam(':id', $id, PDO::PARAM_INT);
$result->execute();

$material = $result->fetch(PDO::FETCH_ASSOC);

if (!$material) {
    http_response_code(404);
    die("Материал не найден");
}

$sqlFiles = "select id, original_name, size_mb from post_files where post_id = :id";
$filesResult = $pdo->prepare($sqlFiles);
$filesResult->bindParam(':id', $id, PDO::PARAM_INT);
$filesResult->execute();
$files = $filesResult->fetchAll(PDO::FETCH_ASSOC); //метод получения след строки результата и возвращает ассоциативный массив

$months = [
    1 => "января", 2 => "февраля", 3 => "марта", 4 => "апреля",
    5 => "мая", 6 => "июня", 7 => "июля", 8 => "августа",
    9 => "сентября", 10 => "октября", 11 => "ноября", 12 => "декабря",
];
$date = strtotime($material['created_at']);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($material['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> — Студенческий файлообменник</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap&subset=cyrillic" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body>

  <svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="i-plus" viewBox="0 0 20 20"><path d="M10 3v14M3 10h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 20 20"><path d="M5 8l5 5 5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></symbol>
    <symbol id="i-close" viewBox="0 0 20 20"><path d="M4 4l12 12M16 4L4 16" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></symbol>
    <symbol id="i-info" viewBox="0 0 20 20"><circle cx="10" cy="10" r="8" stroke="currentColor" stroke-width="2" fill="none"/><path d="M10 5.5v5.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="10" cy="14" r="1.1" fill="currentColor"/></symbol>
    <symbol id="i-clock" viewBox="0 0 12 12"><circle cx="6" cy="6" r="5" stroke="currentColor" stroke-width="1.5" fill="none"/><path d="M6 3.2V6l1.8 1.2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" fill="none"/></symbol>
    <symbol id="i-back" viewBox="0 0 20 20"><path d="M12 5l-5 5 5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></symbol>
    <symbol id="i-download" viewBox="0 0 20 20"><path d="M10 3v9m0 0L6.5 8.5M10 12l3.5-3.5M4 16h12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></symbol>
  </svg>

  <div class="container">

    <?php require __DIR__ . '/header.php'; ?>

    <main>
      <div class="page-head">
        <h1 class="page-head__title"><?= htmlspecialchars($material['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <a href="index.php" class="btn btn--outline btn--add" aria-label="Назад к списку">
          <img src="assets/back.svg" width="20" height="20" alt="">
          <span class="btn__text">Назад к списку</span>
        </a>
      </div>

      <div class="post-info">
        <span>Добавлено <?= date('j', $date) . ' ' . $months[(int) date('n', $date)] ?></span>
        <span class="post-info__dot" aria-hidden="true"></span>
        <span><?= htmlspecialchars($material['author'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
      </div>

      <p class="post-text"><?= htmlspecialchars($material['content'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>

      <?php if ($files): ?>
        <ul class="files">
          <?php foreach ($files as $file): ?>
            <li>
              <a href="download.php?id=<?= $file['id'] ?>" class="file" download>
                <img src="assets/download.svg" width="20" height="20" alt="">
                <span class="file__name"><?= htmlspecialchars($file['original_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <span class="file__size"><?= (float) $file['size_mb'] > 0 ? number_format((float) $file['size_mb'], 1, '.', '') : '&lt;0.1' ?> Mb</span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (!empty($_SESSION['userId']) && (int) $_SESSION['userId'] === (int) $material['user_id']): ?>
        <form action="delete-post.php" method="post" class="post-delete">
          <input type="hidden" name="id" value="<?= $material['id'] ?>">
          <input type="hidden" name="csrfToken" value="<?= htmlspecialchars($_SESSION['csrfToken'], ENT_QUOTES, 'UTF-8') ?>">
          <button type="submit" class="btn btn--outline btn--danger">Удалить пост</button>
        </form>
      <?php endif; ?>
    </main>

    <?php require __DIR__ . '/footer.php'; ?>

  </div>

  <?php require __DIR__ . '/auth-modal.php'; ?>
  <?php require __DIR__ . '/notification.php'; ?>
  <script src="main.js"></script>
</body>
</html>
