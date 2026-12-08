<?php

require __DIR__ . '/auth.php';

if (!canAccessAdmin($currentUser)) {
    http_response_code(403);
    exit('Доступ в админку разрешён только администратору и модератору. <a href="index.php">На главную</a>');
}

// Белый список таблиц и полей. Типы и имена колонок не берутся из запроса.
// Поле => [подпись, тип, максимальная длина / таблица справочника].
$tables = [
    'users' => ['name' => 'Пользователи', 'fields' => [
        'name' => ['Имя', 'name', 100],
        'email' => ['Email', 'email', 255],
        'phone' => ['Телефон', 'tel', 20],
        'role_id' => ['Роль', 'select', 'roles'],
        'password' => ['Пароль (при редактировании пустое поле сохраняет прежний)', 'password', 72],
        'created_at' => ['Дата создания', 'datetime', 19],
    ]],
    'posts' => ['name' => 'Материалы', 'fields' => [
        'user_id' => ['Автор', 'select', 'users'],
        'subject_id' => ['Предмет (необязательно)', 'select', 'subjects'],
        'title' => ['Название', 'text', 255],
        'content' => ['Описание', 'textarea', 60000],
        'created_at' => ['Дата создания', 'datetime', 19],
    ]],
    'post_files' => ['name' => 'Файлы', 'fields' => [
        'post_id' => ['Материал', 'select', 'posts'],
        'original_name' => ['Исходное имя', 'text', 255],
        'file_path' => ['Путь в uploads', 'text', 255],
        'size_mb' => ['Размер в МБ', 'decimal', 999.9],
    ]],
    'subjects' => ['name' => 'Предметы', 'fields' => [
        'title' => ['Название', 'text', 150],
    ]],
    'roles' => ['name' => 'Роли', 'fields' => [
        'code' => ['Системный код роли', 'code', 30],
        'name' => ['Название роли', 'text', 100],
    ]],

];
$table = $_GET['table'] ?? 'posts';
if (!is_string($table) || !isset($tables[$table])) {
    http_response_code(404);
    exit('Таблица не найдена.');
}
if (!canManageTable($currentUser, $table)) {
    http_response_code(403);
    exit('Модератор не имеет доступа к таблице пользователей. <a href="admin.php">Вернуться в админку</a>');
}

$adminRoleId = $table === 'users'
    ? (int) $pdo->query("SELECT id FROM roles WHERE code = 'admin'")->fetchColumn()
    : 0;

