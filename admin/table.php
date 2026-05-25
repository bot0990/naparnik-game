<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$table = trim((string) ($_GET['table'] ?? ''));
if (!admin_table_exists($table)) {
    header('Location: index.php', true, 302);
    exit;
}

$def = admin_table_def($table);
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = admin_list_rows($pdo, $table, $page);
$rows = $result['rows'];
$total = $result['total'];
$perPage = $result['per_page'];
$pages = max(1, (int) ceil($total / $perPage));
$flashOk = flash_take('ok');
$flashErr = flash_take('err');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <?php require dirname(__DIR__) . '/partials/admin-head.php'; ?>
    <title><?= htmlspecialchars((string) $def['label'], ENT_QUOTES, 'UTF-8') ?> — админ</title>
</head>
<body class="page page--admin">
    <?php require dirname(__DIR__) . '/partials/admin-nav.php'; ?>

    <main class="content">
        <section class="section">
            <p class="admin-breadcrumb"><a href="index.php">Таблицы</a> → <?= htmlspecialchars((string) $def['label'], ENT_QUOTES, 'UTF-8') ?></p>
            <div class="admin-toolbar">
                <h1 class="page-title"><?= htmlspecialchars((string) $def['label'], ENT_QUOTES, 'UTF-8') ?></h1>
                <a class="btn btn--primary" href="edit.php?table=<?= urlencode($table) ?>">Добавить запись</a>
            </div>

            <?php if ($flashOk !== null): ?>
                <p class="alert alert--ok"><?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($flashErr !== null): ?>
                <p class="alert alert--error"><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <p class="muted">Всего записей: <?= (int) $total ?></p>

            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <?php foreach ($def['list_columns'] as $col): ?>
                                <th><?= htmlspecialchars($col, ENT_QUOTES, 'UTF-8') ?></th>
                            <?php endforeach; ?>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows === []): ?>
                            <tr>
                                <td colspan="<?= count($def['list_columns']) + 1 ?>" class="muted">Нет записей</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <?php $pk = (int) ($row[$def['primary']] ?? 0); ?>
                                <tr>
                                    <?php foreach ($def['list_columns'] as $col): ?>
                                        <?php
                                        $val = $row[$col] ?? '';
                                        if ($col === 'is_admin') {
                                            $val = !empty($val) ? 'да' : 'нет';
                                        }
                                        $display = $val === null || $val === '' ? '—' : (string) $val;
                                        if ($col === 'password_hash') {
                                            $display = '••••••';
                                        }
                                        ?>
                                        <td><?= htmlspecialchars($display, ENT_QUOTES, 'UTF-8') ?></td>
                                    <?php endforeach; ?>
                                    <td class="admin-table__actions">
                                        <a href="edit.php?table=<?= urlencode($table) ?>&amp;id=<?= $pk ?>">Изменить</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($pages > 1): ?>
                <nav class="admin-pager" aria-label="Страницы">
                    <?php if ($page > 1): ?>
                        <a href="table.php?table=<?= urlencode($table) ?>&amp;page=<?= $page - 1 ?>">← Назад</a>
                    <?php endif; ?>
                    <span class="muted">Стр. <?= $page ?> / <?= $pages ?></span>
                    <?php if ($page < $pages): ?>
                        <a href="table.php?table=<?= urlencode($table) ?>&amp;page=<?= $page + 1 ?>">Вперёд →</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
