<?php
declare(strict_types=1);

const AVATAR_MAX_BYTES = 2_097_152;

function avatar_upload_dir(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars';
}

function avatar_url_for_user(int $userId, ?string $storedPath): ?string
{
    if ($userId <= 0 || $storedPath === null || $storedPath === '') {
        return null;
    }
    if (!str_starts_with($storedPath, 'uploads/avatars/')) {
        return null;
    }

    $full = dirname(__DIR__) . '/' . str_replace(['../', '..\\'], '', $storedPath);

    return is_file($full) ? 'avatar.php?id=' . $userId : null;
}

function avatar_delete_file(?string $path): void
{
    if ($path === null || $path === '') {
        return;
    }
    $full = dirname(__DIR__) . '/' . str_replace(['../', '..\\'], '', $path);
    if (is_file($full)) {
        @unlink($full);
    }
}

function avatar_extension_from_name(string $name): ?string
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $map = [
        'jpg'  => 'jpg',
        'jpeg' => 'jpg',
        'png'  => 'png',
        'gif'  => 'gif',
        'webp' => 'webp',
    ];

    return $map[$ext] ?? null;
}

function avatar_detect_mime(string $tmpPath): ?string
{
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        if (is_string($mime) && $mime !== '') {
            return $mime;
        }
    }

    if (!function_exists('getimagesize')) {
        return null;
    }

    $info = @getimagesize($tmpPath);
    if ($info === false) {
        return null;
    }

    if (!empty($info['mime']) && is_string($info['mime'])) {
        return $info['mime'];
    }

    $type = (int) ($info[2] ?? 0);
    if ($type === IMAGETYPE_JPEG) {
        return 'image/jpeg';
    }
    if ($type === IMAGETYPE_PNG) {
        return 'image/png';
    }
    if ($type === IMAGETYPE_GIF) {
        return 'image/gif';
    }
    if (defined('IMAGETYPE_WEBP') && $type === IMAGETYPE_WEBP) {
        return 'image/webp';
    }

    return null;
}

/**
 * @param array<string, mixed> $file элемент $_FILES['avatar']
 * @return array{ok: bool, path: ?string, error: string}
 */
function avatar_process_upload(int $userId, ?string $currentPath, array $file): array
{
    if ($userId <= 0) {
        return ['ok' => false, 'path' => null, 'error' => 'Некорректный пользователь.'];
    }

    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => $currentPath, 'error' => ''];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => avatar_upload_error_message($err)];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    $origName = (string) ($file['name'] ?? '');

    if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0) {
        return ['ok' => false, 'path' => null, 'error' => 'Файл не получен сервером.'];
    }
    if ($size > AVATAR_MAX_BYTES) {
        return ['ok' => false, 'path' => null, 'error' => 'Файл слишком большой. Максимум 2 МБ.'];
    }

    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    $mime = avatar_detect_mime($tmp);
    $ext = $mime !== null && isset($extMap[$mime]) ? $extMap[$mime] : avatar_extension_from_name($origName);
    if ($ext === null) {
        return ['ok' => false, 'path' => null, 'error' => 'Допустимы только JPG, PNG, WebP или GIF.'];
    }

    $dir = avatar_upload_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'path' => null, 'error' => 'Не удалось создать папку для загрузок.'];
    }

    $relative = 'uploads/avatars/' . $userId . '.' . $ext;
    $dest = dirname(__DIR__) . '/' . str_replace('/', DIRECTORY_SEPARATOR, $relative);

    $saved = @move_uploaded_file($tmp, $dest);
    if (!$saved) {
        $saved = @copy($tmp, $dest);
        if ($saved) {
            @unlink($tmp);
        }
    }

    if (!$saved || !is_file($dest)) {
        return ['ok' => false, 'path' => null, 'error' => 'Не удалось сохранить файл на сервере.'];
    }

    if ($currentPath !== null && $currentPath !== $relative) {
        avatar_delete_file($currentPath);
    }

    return ['ok' => true, 'path' => $relative, 'error' => ''];
}

function avatar_upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл слишком большой. Максимум 2 МБ.',
        UPLOAD_ERR_PARTIAL => 'Файл загружен не полностью. Попробуйте снова.',
        UPLOAD_ERR_NO_FILE => '',
        default => 'Ошибка загрузки файла (код ' . $code . ').',
    };
}