$fields = $tables[$table]['fields'];
$columns = array_values(array_filter(array_keys($fields), static fn ($field) => $field !== 'password'));
$selectColumns = 'id, `' . implode('`, `', $columns) . '`';
$id = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$editing = isset($_GET['new']) || $id > 0;
$errors = [];
$record = [];
$page = max(1, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validCsrfToken($_POST['csrfToken'] ?? null)) {
        http_response_code(403);
        exit('Обновите страницу и попробуйте ещё раз.');
    }
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    if ($id === false || $id === null || $id < 0 || !in_array($action, ['save', 'delete'], true) || ($action === 'delete' && !$id)) {
        http_response_code(400);
        exit('Некорректное действие.');
    }
    $editing = true;
    $old = null;
    $removedPaths = [];
    $values = [];
    try {
        $pdo->beginTransaction();
        if ($id) {
            $query = $pdo->prepare("SELECT $selectColumns FROM `$table` WHERE id = ? FOR UPDATE");
            $query->execute([$id]);
            $old = $query->fetch(PDO::FETCH_ASSOC);
            if (!$old) {
                throw new InvalidArgumentException('Запись уже удалена.');
            }
            $record = $old;
        }

        if ($action === 'save') {
            foreach ($fields as $field => [$label, $type, $limit]) {
                $raw = $_POST[$field] ?? '';
                if (!is_string($raw)) {
                    $errors[$field] = 'Ожидается одно значение поля';
                    continue;
                }
                $value = $type === 'password' ? $raw : trim($raw);
                $record[$field] = $type === 'password' ? '' : $value;
                if ($field === 'password' && $id && $value === '') {
                    continue;
                }
                if ($field === 'subject_id' && $value === '') {
                    $values[$field] = null;
                    continue;
                }
                if ($type === 'datetime' && $value === '') {
                    $value = date('Y-m-d H:i:s');
                }
                if ($value === '') {
                    $errors[$field] = 'Заполните поле';
                    continue;
                }
                if ($type === 'select') {
                    if (!ctype_digit($value) || (int) $value < 1) {
                        $errors[$field] = 'Выберите запись из списка';
                    }
                } elseif ($type === 'decimal') {
                    if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > $limit) {
                        $errors[$field] = 'Введите размер от 0 до 999.9';
                    }
                } else {
                    if (mb_strlen($value, 'UTF-8') > $limit || ($type === 'textarea' && strlen($value) > 60000)) {
                        $errors[$field] = 'Превышена допустимая длина';
                    }
                    if ($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $errors[$field] = 'Введите корректный email';
                    }
                    if ($type === 'name' && !preg_match('/^[А-Яа-яЁё\s-]+$/u', $value)) {
                        $errors[$field] = 'Используйте русские буквы, пробелы и дефисы';
                    }
                    if ($type === 'code' && !preg_match('/^[a-z][a-z0-9_]{0,29}$/', $value)) {
                        $errors[$field] = 'Код: латинские буквы, цифры и подчёркивание';
                    }
                    if ($type === 'tel') {
                        $digits = preg_replace('/\D/', '', $value);
                        if (!preg_match('/^[+\d\s()-]+$/', $value) || !preg_match('/^[78]9\d{9}$/', $digits)) {
                            $errors[$field] = 'Введите мобильный телефон';
                        } else {
                            $value = '+7' . substr($digits, 1);
                        }
                    }
                    if ($type === 'password') {
                        if (mb_strlen($value, 'UTF-8') < 6 || strlen($value) > 72 || strpos($value, "\0") !== false || preg_match('/^\d+$/', $value)) {
                            $errors[$field] = 'Пароль: от 6 символов, до 72 байт, не только цифры';
                        } else {
                            $value = password_hash($value, PASSWORD_DEFAULT);
                        }
                    }
                    if ($type === 'datetime') {
                        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
                        if (!$date || $date->format('Y-m-d H:i:s') !== $value) {
                            $errors[$field] = 'Формат даты: ГГГГ-ММ-ДД ЧЧ:ММ:СС';
                        }
                    }
                }
                $values[$field === 'password' ? 'password_hash' : $field] = $value;
            }
            if ($table === 'post_files') {
                $path = $values['file_path'] ?? '';
                if (!preg_match('~^uploads/[a-zA-Z0-9_-]+\.(bin|zip|doc|docx|xls|xlsx|pdf|jpg|png)$~', $path)) {
                    $errors['file_path'] = 'Разрешён только путь к вложению в uploads';
                } elseif ((!$old || $path !== $old['file_path']) && !is_file(__DIR__ . '/' . $path)) {
                    $errors['file_path'] = 'Сначала загрузите файл через создание материала';
                }
            }
            if ($errors) {
                throw new InvalidArgumentException('Проверьте отмеченные поля.');
            }
        }

        // Защищаем административные аккаунты от удаления и сохраняем последнего администратора.
        if ($table === 'users' && $old) {
            if ($action === 'delete' && ((int) $old['role_id'] === $adminRoleId || (int) $old['id'] === (int) $currentUser['id'])) {
                throw new InvalidArgumentException('Нельзя удалить аккаунт администратора или собственный аккаунт.');
            }
            if ((int) $old['role_id'] === $adminRoleId && ($action === 'delete' || (int) ($values['role_id'] ?? 0) !== $adminRoleId)) {
                $query = $pdo->prepare('SELECT id FROM users WHERE role_id = ? FOR UPDATE');
                $query->execute([$adminRoleId]);
                if (count($query->fetchAll(PDO::FETCH_COLUMN)) <= 1) {
                    throw new InvalidArgumentException('Нельзя удалить или понизить роль последнего администратора.');
                }
            }
        }
        if ($table === 'roles' && $old && in_array($old['code'], ['admin', 'moderator', 'user'], true)) {
            if ($action === 'delete' || ($values['code'] ?? '') !== $old['code']) {
                throw new InvalidArgumentException('Три системные роли сохраняются; можно изменить их названия.');
            }
        }

        if ($action === 'delete') {
            if ($table === 'posts') {
                $query = $pdo->prepare('SELECT file_path FROM post_files WHERE post_id = ?');
                $query->execute([$id]);
                $removedPaths = $query->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($table === 'post_files') {
                $removedPaths[] = $old['file_path'];
            }
            $query = $pdo->prepare("DELETE FROM `$table` WHERE id = ?");
            $query->execute([$id]);
        } elseif ($id) {
            $assignments = implode(', ', array_map(static fn ($field) => "`$field` = ?", array_keys($values)));
            $query = $pdo->prepare("UPDATE `$table` SET $assignments WHERE id = ?");
            $query->execute([...array_values($values), $id]);
            if ($table === 'post_files' && $old['file_path'] !== $values['file_path']) {
                $removedPaths[] = $old['file_path'];
            }
        } else {
            $names = '`' . implode('`, `', array_keys($values)) . '`';
            $placeholders = implode(', ', array_fill(0, count($values), '?'));
            $query = $pdo->prepare("INSERT INTO `$table` ($names) VALUES ($placeholders)");
            $query->execute(array_values($values));
        }
        $pdo->commit();
        removeUnusedUploads($pdo, $removedPaths);
        $_SESSION['notice'] = $action === 'delete' ? 'Запись удалена' : 'Изменения сохранены';
        header('Location: admin.php?table=' . $table);
        exit;
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors['_form'] = $exception->getMessage();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($exception->getMessage());
        $errors['_form'] = $exception instanceof PDOException && ($exception->errorInfo[0] ?? '') === '23000'
            ? 'Такая запись уже есть или она связана с другими данными. Проверьте значения и связи.'
            : 'Не удалось сохранить изменения. Попробуйте ещё раз.';
    }
} elseif ($id) {
    $query = $pdo->prepare("SELECT $selectColumns FROM `$table` WHERE id = ?");
    $query->execute([$id]);
    $record = $query->fetch(PDO::FETCH_ASSOC);
    if (!$record) {
        http_response_code(404);
        exit('Запись не найдена.');
    }
}

