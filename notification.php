<?php
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);
?>
<?php if ($notice !== ''): ?>
  <dialog class="notice" id="post-notice" aria-labelledby="notice-text">
    <button class="notice__close" type="button" aria-label="Закрыть уведомление"><img src="assets/close.svg" width="20" height="20" alt=""></button>
    <img src="assets/success.svg" width="30" height="30" alt="">
    <p id="notice-text"><?= htmlspecialchars($notice, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
  </dialog>
<?php endif; ?>
