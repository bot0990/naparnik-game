<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$table = trim((string) ($_GET['table'] ?? $_POST['table'] ?? ''));
if (!admin_table_exists($table)) {
    header('Location: index.php', true, 302);
    exit;
}

$def = admin_table_def($table);
$primary = $def['primary'];
$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);
$isNew = $id <= 0;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела. Обновите страницу.';
    } else {
        $postId = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : null;
        if ($postId !== null && $postId <= 0) {
            $postId = null;
        }
        $ok = admin_save_row($pdo, $table, $postId, $_POST);
        if ($ok) {
            flash_set('ok', $postId === null ? 'Запись создана.' : 'Запись сохранена.');
            header('Location: table.php?table=' . urlencode($table), true, 302);
            exit;
        }
        $error = 'Не удалось сохранить. Проверьте обязательные поля и формат данных.';
        $id = $postId ?? 0;
        $isNew = $postId === null;
    }
}

$row = [];
if (!$isNew && $id > 0) {
    $loaded = admin_get_row($pdo, $table, $id);
    if ($loaded === null) {
        flash_set('err', 'Запись не найдена.');
        header('Location: table.php?table=' . urlencode($table), true, 302);
        exit;
    }
    $row = $loaded;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($def['columns'] as $name => $meta) {
        if (!empty($meta['virtual'])) {
            continue;
        }
        if (isset($_POST[$name])) {
            $row[$name] = $_POST[$name];
        }
    }
}

$title = ($isNew ? 'Новая запись' : 'Редактирование') . ' — ' . $def['label'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <?php require dirname(__DIR__) . '/partials/admin-head.php'; ?>
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
</head>
<body class="page page--admin">
    <?php require dirname(__DIR__) . '/partials/admin-nav.php'; ?>

    <main class="content content--narrow">
        <section class="section">
            <p class="admin-breadcrumb">
                <a href="index.php">Таблицы</a> →
                <a href="table.php?table=<?= urlencode($table) ?>"><?= htmlspecialchars((string) $def['label'], ENT_QUOTES, 'UTF-8') ?></a>
            </p>
            <h1 class="page-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>

            <?php if ($error !== ''): ?>
                <p class="alert alert--error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form class="form-stack admin-form" method="post" action="edit.php">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="table" value="<?= htmlspecialchars($table, ENT_QUOTES, 'UTF-8') ?>">
                <?php if (!$isNew): ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                <?php endif; ?>

                <?php foreach ($def['columns'] as $name => $meta): ?>
                    <?php
                    if (!empty($meta['readonly']) && $isNew) {
                        continue;
                    }
                    $type = (string) ($meta['type'] ?? 'text');
                    $label = (string) ($meta['label'] ?? $name);
                    $val = $row[$name] ?? '';
                    if ($type === 'bool') {
                        $checked = !empty($val) || ($val === '1');
                    }
                    if ($type === 'datetime' && $val !== null && $val !== '') {
                        $val = str_replace(' ', 'T', substr((string) $val, 0, 16));
                    }
                    ?>
                    <label class="field">
                        <span class="field__label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ($type === 'textarea'): ?>
                            <textarea class="field__input" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" rows="5"
                                <?= !empty($meta['readonly']) ? 'readonly' : '' ?>><?= htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8') ?></textarea>
                        <?php elseif ($type === 'bool'): ?>
                            <input type="hidden" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" value="0">
                            <input class="field__input" type="checkbox" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" value="1"
                                <?= $checked ? 'checked' : '' ?>>
                        <?php elseif ($type === 'select'): ?>
                            <select class="field__input" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>">
                                <option value="">—</option>
                                <?php foreach ($meta['options'] ?? [] as $opt): ?>
                                    <option value="<?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>"
                                        <?= (string) $val === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($type === 'password'): ?>
                            <input class="field__input" type="password" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                   autocomplete="new-password" <?= $isNew && $table === 'users' ? 'required' : '' ?>>
                        <?php else: ?>
                            <input class="field__input"
                                   type="<?= $type === 'email' ? 'email' : ($type === 'int' ? 'number' : ($type === 'datetime' ? 'datetime-local' : 'text')) ?>"
                                   name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                   value="<?= htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8') ?>"
                                   <?= !empty($meta['readonly']) ? 'readonly' : '' ?>
                                   <?= !empty($meta['required']) && $isNew && empty($meta['virtual']) ? 'required' : '' ?>
                                   <?= !empty($meta['max']) ? 'maxlength="' . (int) $meta['max'] . '"' : '' ?>>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>

                <div class="admin-form__actions">
                    <button class="btn btn--primary" type="submit">Сохранить</button>
                    <a class="btn btn--ghost" href="table.php?table=<?= urlencode($table) ?>">Отмена</a>
                </div>
            </form>

            <?php if (!$isNew): ?>
                <form class="admin-delete-form" method="post" action="delete.php"
                      onsubmit="return confirm('Удалить эту запись безвозвратно?');">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="table" value="<?= htmlspecialchars($table, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="btn btn--danger" type="submit">Удалить запись</button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
