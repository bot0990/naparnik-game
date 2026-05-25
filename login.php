<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/mail.php';

$pdo = db_connect();
bootstrap_database($pdo);

if (auth_user_id() !== null) {
    header('Location: ' . (auth_is_admin() ? 'admin/stats.php' : 'account.php'), true, 302);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $pass = (string) ($_POST['password'] ?? '');

        $user = user_find_by_email($pdo, $email);
        if ($user === null || !password_verify($pass, (string) $user['password_hash'])) {
            $error = 'Неверный email или пароль.';
        } elseif (!user_is_email_verified($user)) {
            $userId = (int) $user['id'];
            $code = user_issue_verification_code($pdo, $userId);
            if ($code === null) {
                $error = 'Email не подтверждён. Не удалось отправить код.';
            } elseif (!mail_send_verification_code((string) $user['email'], $code)) {
                $error = 'Email не подтверждён. Не удалось отправить письмо с кодом.';
            } else {
                auth_set_pending_verification($userId, (string) $user['email'], (string) $user['display_name']);
                flash_set('ok', 'Подтвердите email — код отправлен на вашу почту.');
                header('Location: verify.php', true, 302);
                exit;
            }
        } else {
            $userId = (int) $user['id'];
            $isAdmin = !empty($user['is_admin']);
            auth_set_user($userId, (string) $user['display_name'], null, $isAdmin);
            $full = user_find_by_id($pdo, $userId);
            if ($full !== null && !empty($full['avatar_path'])) {
                auth_set_avatar_path((string) $full['avatar_path']);
            }
            flash_set('ok', 'Вы вошли в аккаунт.');
            header('Location: ' . ($isAdmin ? 'admin/stats.php' : 'account.php'), true, 302);
            exit;
        }
    }
}

$navActive = '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вход</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content content--narrow">
        <section class="section">
            <h1 class="page-title">Вход</h1>
            <p class="intro">Войдите, чтобы управлять играми в каталоге напарников.</p>

            <?php if ($error !== ''): ?>
                <p class="alert alert--error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form class="form-stack" method="post" action="login.php" autocomplete="on">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <label class="field">
                    <span class="field__label">Email</span>
                    <input class="field__input" type="email" name="email" required maxlength="190"
                           value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                           autocomplete="username">
                </label>

                <label class="field">
                    <span class="field__label">Пароль</span>
                    <input class="field__input" type="password" name="password" required autocomplete="current-password">
                </label>

                <button class="btn btn--primary" type="submit">Войти</button>
            </form>

            <p class="muted" style="margin-top:1.5rem">Нет аккаунта? <a href="register.php">Регистрация</a></p>
        </section>
    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
