<header class="header">
  <a href="index.php" class="logo" aria-label="Студенческий файлообменник">
    <span class="logo__icon" aria-hidden="true"><i></i><i></i></span>
    <span class="logo__text">Студенческий<br>файлообменник</span>
  </a>
  <nav class="header__nav <?= isset($currentUser) && canAccessAdmin($currentUser) ? 'header__nav--staff' : '' ?>" aria-label="Аккаунт">
    <?php if (!empty($_SESSION['userId'])): ?>
      <span class="header__user"><span class="header__greeting">Здравствуйте, </span><?= htmlspecialchars($_SESSION['userName'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
      <?php if (isset($currentUser) && canAccessAdmin($currentUser)): ?>
        <a href="admin.php" class="header__link">Админка</a>
      <?php endif; ?>
      <a href="logout.php" class="header__link header__logout">Выход</a>
    <?php else: ?>
      <button type="button" class="header__link" data-open-modal="register">Регистрация</button>
      <button type="button" class="header__link" data-open-modal="login">Вход</button>
    <?php endif; ?>
  </nav>
</header>
