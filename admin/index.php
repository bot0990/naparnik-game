<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$tables = admin_table_definitions();
$flashOk = flash_take('ok');
$flashErr = flash_take('err');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <?php require dirname(__DIR__) . '/partials/admin-head.php'; ?>
    <title>Админ-панель</title>
</head>
<body class="page page--admin">
    <?php require dirname(__DIR__) . '/partials/admin-nav.php'; ?>

    <main class="content">
        <section class="section">
            <h1 class="page-title">База данных</h1>
            <p class="intro">Просмотр и редактирование таблиц. Изменения применяются сразу в MySQL.
                <a href="stats.php">Статистика сайта →</a></p>

            <?php if ($flashOk !== null): ?>
                <p class="alert alert--ok"><?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($flashErr !== null): ?>
                <p class="alert alert--error"><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <div class="admin-tiles">
                <?php foreach ($tables as $key => $def): ?>
                    <a class="admin-tile card" href="table.php?table=<?= urlencode($key) ?>">
                        <h2 class="admin-tile__title"><?= htmlspecialchars((string) $def['label'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="admin-tile__meta muted"><?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?></p>
                    </a>
                <?php endforeach; ?>
            </div>

            <p class="muted admin-hint">
                Чтобы назначить себя администратором, скопируйте
                <code>config/admin.local.example.php</code> в <code>config/admin.local.php</code>
                и укажите свой email, затем обновите любую страницу сайта.
            </p>
        </section>
    </main>
</body>
</html>
