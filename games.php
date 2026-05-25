<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';

$pdo = db_connect();
bootstrap_database($pdo);

$games = fetch_games_for_home($pdo);
$navActive = 'games';
$highlight = isset($_GET['game']) ? preg_replace('/[^a-z0-9_-]/i', '', (string) $_GET['game']) : '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Игры — поиск напарников</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content">
        <section class="section">
            <h1 class="page-title">Игры</h1>
            <p class="intro">Выберите игру, чтобы указать её в профиле и подбирать соигроков по ролям, рангу и времени игры.</p>

            <ul class="games-list">
                <?php foreach ($games as $g): ?>
                    <?php
                    $slug = htmlspecialchars((string) ($g['slug'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $slugRaw = (string) ($g['slug'] ?? '');
                    $title = htmlspecialchars((string) ($g['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $blurb = htmlspecialchars((string) ($g['blurb'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $active = $highlight !== '' && strcasecmp($highlight, $slugRaw) === 0;
                    $href = 'game.php?slug=' . rawurlencode($slugRaw);
                    ?>
                    <li id="game-<?= $slug ?>" class="games-list__item<?= $active ? ' games-list__item--active' : '' ?>">
                        <a class="games-list__link" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>">
                            <strong><?= $title ?></strong>
                            <?php if ($blurb !== ''): ?>
                                <span class="muted"> — <?= $blurb ?></span>
                            <?php endif; ?>
                            <span class="games-list__chev muted"> →</span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
