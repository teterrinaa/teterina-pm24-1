<?php
session_start();

$isMore = isset($_GET['more']);
if ($isMore) {
    header('Content-Type: application/json; charset=utf-8');
}
require __DIR__ . '/auth.php';

$params = [];
$where = '';
if ($isMore) {
    $before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT);
    $dateBefore = $_GET['date'] ?? '';
    $parsedDate = is_string($dateBefore) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dateBefore) : false;
    if (!$before || $before <= 0 || !$parsedDate || $parsedDate->format('Y-m-d H:i:s') !== $dateBefore) {
        http_response_code(400);
        echo json_encode(['message' => 'Некорректный запрос списка материалов.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $where = ' WHERE created_at < :date_before OR (created_at = :date_same AND id < :before)';
    $params = ['date_before' => $dateBefore, 'date_same' => $dateBefore, 'before' => $before];
}
$sql = 'SELECT id, title, created_at FROM posts' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 16';

$result = $pdo->prepare($sql);
$result->execute($params);
$posts = $result->fetchAll(PDO::FETCH_ASSOC);
$hasMore = count($posts) > 15;
if ($hasMore) {
    array_pop($posts);
}
$lastPost = $posts ? $posts[array_key_last($posts)] : null;
//ассоциативный массив месяц, чтобы они отображались корректно
$months = [
    1 => "января", 2 => "февраля", 3 => "марта", 4 => "апреля",
    5 => "мая", 6 => "июня", 7 => "июля", 8 => "августа",
    9 => "сентября", 10 => "октября", 11 => "ноября", 12 => "декабря",
];
ob_start();
foreach ($posts as $post):
    $date = strtotime($post['created_at']);
    ?>
    <li>
      <article class="card" data-post-id="<?= $post['id'] ?>">
        <p class="card__date">
          <img class="card__clock" src="assets/clock.svg" width="12" height="12" alt="">
          <span><span class="card__prefix">Добавлено </span><?= date('j', $date) . ' ' . $months[(int) date('n', $date)] ?></span>
        </p>
        <h2 class="card__title"><a href="material.php?id=<?= $post['id'] ?>" class="card__link"><?= htmlspecialchars($post['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></h2>
        <a href="material.php?id=<?= $post['id'] ?>" class="btn btn--outline btn--sm card__btn">Подробнее</a>
      </article>
    </li>
    <?php
endforeach;
$cardsHtml = ob_get_clean();
if ($isMore) {
    echo json_encode([
        'html' => $cardsHtml,
        'hasMore' => $hasMore,
        'before' => $lastPost['id'] ?? null,
        'date' => $lastPost['created_at'] ?? null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>


<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Учебные материалы — Студенческий файлообменник</title>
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
  </svg>

  <div class="container">

    <?php require __DIR__ . '/header.php'; ?>

    <main>
      <div class="page-head">
        <h1 class="page-head__title">Учебные материалы</h1>
        <a href="add-post.php" class="btn btn--primary btn--add" aria-label="Добавить пост">
          <svg width="20" height="20" aria-hidden="true"><use href="#i-plus"/></svg>
          <span class="btn__text">Добавить пост</span>
        </a>
      </div>

    <ul class="cards" id="post-cards"><?= $cardsHtml ?></ul>
    <?php if (!$posts): ?><p class="empty-posts">Материалов пока нет. Добавьте первый пост.</p><?php endif; ?>

      <button type="button" class="btn btn--outline btn--more" id="show-more" data-before="<?= $lastPost['id'] ?? '' ?>" data-date="<?= htmlspecialchars($lastPost['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-controls="post-cards" <?= $hasMore ? '' : 'hidden' ?>>
        <img src="assets/arrow.svg" width="20" height="20" alt="">
        <span>Показать еще</span>
      </button>
      <p class="post-error" id="more-message" role="status" aria-live="polite"></p>
  </main>

    <?php require __DIR__ . '/footer.php'; ?>

  </div>

  <?php require __DIR__ . '/auth-modal.php'; ?>
  <?php require __DIR__ . '/notification.php'; ?>
  <script src="main.js"></script>
</body>
</html>
