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

$pendingId = auth_pending_verification_user_id();
$pendingEmail = auth_pending_verification_email();
$pendingDisplay = auth_pending_verification_display_name();

if ($pendingId === null || $pendingEmail === null || $pendingDisplay === null) {
    header('Location: register.php', true, 302);
    exit;
}

$error = '';
$info = flash_take('ok') ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела. Обновите страницу и попробуйте снова.';
    } else {
        $action = (string) ($_POST['action'] ?? 'verify');

        if ($action === 'resend') {
            $code = user_issue_verification_code($pdo, $pendingId);
            if ($code === null) {
                $error = 'Не удалось отправить код. Попробуйте позже.';
            } elseif (!mail_send_verification_code($pendingEmail, $code)) {
                $error = 'Не удалось отправить письмо. Проверьте настройки почты.';
            } else {
                $info = 'Новый код отправлен на ваш email.';
            }
        } else {
            $codeInput = trim((string) ($_POST['code'] ?? ''));

            if (user_verify_email_code($pdo, $pendingId, $codeInput)) {
                auth_clear_pending_verification();
                $full = user_find_by_id($pdo, $pendingId);
                $isAdmin = $full !== null && !empty($full['is_admin']);
                auth_set_user($pendingId, $pendingDisplay, null, $isAdmin);
                if ($full !== null && !empty($full['avatar_path'])) {
                    auth_set_avatar_path((string) $full['avatar_path']);
                }
                flash_set('ok', 'Email подтверждён. Добро пожаловать!');
                header('Location: ' . ($isAdmin ? 'admin/stats.php' : 'account.php'), true, 302);
                exit;
            }

            $error = 'Неверный или просроченный код. Запросите новый.';
        }
    }
}

$maskedEmail = $pendingEmail;
if (str_contains($maskedEmail, '@')) {
    [$local, $domain] = explode('@', $maskedEmail, 2);
    $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
    $maskedEmail = $visible . '***@' . $domain;
}

$navActive = '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Подтверждение email</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content content--narrow">
        <section class="section">
            <h1 class="page-title">Подтверждение email</h1>
            <p class="intro">
                Мы отправили 6-значный код на <strong><?= htmlspecialchars($maskedEmail, ENT_QUOTES, 'UTF-8') ?></strong>.
                Введите его ниже, чтобы завершить регистрацию.
            </p>

            <?php if ($info !== ''): ?>
                <p class="alert alert--ok"><?= htmlspecialchars($info, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="alert alert--error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form class="form-stack" method="post" action="verify.php" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="verify">

                <label class="field">
                    <span class="field__label">Код из письма</span>
                    <input class="field__input" type="text" name="code" required
                           inputmode="numeric" pattern="\d{6}" maxlength="6"
                           placeholder="123456" autocomplete="one-time-code">
                </label>

                <button class="btn btn--primary" type="submit">Подтвердить</button>
            </form>

            <form class="form-stack" method="post" action="verify.php" style="margin-top:1rem">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="resend">
                <button class="btn btn--ghost" type="submit">Отправить код повторно</button>
            </form>

            <p class="muted" style="margin-top:1.5rem">
                Неверный email? <a href="register.php">Зарегистрироваться заново</a>
            </p>
        </section>
    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
