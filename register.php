<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/mail.php';

$pdo = db_connect();
bootstrap_database($pdo);

if (auth_user_id() !== null) {
    header('Location: account.php', true, 302);
    exit;
}

if (auth_pending_verification_user_id() !== null) {
    header('Location: verify.php', true, 302);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $pass = (string) ($_POST['password'] ?? '');
        $pass2 = (string) ($_POST['password_confirm'] ?? '');
        $display = trim((string) ($_POST['display_name'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Укажите корректный email.';
        } elseif (mb_strlen($pass) < 8) {
            $error = 'Пароль не короче 8 символов.';
        } elseif ($pass !== $pass2) {
            $error = 'Пароли не совпадают.';
        } elseif (mb_strlen($display) < 2 || mb_strlen($display) > 64) {
            $error = 'Имя (ник) от 2 до 64 символов.';
        } elseif (user_find_by_email($pdo, $email) !== null) {
            $error = 'Этот email уже зарегистрирован.';
        } else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            if ($hash === false) {
                $error = 'Ошибка хеширования пароля.';
            } else {
                $newId = user_create($pdo, $email, $hash, $display);
                if ($newId === null) {
                    $error = 'Не удалось создать аккаунт. Проверьте подключение к базе.';
                } else {
                    $code = user_issue_verification_code($pdo, $newId);
                    if ($code === null) {
                        $error = 'Аккаунт создан, но не удалось сформировать код подтверждения.';
                    } elseif (!mail_send_verification_code($email, $code)) {
                        $error = 'Аккаунт создан, но не удалось отправить письмо с кодом.';
                    } else {
                        auth_set_pending_verification($newId, $email, $display);
                        flash_set('ok', 'Код подтверждения отправлен на ваш email.');
                        header('Location: verify.php', true, 302);
                        exit;
                    }
                }
            }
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
    <title>Регистрация</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content content--narrow">
        <section class="section">
            <h1 class="page-title">Регистрация</h1>
            <p class="intro">Создайте аккаунт, чтобы отмечать игры и попадать в списки напарников.</p>

            <?php if ($error !== ''): ?>
                <p class="alert alert--error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form class="form-stack" method="post" action="register.php" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <label class="field">
                    <span class="field__label">Email</span>
                    <input class="field__input" type="email" name="email" required maxlength="190"
                           value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </label>

                <label class="field">
                    <span class="field__label">Имя / ник на сайте</span>
                    <input class="field__input" type="text" name="display_name" required maxlength="64"
                           value="<?= htmlspecialchars((string) ($_POST['display_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </label>

                <label class="field">
                    <span class="field__label">Пароль</span>
                    <input class="field__input" type="password" name="password" required minlength="8" autocomplete="new-password">
                </label>

                <label class="field">
                    <span class="field__label">Повтор пароля</span>
                    <input class="field__input" type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
                </label>

                <button class="btn btn--primary" type="submit">Зарегистрироваться</button>
            </form>

            <p class="muted" style="margin-top:1.5rem">Уже есть аккаунт? <a href="login.php">Войти</a></p>
        </section>
    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
