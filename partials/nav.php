<?php
declare(strict_types=1);

$navActive = $navActive ?? '';
$logged = auth_user_id() !== null;
$who = auth_user_display_name();
$navAvatarUrl = null;
if ($logged) {
    if (!function_exists('avatar_url_for_user')) {
        require_once dirname(__DIR__) . '/config/avatar.php';
    }
    if (!function_exists('user_find_by_id')) {
        require_once dirname(__DIR__) . '/config/database.php';
    }
    $navUid = (int) auth_user_id();
    $navAvatarPath = auth_user_avatar_path();
    if ($navAvatarPath === null && $navUid > 0) {
        $navPdo = db_connect();
        if ($navPdo !== null) {
            bootstrap_database($navPdo);
            $navUser = user_find_by_id($navPdo, $navUid);
            if ($navUser !== null && !empty($navUser['avatar_path'])) {
                $navAvatarPath = (string) $navUser['avatar_path'];
                auth_set_avatar_path($navAvatarPath);
            }
        }
    }
    $navAvatarUrl = avatar_url_for_user($navUid, $navAvatarPath);
}
?>
<header class="topbar">
    <div class="topbar__inner">
        <a class="brand" href="index.php">Напарник<span>.</span>game</a>
        <nav class="nav" aria-label="Основное меню">
            <a href="index.php" class="<?= $navActive === 'home' ? 'is-active' : '' ?>">Главная</a>
            <a href="games.php" class="<?= $navActive === 'games' ? 'is-active' : '' ?>">Игры</a>
            <a href="match.php" class="<?= $navActive === 'match' ? 'is-active' : '' ?>">Поиск</a>
            <a href="account.php" class="<?= $navActive === 'account' ? 'is-active' : '' ?>">Личный кабинет</a>
            <?php if (function_exists('auth_is_admin') && auth_is_admin()): ?>
                <a href="admin/stats.php" class="<?= $navActive === 'admin' ? 'is-active' : '' ?>">Админ</a>
            <?php endif; ?>
        </nav>
        <div class="nav-auth">
            <?php if ($logged): ?>
                <span class="nav-auth__user" title="Профиль">
                    <?php if ($navAvatarUrl !== null): ?>
                        <img class="nav-auth__avatar" src="<?= htmlspecialchars($navAvatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" width="28" height="28">
                    <?php endif; ?>
                    <?= htmlspecialchars((string) $who, ENT_QUOTES, 'UTF-8') ?>
                </span>
                <a href="logout.php">Выход</a>
            <?php else: ?>
                <a href="login.php">Вход</a>
                <a href="register.php">Регистрация</a>
            <?php endif; ?>
        </div>
    </div>
</header>
