<?php
declare(strict_types=1);

/**
 * Скопируйте в admin.local.php и укажите email вашего админ-аккаунта.
 * При загрузке сайта этим пользователям выставится is_admin = 1.
 */
return [
    'bootstrap_emails' => [
        'your-admin@example.com',
    ],
];
