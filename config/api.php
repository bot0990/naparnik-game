<?php
declare(strict_types=1);

function api_json_response(array $data, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
    }

    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function api_json_error(string $message, int $status = 400, array $extra = []): void
{
    api_json_response(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

/**
 * @return array<string, mixed>
 */
function api_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);

    return is_array($data) ? $data : [];
}

function api_require_auth(): int
{
    $uid = auth_user_id();
    if ($uid === null) {
        api_json_error('Требуется вход в аккаунт.', 401);
    }

    return $uid;
}

function api_require_method(string $method): void
{
    $current = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($current !== strtoupper($method)) {
        api_json_error('Метод не поддерживается. Ожидается ' . strtoupper($method) . '.', 405);
    }
}
