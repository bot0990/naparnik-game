<?php
declare(strict_types=1);

require_once __DIR__ . '/rate_limit.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}

rate_limit_guard();

function auth_user_id(): ?int
{
    $id = $_SESSION['user_id'] ?? null;
    return is_numeric($id) ? (int) $id : null;
}

function auth_user_display_name(): ?string
{
    return isset($_SESSION['user_display_name']) ? (string) $_SESSION['user_display_name'] : null;
}

function auth_set_user(int $id, string $displayName, ?string $avatarPath = null, bool $isAdmin = false): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    $_SESSION['user_display_name'] = $displayName;
    if ($avatarPath !== null) {
        $_SESSION['user_avatar_path'] = $avatarPath;
    }
    auth_set_admin_flag($isAdmin);
}

function auth_is_admin(): bool
{
    return !empty($_SESSION['is_admin']);
}

function auth_set_admin_flag(bool $isAdmin): void
{
    if ($isAdmin) {
        $_SESSION['is_admin'] = 1;
    } else {
        unset($_SESSION['is_admin']);
    }
}

function auth_user_avatar_path(): ?string
{
    $p = $_SESSION['user_avatar_path'] ?? null;

    return is_string($p) && $p !== '' ? $p : null;
}

function auth_set_avatar_path(?string $path): void
{
    if ($path === null || $path === '') {
        unset($_SESSION['user_avatar_path']);
    } else {
        $_SESSION['user_avatar_path'] = $path;
    }
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_verify(?string $token): bool
{
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function flash_set(string $key, string $message): void
{
    $_SESSION['flash_' . $key] = $message;
}

function flash_take(string $key): ?string
{
    $k = 'flash_' . $key;
    if (!isset($_SESSION[$k])) {
        return null;
    }
    $m = (string) $_SESSION[$k];
    unset($_SESSION[$k]);
    return $m;
}

function auth_set_pending_verification(int $userId, string $email, string $displayName): void
{
    $_SESSION['pending_verification_user_id'] = $userId;
    $_SESSION['pending_verification_email'] = $email;
    $_SESSION['pending_verification_display_name'] = $displayName;
}

function auth_pending_verification_user_id(): ?int
{
    $id = $_SESSION['pending_verification_user_id'] ?? null;
    return is_numeric($id) ? (int) $id : null;
}

function auth_pending_verification_email(): ?string
{
    return isset($_SESSION['pending_verification_email'])
        ? (string) $_SESSION['pending_verification_email']
        : null;
}

function auth_pending_verification_display_name(): ?string
{
    return isset($_SESSION['pending_verification_display_name'])
        ? (string) $_SESSION['pending_verification_display_name']
        : null;
}

function auth_clear_pending_verification(): void
{
    unset(
        $_SESSION['pending_verification_user_id'],
        $_SESSION['pending_verification_email'],
        $_SESSION['pending_verification_display_name']
    );
}
