<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';

$pdo = db_connect();
bootstrap_database($pdo);

$slugRaw = isset($_GET['slug']) ? (string) $_GET['slug'] : '';
$slugKey = preg_replace('/[^a-z0-9_-]/i', '', $slugRaw) ?? '';

$game = $slugKey !== '' ? fetch_game_by_slug($pdo, $slugKey) : null;
$players = [];
if ($game !== null && isset($game['id'])) {
    $players = fetch_players_for_game($pdo, (int) $game['id']);
}

$navActive = 'games';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $game !== null ? htmlspecialchars((string) $game['title'], ENT_QUOTES, 'UTF-8') . ' — ' : '' ?>Игра</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content">
        <?php if ($game === null): ?>
            <section class="section">
                <h1 class="page-title">Игра не найдена</h1>
                <p class="intro">Проверьте ссылку или вернитесь в <a href="games.php">каталог игр</a>.</p>
            </section>
        <?php else: ?>
            <?php
            $title = htmlspecialchars((string) ($game['title'] ?? ''), ENT_QUOTES, 'UTF-8');
            $blurb = htmlspecialchars((string) ($game['blurb'] ?? ''), ENT_QUOTES, 'UTF-8');
            $desc = trim((string) ($game['description'] ?? ''));
            $descHtml = $desc !== '' ? nl2br(htmlspecialchars($desc, ENT_QUOTES, 'UTF-8')) : '';
            ?>
            <section class="section">
                <p class="crumbs"><a href="games.php">Игры</a> <span class="muted">/</span> <?= $title ?></p>
                <h1 class="page-title"><?= $title ?></h1>
                <?php if ($blurb !== ''): ?>
                    <p class="intro"><?= $blurb ?></p>
                <?php endif; ?>
            </section>

            <section class="section intro-block game-detail">
                <h2 class="section-title" style="margin-top:0">О игре</h2>
                <?php if ($descHtml !== ''): ?>
                    <div class="game-description"><?= $descHtml ?></div>
                <?php else: ?>
                    <p class="muted">Подробное описание скоро появится.</p>
                <?php endif; ?>
            </section>

            <section class="section">
                <h2 class="section-title">Игроки в поиске напарников</h2>
                <p class="intro">Список формируется из личного кабинета: после входа отметьте игры, в которые играете.</p>

                <?php if ($players === []): ?>
                    <p class="muted">Пока никто не добавил эту игру в профиль.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Имя на сайте</th>
                                    <th>Ник в игре</th>
                                    <th>Ранг / роль</th>
                                    <th>Уровень</th>
                                    <th>Регион</th>
                                    <th>Позиция</th>
                                    <th>Профиль</th>
                                    <th>Обновлено</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($players as $p): ?>
                                    <?php
                                    $profileUrl = trim((string) ($p['profile_url'] ?? ''));
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) ($p['display_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($p['in_game_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($p['rank_note'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= !empty($p['skill_level']) ? (int) $p['skill_level'] : '—' ?></td>
                                        <td><?= htmlspecialchars((string) ($p['region'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($p['position'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?php if ($profileUrl !== ''): ?>
                                                <a href="<?= htmlspecialchars($profileUrl, ENT_QUOTES, 'UTF-8') ?>"
                                                   target="_blank" rel="noopener noreferrer">Открыть</a>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="muted"><?= htmlspecialchars((string) ($p['updated_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
