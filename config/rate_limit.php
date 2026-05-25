<?php
declare(strict_types=1);

/**
 * Ограничение частоты запросов по IP (защита от флуда и простого DDoS на уровне приложения).
 * Для серьёзных атак дополнительно настройте firewall / Cloudflare / лимиты Apache.
 */
function rate_limit_settings(): array
{
    return [
        'global_per_minute'   => 120,
        'post_per_minute'     => 40,
        'auth_post_per_minute'=> 12,
        'upload_per_minute'   => 20,
    ];
}

function rate_limit_storage_dir(): string
{
    return dirname(__DIR__) . '/storage/rate_limit';
}

function rate_limit_client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

/**
 * @return array{hits: list<int>}
 */
function rate_limit_read(string $bucket): array
{
    $file = rate_limit_storage_dir() . '/' . hash('sha256', $bucket) . '.json';
    if (!is_file($file)) {
        return ['hits' => []];
    }

    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return ['hits' => []];
    }

    $data = json_decode($raw, true);

    return is_array($data) && isset($data['hits']) && is_array($data['hits']) ? $data : ['hits' => []];
}

/**
 * @param array{hits: list<int>} $data
 */
function rate_limit_write(string $bucket, array $data): void
{
    $dir = rate_limit_storage_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return;
    }

    $file = $dir . '/' . hash('sha256', $bucket) . '.json';
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

function rate_limit_check(string $bucket, int $maxRequests, int $windowSeconds): bool
{
    if ($maxRequests <= 0 || $windowSeconds <= 0) {
        return true;
    }

    $now = time();
    $cutoff = $now - $windowSeconds;
    $data = rate_limit_read($bucket);

    $hits = [];
    foreach ($data['hits'] as $ts) {
        if (is_int($ts) && $ts > $cutoff) {
            $hits[] = $ts;
        }
    }

    if (count($hits) >= $maxRequests) {
        return false;
    }

    $hits[] = $now;
    $data['hits'] = $hits;
    rate_limit_write($bucket, $data);

    return true;
}

function rate_limit_deny(int $retryAfterSeconds = 60): void
{
    if (!headers_sent()) {
        http_response_code(429);
        header('Retry-After: ' . (string) max(1, $retryAfterSeconds));
        header('Content-Type: text/html; charset=UTF-8');
    }

    $retry = max(1, $retryAfterSeconds);
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Слишком много запросов</title><link rel="stylesheet" href="layout.css"></head><body class="page">'
        . '<main class="content content--narrow"><section class="section">'
        . '<h1 class="page-title">Слишком много запросов</h1>'
        . '<p class="alert alert--error">С вашего IP поступает слишком много обращений. Подождите '
        . (int) $retry . ' сек. и попробуйте снова.</p>'
        . '<p><a href="index.php">На главную</a></p></section></main></body></html>';
    exit;
}

function rate_limit_guard(): void
{
    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (str_contains($scriptPath, '/admin/')) {
        return;
    }

    $cfg = rate_limit_settings();
    $ip = rate_limit_client_ip();
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if (!rate_limit_check('global:' . $ip, (int) $cfg['global_per_minute'], 60)) {
        rate_limit_deny(60);
    }

    if ($method === 'POST') {
        if (!rate_limit_check('post:' . $ip, (int) $cfg['post_per_minute'], 60)) {
            rate_limit_deny(60);
        }

        $authScripts = ['login.php', 'register.php', 'verify.php'];
        if (in_array($script, $authScripts, true)) {
            if (!rate_limit_check('auth:' . $ip, (int) $cfg['auth_post_per_minute'], 60)) {
                rate_limit_deny(120);
            }
        }

        if ($script === 'account.php') {
            if (!rate_limit_check('account:' . $ip, (int) $cfg['post_per_minute'], 60)) {
                rate_limit_deny(60);
            }
        }
    }

    if ($script === 'avatar.php') {
        if (!rate_limit_check('avatar:' . $ip, (int) $cfg['upload_per_minute'], 60)) {
            rate_limit_deny(60);
        }
    }

    if (str_contains($scriptPath, '/api/')) {
        if (!rate_limit_check('api:' . $ip, 90, 60)) {
            rate_limit_deny(60);
        }
        if ($script === 'match.php' && $method === 'POST') {
            if (!rate_limit_check('api-match:' . $ip, 30, 60)) {
                rate_limit_deny(60);
            }
        }
    }
}
