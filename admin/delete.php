<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php', true, 302);
    exit;
}

$table = trim((string) ($_POST['table'] ?? ''));
$id = (int) ($_POST['id'] ?? 0);

if (!csrf_verify($_POST['csrf'] ?? null)) {
    flash_set('err', 'Сессия устарела.');
    header('Location: ' . ($table !== '' && admin_table_exists($table) ? 'table.php?table=' . urlencode($table) : 'index.php'), true, 302);
    exit;
}

if (!admin_table_exists($table) || $id <= 0) {
    flash_set('err', 'Некорректный запрос.');
    header('Location: index.php', true, 302);
    exit;
}

if ($table === 'users' && $id === auth_user_id()) {
    flash_set('err', 'Нельзя удалить свой аккаунт из админки.');
    header('Location: table.php?table=users', true, 302);
    exit;
}

if (admin_delete_row($pdo, $table, $id)) {
    flash_set('ok', 'Запись удалена.');
} else {
    flash_set('err', 'Не удалось удалить запись.');
}

header('Location: table.php?table=' . urlencode($table), true, 302);
exit;
