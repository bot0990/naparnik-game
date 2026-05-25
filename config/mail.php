<?php
declare(strict_types=1);

function mail_settings(): array
{
    return [
        'from_email' => 'noreply@naparnik.game',
        'from_name'  => 'Напарник.game',
        // На локальном MAMP mail() часто недоступен — код пишется в лог для тестирования.
        'log_only'   => true,
        'log_path'   => dirname(__DIR__) . '/logs/mail.log',
    ];
}

function mail_send_verification_code(string $toEmail, string $code): bool
{
    $cfg = mail_settings();
    $subject = 'Код подтверждения — Напарник.game';
    $body = "Здравствуйте!\n\n"
        . "Ваш код подтверждения email: {$code}\n\n"
        . "Код действует 15 минут. Если вы не регистрировались на Напарник.game, проигнорируйте это письмо.\n";

    if (!empty($cfg['log_only'])) {
        return mail_log_verification($toEmail, $code, $subject, $body, $cfg);
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . mail_format_address($cfg['from_name'], $cfg['from_email']),
    ];

    return @mail($toEmail, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers));
}

function mail_format_address(string $name, string $email): string
{
    $safeName = str_replace(['"', "\r", "\n"], '', $name);

    return sprintf('"%s" <%s>', $safeName, $email);
}

function mail_log_verification(string $toEmail, string $code, string $subject, string $body, array $cfg): bool
{
    $logPath = (string) ($cfg['log_path'] ?? '');
    if ($logPath === '') {
        return false;
    }

    $dir = dirname($logPath);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }

    $entry = sprintf(
        "[%s] TO: %s | SUBJECT: %s | CODE: %s\n%s\n---\n",
        date('Y-m-d H:i:s'),
        $toEmail,
        $subject,
        $code,
        $body
    );

    return file_put_contents($logPath, $entry, FILE_APPEND | LOCK_EX) !== false;
}
