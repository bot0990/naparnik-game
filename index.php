<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';

$pdo = db_connect();
bootstrap_database($pdo);
$games = fetch_games_for_home($pdo);

$navActive = 'home';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Напарник — поиск соигроков по критериям</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content">
        <section class="hero">
            <h1>Ищите напарников под свои критерии</h1>
            <p class="lead">
                Сервис для геймеров: укажите игру, роль, ранг, язык и удобное время — находите людей для рейтинга, клановых боёв или спокойного фарма.
            </p>
        </section>

        <section class="section intro-block" id="about">
            <h2>Что это за приложение</h2>
            <p>
                Это веб-приложение для подбора соигроков и команд: вы задаёте параметры (игра, стиль игры, опыт, регион), система показывает подходящих людей.
                Меньше случайных лобби — больше осмысленных матчей. Воспользуйтесь <a href="match.php">поиском напарника</a> или выберите игру во вкладке «Игры».
            </p>
        </section>

        <section class="section" aria-labelledby="games-heading">
            <h2 id="games-heading" class="section-title">Игры</h2>
            <p class="intro" style="margin-top:-0.5rem">Карточки открывают страницу игры: описание и список игроков из базы.</p>

            <div class="games-grid">
                <?php foreach ($games as $g): ?>
                    <?php
                    $slug = htmlspecialchars((string) ($g['slug'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $title = htmlspecialchars((string) ($g['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $blurb = htmlspecialchars((string) ($g['blurb'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $href = 'game.php?slug=' . rawurlencode($slug);
                    ?>
                    <a class="game-card" href="<?= $href ?>">
                        <h3 class="game-card__title"><?= $title ?></h3>
                        <?php if ($blurb !== ''): ?>
                            <p class="game-card__blurb"><?= $blurb ?></p>
                        <?php endif; ?>
                        <span class="game-card__hint">Подробнее и игроки →</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
