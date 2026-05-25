<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/strings.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/avatar.php';

$pdo = db_connect();
bootstrap_database($pdo);

$navActive = 'account';
$uid = auth_user_id();

$flashOk = flash_take('ok');
$flashErr = flash_take('err');

$activeTab = (string) ($_GET['tab'] ?? 'profile');
if (!in_array($activeTab, ['profile', 'edit', 'games'], true)) {
    $activeTab = 'profile';
}

/**
 * @param array<string, mixed> $arr
 */
function account_post_game_field(array $arr, int $gameId): string
{
    if (!isset($arr[$gameId]) && !isset($arr[(string) $gameId])) {
        return '';
    }
    $v = $arr[$gameId] ?? $arr[(string) $gameId] ?? '';

    return trim((string) $v);
}

function account_redirect(string $tab): void
{
    header('Location: account.php?tab=' . rawurlencode($tab), true, 302);
    exit;
}

if ($uid !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (
        str_contains($contentType, 'multipart/form-data')
        && $_POST === []
        && ($_FILES === [] || !isset($_FILES['avatar']))
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
    ) {
        flash_set('err', 'Файл слишком большой для сервера. Уменьшите изображение (до 2 МБ) или увеличьте upload_max_filesize в PHP.');
        account_redirect('edit');
    }

    $action = (string) ($_POST['action'] ?? 'games');
    $redirectTab = $action === 'profile' ? 'edit' : 'games';

    if (!csrf_verify($_POST['csrf'] ?? null)) {
        flash_set('err', 'Сессия устарела. Попробуйте снова.');
        account_redirect($redirectTab);
    }

    if ($action === 'profile') {
        $display = trim((string) ($_POST['display_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $removeAvatar = isset($_POST['remove_avatar']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('err', 'Укажите корректный email.');
            account_redirect('edit');
        }
        if (app_strlen($display) < 2 || app_strlen($display) > 64) {
            flash_set('err', 'Имя (ник) от 2 до 64 символов.');
            account_redirect('edit');
        }
        if (user_email_taken_by_other($pdo, $email, $uid)) {
            flash_set('err', 'Этот email уже используется другим аккаунтом.');
            account_redirect('edit');
        }

        $userRow = user_find_by_id($pdo, $uid);
        if ($userRow === null) {
            flash_set('err', 'Пользователь не найден.');
            account_redirect('edit');
        }

        $currentAvatar = isset($userRow['avatar_path']) ? (string) $userRow['avatar_path'] : null;
        $newAvatar = $currentAvatar !== '' ? $currentAvatar : null;

        if ($removeAvatar) {
            avatar_delete_file($newAvatar);
            $newAvatar = null;
            user_update_avatar($pdo, $uid, null);
            auth_set_avatar_path(null);
        } elseif (isset($_FILES['avatar']) && is_array($_FILES['avatar'])) {
            $uploadResult = avatar_process_upload($uid, $newAvatar, $_FILES['avatar']);
            if (!$uploadResult['ok']) {
                flash_set('err', $uploadResult['error'] !== ''
                    ? $uploadResult['error']
                    : 'Не удалось загрузить аватар.');
                account_redirect('edit');
            }
            if ($uploadResult['path'] !== null && $uploadResult['path'] !== $newAvatar) {
                $newAvatar = $uploadResult['path'];
                if (!user_update_avatar($pdo, $uid, $newAvatar)) {
                    flash_set('err', 'Файл загружен, но не удалось обновить профиль в базе.');
                    account_redirect('edit');
                }
                auth_set_avatar_path($newAvatar);
            } elseif ($uploadResult['path'] !== null && $uploadResult['path'] === $newAvatar) {
                user_update_avatar($pdo, $uid, $newAvatar);
                auth_set_avatar_path($newAvatar);
            }
        }

        if (!user_update_profile($pdo, $uid, $email, $display)) {
            flash_set('err', 'Не удалось сохранить профиль.');
            account_redirect('edit');
        }

        $_SESSION['user_display_name'] = $display;
        flash_set('ok', 'Профиль сохранён.');
        account_redirect('profile');
    }

    $selected = isset($_POST['games']) && is_array($_POST['games']) ? $_POST['games'] : [];
    $ignMap = isset($_POST['in_game_name']) && is_array($_POST['in_game_name']) ? $_POST['in_game_name'] : [];
    $rankMap = isset($_POST['rank_note']) && is_array($_POST['rank_note']) ? $_POST['rank_note'] : [];
    $urlMap = isset($_POST['profile_url']) && is_array($_POST['profile_url']) ? $_POST['profile_url'] : [];
    $skillMap = isset($_POST['skill_level']) && is_array($_POST['skill_level']) ? $_POST['skill_level'] : [];
    $regionMap = isset($_POST['region']) && is_array($_POST['region']) ? $_POST['region'] : [];
    $positionMap = isset($_POST['position']) && is_array($_POST['position']) ? $_POST['position'] : [];

    $perGame = [];
    $invalidUrl = false;
    $invalidSkill = false;
    foreach ($selected as $gidRaw) {
        $gid = (int) $gidRaw;
        if ($gid <= 0) {
            continue;
        }
        $ign = account_post_game_field($ignMap, $gid);
        $rn = account_post_game_field($rankMap, $gid);
        $urlRaw = account_post_game_field($urlMap, $gid);
        $regionRaw = account_post_game_field($regionMap, $gid);
        $posRaw = account_post_game_field($positionMap, $gid);
        $skillRaw = account_post_game_field($skillMap, $gid);
        $profileUrl = null;
        if ($urlRaw !== '') {
            $profileUrl = normalize_game_profile_url($urlRaw);
            if ($profileUrl === null) {
                $invalidUrl = true;
            }
        }
        $skillVal = null;
        if ($skillRaw !== '') {
            $skillVal = parse_skill_level_value($skillRaw);
            if ($skillVal === null) {
                $invalidSkill = true;
            }
        }
        $perGame[$gid] = [
            'in_game_name' => $ign !== '' ? $ign : null,
            'rank_note'    => $rn !== '' ? $rn : null,
            'profile_url'  => $profileUrl,
            'skill_level'  => $skillVal,
            'region'       => $regionRaw !== '' ? $regionRaw : null,
            'position'     => $posRaw !== '' ? $posRaw : null,
        ];
    }

    if ($invalidUrl) {
        flash_set('err', 'Одна или несколько ссылок на профиль указаны неверно. Используйте адрес вида https://…');
        account_redirect('games');
    }
    if ($invalidSkill) {
        flash_set('err', 'Уровень для API поиска должен быть от 1 до 10.');
        account_redirect('games');
    }

    if (user_save_game_listings($pdo, $uid, $selected, $perGame)) {
        flash_set('ok', 'Список игр и данные по каждой игре сохранены.');
    } else {
        flash_set('err', 'Не удалось сохранить. Проверьте подключение к базе.');
    }
    account_redirect('games');
}

$games = fetch_games_for_home($pdo);
$selectedIds = $uid !== null ? fetch_user_listing_game_ids($pdo, $uid) : [];
$detailsByGame = $uid !== null ? fetch_user_player_game_details($pdo, $uid) : [];
$userRow = $uid !== null ? user_find_by_id($pdo, $uid) : null;
$avatarUrl = ($uid !== null && $userRow !== null)
    ? avatar_url_for_user($uid, isset($userRow['avatar_path']) ? (string) $userRow['avatar_path'] : null)
    : null;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Личный кабинет</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content">
        <section class="section">
            <h1 class="page-title">Личный кабинет</h1>

            <?php if ($flashOk): ?>
                <p class="alert alert--ok"><?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($flashErr): ?>
                <p class="alert alert--error"><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <?php if ($uid === null): ?>
                <p class="intro">Войдите или зарегистрируйтесь, чтобы отмечать игры и появляться в списках игроков на странице каждой игры.</p>
                <p>
                    <a class="btn btn--primary" href="login.php">Вход</a>
                    <a class="btn btn--ghost" href="register.php">Регистрация</a>
                </p>
            <?php else: ?>
                <nav class="account-tabs" aria-label="Разделы личного кабинета">
                    <a href="account.php?tab=profile"
                       class="btn <?= $activeTab === 'profile' ? 'btn--primary' : 'btn--ghost' ?>"
                       <?= $activeTab === 'profile' ? 'aria-current="page"' : '' ?>>Профиль</a>
                    <a href="account.php?tab=games"
                       class="btn <?= $activeTab === 'games' ? 'btn--primary' : 'btn--ghost' ?>"
                       <?= $activeTab === 'games' ? 'aria-current="page"' : '' ?>>Игры</a>
                </nav>

                <?php if ($activeTab === 'profile'): ?>
                    <div class="intro-block account-panel">
                        <h2 class="section-title" style="margin-top:0">Мой профиль</h2>

                        <div class="profile-view">
                            <div class="profile-view__avatar">
                                <?php if ($avatarUrl !== null): ?>
                                    <img class="profile-avatar__img" src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>"
                                         alt="Аватар" width="120" height="120">
                                <?php else: ?>
                                    <div class="profile-avatar__placeholder profile-avatar__placeholder--lg" aria-hidden="true">
                                        <?= htmlspecialchars(app_strtoupper(app_substr((string) ($userRow['display_name'] ?? '?'), 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="profile-view__info">
                                <p class="profile-view__name"><?= htmlspecialchars((string) ($userRow['display_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                <dl class="profile-view__details">
                                    <div class="profile-view__row">
                                        <dt>Email</dt>
                                        <dd><?= htmlspecialchars((string) ($userRow['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd>
                                    </div>
                                </dl>
                            </div>
                        </div>

                        <p style="margin-top:1.25rem">
                            <a class="btn btn--primary" href="account.php?tab=edit">Редактировать профиль</a>
                        </p>
                    </div>
                <?php elseif ($activeTab === 'edit'): ?>
                    <div class="intro-block account-panel">
                        <h2 class="section-title" style="margin-top:0">Редактирование профиля</h2>
                        <p class="muted" style="margin-bottom:1rem">
                            Измените имя, email или аватар. После сохранения вы вернётесь в профиль.
                        </p>

                        <form class="form-stack" method="post" action="account.php?tab=edit" enctype="multipart/form-data">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="profile">

                            <div class="profile-avatar">
                                <?php if ($avatarUrl !== null): ?>
                                    <img class="profile-avatar__img" src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>"
                                         alt="Аватар" width="96" height="96">
                                <?php else: ?>
                                    <div class="profile-avatar__placeholder" aria-hidden="true">
                                        <?= htmlspecialchars(app_strtoupper(app_substr((string) ($userRow['display_name'] ?? '?'), 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php endif; ?>
                                <div class="profile-avatar__controls">
                                    <label class="field">
                                        <span class="field__label">Аватар</span>
                                        <input class="field__input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
                                    </label>
                                    <p class="muted" style="margin:0;font-size:0.85rem">JPG, PNG, WebP или GIF, до 2 МБ.</p>
                                    <?php if ($avatarUrl !== null): ?>
                                        <label class="pick" style="margin-top:0.5rem">
                                            <input type="checkbox" name="remove_avatar" value="1">
                                            Удалить текущий аватар
                                        </label>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <label class="field">
                                <span class="field__label">Имя / ник на сайте</span>
                                <input class="field__input" type="text" name="display_name" required maxlength="64"
                                       value="<?= htmlspecialchars((string) ($userRow['display_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            </label>

                            <label class="field">
                                <span class="field__label">Email</span>
                                <input class="field__input" type="email" name="email" required maxlength="190"
                                       value="<?= htmlspecialchars((string) ($userRow['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                       autocomplete="email">
                            </label>

                            <p>
                                <button class="btn btn--primary" type="submit">Сохранить</button>
                                <a class="btn btn--ghost" href="account.php?tab=profile">Отмена</a>
                            </p>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="intro-block account-panel">
                        <h2 class="section-title" style="margin-top:0">Игры в каталоге напарников</h2>
                        <p class="muted" style="margin-bottom:1rem">
                            Отметьте игры и для <strong>каждой</strong> укажите данные для каталога и для <a href="match.php">поиска напарника</a> (уровень, регион, роль).
                        </p>

                        <?php
                        $hasIds = false;
                        foreach ($games as $g) {
                            if (!empty($g['id'])) {
                                $hasIds = true;
                                break;
                            }
                        }
                        ?>

                        <?php if (!$hasIds): ?>
                            <p class="alert alert--error">База данных недоступна — сохранение игр невозможно.</p>
                        <?php else: ?>
                            <form class="form-stack" method="post" action="account.php?tab=games">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="games">

                                <div class="per-game-list">
                                    <?php foreach ($games as $g): ?>
                                        <?php
                                        $gid = isset($g['id']) ? (int) $g['id'] : 0;
                                        if ($gid <= 0) {
                                            continue;
                                        }
                                        $checked = in_array($gid, $selectedIds, true);
                                        $d = $detailsByGame[$gid] ?? [
                                            'in_game_name' => '', 'rank_note' => '', 'profile_url' => '',
                                            'skill_level' => null, 'region' => '', 'position' => '',
                                        ];
                                        $ignVal = htmlspecialchars($d['in_game_name'], ENT_QUOTES, 'UTF-8');
                                        $rnVal = htmlspecialchars($d['rank_note'], ENT_QUOTES, 'UTF-8');
                                        $urlVal = htmlspecialchars($d['profile_url'], ENT_QUOTES, 'UTF-8');
                                        $regionVal = htmlspecialchars($d['region'], ENT_QUOTES, 'UTF-8');
                                        $posVal = htmlspecialchars($d['position'], ENT_QUOTES, 'UTF-8');
                                        $skillVal = $d['skill_level'] !== null ? (int) $d['skill_level'] : '';
                                        $title = htmlspecialchars((string) ($g['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <div class="per-game-card">
                                            <label class="per-game-card__head pick">
                                                <input type="checkbox" name="games[]" value="<?= $gid ?>" <?= $checked ? 'checked' : '' ?>>
                                                <span class="per-game-card__title"><?= $title ?></span>
                                            </label>
                                            <div class="per-game-card__fields per-game-card__fields--match">
                                                <label class="field field--compact">
                                                    <span class="field__label">Ник в этой игре</span>
                                                    <input class="field__input" type="text"
                                                           name="in_game_name[<?= $gid ?>]" maxlength="64"
                                                           value="<?= $ignVal ?>"
                                                           placeholder="Steam, BattleTag, Riot ID…">
                                                </label>
                                                <label class="field field--compact">
                                                    <span class="field__label">Уровень для поиска (1–10)</span>
                                                    <input class="field__input" type="number"
                                                           name="skill_level[<?= $gid ?>]" min="1" max="10"
                                                           value="<?= $skillVal !== '' ? (int) $skillVal : '' ?>"
                                                           placeholder="5">
                                                </label>
                                                <label class="field field--compact">
                                                    <span class="field__label">Регион</span>
                                                    <input class="field__input" type="text"
                                                           name="region[<?= $gid ?>]" maxlength="64"
                                                           value="<?= $regionVal ?>"
                                                           placeholder="EU West, RU…">
                                                </label>
                                                <label class="field field--compact">
                                                    <span class="field__label">Позиция / роль</span>
                                                    <input class="field__input" type="text"
                                                           name="position[<?= $gid ?>]" maxlength="64"
                                                           value="<?= $posVal ?>"
                                                           placeholder="AWP, саппорт…">
                                                </label>
                                                <label class="field field--compact per-game-card__field--full">
                                                    <span class="field__label">Примечание (ранг, сервер)</span>
                                                    <input class="field__input" type="text"
                                                           name="rank_note[<?= $gid ?>]" maxlength="160"
                                                           value="<?= $rnVal ?>"
                                                           placeholder="Доп. информация для каталога">
                                                </label>
                                                <label class="field field--compact per-game-card__field--full">
                                                    <span class="field__label">Ссылка на игровой профиль</span>
                                                    <input class="field__input" type="url"
                                                           name="profile_url[<?= $gid ?>]" maxlength="512"
                                                           value="<?= $urlVal ?>"
                                                           placeholder="https://steamcommunity.com/id/…">
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <button class="btn btn--primary" type="submit">Сохранить игры</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