$choices = [];
if ($editing) {
    // Только нужные справочники; один запрос на справочник, без запросов на каждую строку таблицы.
    $referenceQueries = [];
    foreach ($fields as [$label, $type, $reference]) {
        if ($type === 'select' && !isset($choices[$reference])) {
            $labelColumn = in_array($reference, ['users', 'roles'], true) ? 'name' : 'title';
            $choices[$reference] = [];
            $referenceQueries[] = "SELECT '$reference' AS reference_name, id, `$labelColumn` AS label FROM `$reference`";
        }
    }
    if ($referenceQueries) {
        $referenceRows = $pdo->query(implode(' UNION ALL ', $referenceQueries) . ' ORDER BY reference_name, id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($referenceRows as $choice) {
            $choices[$choice['reference_name']][] = $choice;
        }
    }
} else {
    $query = $pdo->prepare("SELECT $selectColumns FROM `$table` ORDER BY id DESC LIMIT 51 OFFSET :offset");
    $query->bindValue('offset', min($page - 1, 1000000) * 50, PDO::PARAM_INT);
    $query->execute();
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $hasNext = count($rows) > 50;
    if ($hasNext) {
        array_pop($rows);
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Администрирование — Студенческий файлообменник</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap&subset=cyrillic" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
  <?php require __DIR__ . '/header.php'; ?>
  <main class="admin">
    <div class="page-head"><h1 class="page-head__title">Администрирование</h1><a href="index.php" class="btn btn--outline">На сайт</a></div>
    <p class="admin__role">Ваша роль: <?= escapeHtml($currentUser['role_name']) ?>. <?= $currentUser['role_code'] === 'admin' ? 'Доступны все таблицы, включая пользователей.' : 'Доступны все таблицы, кроме пользователей.' ?></p>
    <nav class="admin__tabs" aria-label="Таблицы базы">
      <?php foreach ($tables as $key => $definition): ?>
        <?php if (canManageTable($currentUser, $key)): ?>
          <a class="btn btn--outline btn--sm <?= $table === $key ? 'is-current' : '' ?>" href="admin.php?table=<?= $key ?>"><?= escapeHtml($definition['name']) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="admin__heading"><h2><?= escapeHtml($tables[$table]['name']) ?></h2>
      <a href="admin.php?table=<?= $table ?><?= $editing ? '' : '&new=1' ?>" class="btn btn--outline btn--sm"><?= $editing ? 'Назад к таблице' : 'Добавить запись' ?></a>
    </div>
    <?php if ($errors): ?><p class="post-error" role="alert"><?= escapeHtml($errors['_form'] ?? 'Проверьте поля формы.') ?></p><?php endif; ?>
    <?php if ($editing): ?>
      <form method="post" class="admin__form">
        <input type="hidden" name="csrfToken" value="<?= escapeHtml($_SESSION['csrfToken']) ?>">
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <input type="hidden" name="action" value="save">
        <?php foreach ($fields as $field => [$label, $type, $limit]): ?>
          <?php $value = $record[$field] ?? ''; ?>
          <label class="admin__field"><?= escapeHtml($label) ?>
            <?php if ($type === 'select'): ?>
              <select name="<?= $field ?>" <?= $field === 'subject_id' ? '' : 'required' ?>>
                <option value=""><?= $field === 'subject_id' ? 'Без предмета' : 'Выберите запись' ?></option>
                <?php foreach ($choices[$limit] as $choice): ?>
                  <option value="<?= $choice['id'] ?>" <?= (string) $value === (string) $choice['id'] ? 'selected' : '' ?>>#<?= $choice['id'] ?> — <?= escapeHtml($choice['label']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php elseif ($type === 'textarea'): ?>
              <textarea name="<?= $field ?>" rows="5" maxlength="<?= $limit ?>" required><?= escapeHtml($value) ?></textarea>
            <?php else: ?>
              <input name="<?= $field ?>" type="<?= in_array($type, ['email', 'password', 'tel'], true) ? $type : 'text' ?>" value="<?= $type === 'password' ? '' : escapeHtml($value) ?>" <?= in_array($type, ['select', 'decimal'], true) ? '' : 'maxlength="' . (int) $limit . '"' ?> <?= ($type === 'password' && $id) || $type === 'datetime' ? '' : 'required' ?> <?= $type === 'datetime' ? 'placeholder="ГГГГ-ММ-ДД ЧЧ:ММ:СС"' : '' ?> <?= $type === 'password' ? 'autocomplete="new-password"' : '' ?>>
            <?php endif; ?>
            <?php if (isset($errors[$field])): ?><span class="post-error"><?= escapeHtml($errors[$field]) ?></span><?php endif; ?>
          </label>
        <?php endforeach; ?>
        <button class="btn btn--primary" type="submit">Сохранить</button>
      </form>
    <?php else: ?>
      <div class="admin__scroll"><table class="admin__table"><thead><tr><th>ID</th>
        <?php foreach ($columns as $column): ?><th><?= escapeHtml($fields[$column][0]) ?></th><?php endforeach; ?><th>Действия</th>
      </tr></thead><tbody>
        <?php foreach ($rows as $row): ?><tr><td><?= $row['id'] ?></td>
          <?php foreach ($columns as $column): ?><td><?= escapeHtml(mb_substr((string) $row[$column], 0, 120, 'UTF-8')) ?></td><?php endforeach; ?>
          <td><div class="admin__row-actions"><a href="admin.php?table=<?= $table ?>&edit=<?= $row['id'] ?>">Изменить</a>
            <?php if ($table === 'users' && ((int) $row['role_id'] === $adminRoleId || (int) $row['id'] === (int) $currentUser['id'])): ?>
              <span>Аккаунт защищён от удаления</span>
            <?php else: ?>
            <form method="post" class="admin-delete">
              <input type="hidden" name="csrfToken" value="<?= escapeHtml($_SESSION['csrfToken']) ?>">
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $row['id'] ?>">
              <button type="submit">Удалить</button>
            </form>
            <?php endif; ?>
          </div></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php if (!$rows): ?><p>Записей пока нет.</p><?php endif; ?>
      <nav class="admin__pages" aria-label="Страницы таблицы">
        <?php if ($page > 1): ?><a href="admin.php?table=<?= $table ?>&page=<?= $page - 1 ?>">← Предыдущие</a><?php endif; ?>
        <?php if ($hasNext): ?><a href="admin.php?table=<?= $table ?>&page=<?= $page + 1 ?>">Следующие →</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</div>
<?php require __DIR__ . '/notification.php'; ?>
<script src="main.js"></script>
</body>
</html>
