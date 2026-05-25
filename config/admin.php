<?php
declare(strict_types=1);

require_once __DIR__ . '/strings.php';

/**
 * Email-адреса, которым при bootstrap выдаётся is_admin = 1 (измените на свой).
 *
 * @return list<string>
 */
function admin_bootstrap_emails(): array
{
    $local = __DIR__ . '/admin.local.php';
    if (is_file($local)) {
        $cfg = require $local;

        return is_array($cfg['bootstrap_emails'] ?? null) ? $cfg['bootstrap_emails'] : [];
    }

    return [];
}

function ensure_users_admin_column(PDO $pdo): void
{
    $row = $pdo->query(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_admin'"
    )->fetch();
    if ((int) ($row['c'] ?? 0) === 0) {
        $pdo->exec('ALTER TABLE users ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER display_name');
    }

    foreach (admin_bootstrap_emails() as $email) {
        $email = trim($email);
        if ($email === '') {
            continue;
        }
        $st = $pdo->prepare('UPDATE users SET is_admin = 1 WHERE email = :e');
        $st->execute(['e' => $email]);
    }
}

/**
 * @return array<string, array<string, mixed>>
 */
function admin_table_definitions(): array
{
    return [
        'users' => [
            'label'        => 'Пользователи',
            'primary'      => 'id',
            'list_columns' => ['id', 'email', 'display_name', 'is_admin', 'email_verified_at', 'created_at'],
            'columns'      => [
                'id'                         => ['label' => 'ID', 'type' => 'int', 'readonly' => true],
                'email'                      => ['label' => 'Email', 'type' => 'email', 'required' => true],
                'display_name'               => ['label' => 'Ник', 'type' => 'text', 'required' => true, 'max' => 64],
                'is_admin'                   => ['label' => 'Администратор', 'type' => 'bool'],
                'new_password'               => ['label' => 'Новый пароль (пусто = не менять)', 'type' => 'password', 'virtual' => true],
                'email_verified_at'          => ['label' => 'Email подтверждён', 'type' => 'datetime'],
                'avatar_path'                => ['label' => 'Путь к аватару', 'type' => 'text', 'max' => 255],
                'verification_code_hash'     => ['label' => 'Код (hash)', 'type' => 'text', 'max' => 255],
                'verification_code_expires_at' => ['label' => 'Код истекает', 'type' => 'datetime'],
                'created_at'                 => ['label' => 'Создан', 'type' => 'datetime', 'readonly' => true],
            ],
        ],
        'games' => [
            'label'        => 'Игры',
            'primary'      => 'id',
            'list_columns' => ['id', 'slug', 'title', 'sort_order'],
            'columns'      => [
                'id'          => ['label' => 'ID', 'type' => 'int', 'readonly' => true],
                'slug'        => ['label' => 'Slug', 'type' => 'text', 'required' => true, 'max' => 64],
                'title'       => ['label' => 'Название', 'type' => 'text', 'required' => true, 'max' => 128],
                'blurb'       => ['label' => 'Кратко', 'type' => 'text', 'max' => 255],
                'description' => ['label' => 'Описание', 'type' => 'textarea'],
                'sort_order'  => ['label' => 'Сортировка', 'type' => 'int'],
            ],
        ],
        'player_game' => [
            'label'        => 'Игры пользователей',
            'primary'      => 'id',
            'list_columns' => ['id', 'user_id', 'game_id', 'in_game_name', 'skill_level', 'region', 'position'],
            'columns'      => [
                'id'           => ['label' => 'ID', 'type' => 'int', 'readonly' => true],
                'user_id'      => ['label' => 'User ID', 'type' => 'int', 'required' => true],
                'game_id'      => ['label' => 'Game ID', 'type' => 'int', 'required' => true],
                'in_game_name' => ['label' => 'Ник в игре', 'type' => 'text', 'max' => 64],
                'rank_note'    => ['label' => 'Примечание', 'type' => 'text', 'max' => 160],
                'skill_level'  => ['label' => 'Уровень 1–10', 'type' => 'int'],
                'region'       => ['label' => 'Регион', 'type' => 'text', 'max' => 64],
                'position'     => ['label' => 'Роль', 'type' => 'text', 'max' => 64],
                'profile_url'  => ['label' => 'Ссылка профиля', 'type' => 'text', 'max' => 512],
                'updated_at'   => ['label' => 'Обновлено', 'type' => 'datetime', 'readonly' => true],
            ],
        ],
        'match_queue' => [
            'label'        => 'Очередь подбора',
            'primary'      => 'id',
            'list_columns' => ['id', 'user_id', 'game_id', 'skill_level', 'region', 'position', 'status', 'created_at'],
            'columns'      => [
                'id'              => ['label' => 'ID', 'type' => 'int', 'readonly' => true],
                'user_id'         => ['label' => 'User ID', 'type' => 'int', 'required' => true],
                'game_id'         => ['label' => 'Game ID', 'type' => 'int', 'required' => true],
                'skill_level'     => ['label' => 'Уровень', 'type' => 'int', 'required' => true],
                'region'          => ['label' => 'Регион', 'type' => 'text', 'required' => true, 'max' => 64],
                'position'        => ['label' => 'Роль', 'type' => 'text', 'required' => true, 'max' => 64],
                'status'          => ['label' => 'Статус', 'type' => 'select', 'options' => ['waiting', 'matched', 'cancelled']],
                'matched_user_id' => ['label' => 'Matched user ID', 'type' => 'int'],
                'created_at'      => ['label' => 'Создано', 'type' => 'datetime', 'readonly' => true],
                'matched_at'      => ['label' => 'Сматчено', 'type' => 'datetime'],
            ],
        ],
    ];
}

function admin_table_exists(string $table): bool
{
    return isset(admin_table_definitions()[$table]);
}

function admin_table_def(string $table): array
{
    if (!admin_table_exists($table)) {
        throw new InvalidArgumentException('Unknown table');
    }

    return admin_table_definitions()[$table];
}

function admin_list_rows(PDO $pdo, string $table, int $page = 1, int $perPage = 25): array
{
    $def = admin_table_def($table);
    $page = max(1, $page);
    $perPage = max(5, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $count = (int) $pdo->query('SELECT COUNT(*) FROM `' . admin_sql_ident($table) . '`')->fetchColumn();
    $cols = array_map(static fn (string $c): string => '`' . admin_sql_ident($c) . '`', $def['list_columns']);
    $sql = 'SELECT ' . implode(', ', $cols) . ' FROM `' . admin_sql_ident($table) . '` ORDER BY `' . admin_sql_ident($def['primary']) . '` DESC LIMIT '
        . (int) $perPage . ' OFFSET ' . (int) $offset;
    $rows = $pdo->query($sql)->fetchAll();

    return ['rows' => $rows, 'total' => $count, 'page' => $page, 'per_page' => $perPage];
}

/**
 * @return array<string, mixed>|null
 */
function admin_get_row(PDO $pdo, string $table, int $id): ?array
{
    $def = admin_table_def($table);
    $st = $pdo->prepare(
        'SELECT * FROM `' . admin_sql_ident($table) . '` WHERE `' . admin_sql_ident($def['primary']) . '` = :id LIMIT 1'
    );
    $st->execute(['id' => $id]);
    $row = $st->fetch();

    return $row !== false ? $row : null;
}

/**
 * @param array<string, mixed> $input
 */
function admin_save_row(PDO $pdo, string $table, ?int $id, array $input): bool
{
    $def = admin_table_def($table);
    $primary = $def['primary'];
    $columns = $def['columns'];
    $data = [];

    foreach ($columns as $name => $meta) {
        if (!empty($meta['virtual'])) {
            continue;
        }
        if (!empty($meta['readonly']) && $id !== null) {
            continue;
        }
        if (!array_key_exists($name, $input) && $id !== null) {
            continue;
        }
        if (!array_key_exists($name, $input) && $id === null && empty($meta['required'])) {
            $data[$name] = null;
            continue;
        }
        if (!array_key_exists($name, $input)) {
            if (!empty($meta['required'])) {
                return false;
            }
            continue;
        }
        $parsed = admin_parse_field($name, $meta, $input[$name], $table);
        if ($parsed === false) {
            return false;
        }
        $data[$name] = $parsed;
    }

    if ($table === 'users') {
        $newPass = trim((string) ($input['new_password'] ?? ''));
        if ($newPass !== '') {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            if ($hash === false) {
                return false;
            }
            $data['password_hash'] = $hash;
        } elseif ($id === null) {
            return false;
        }
    }

    if ($data === []) {
        return false;
    }

    if ($id === null) {
        $fields = array_keys($data);
        $placeholders = array_map(static fn (string $f): string => ':' . $f, $fields);
        $sql = 'INSERT INTO `' . admin_sql_ident($table) . '` (`'
            . implode('`,`', array_map('admin_sql_ident', $fields)) . '`) VALUES (' . implode(',', $placeholders) . ')';
        $st = $pdo->prepare($sql);

        return $st->execute($data);
    }

    $sets = [];
    foreach ($data as $field => $_v) {
        $sets[] = '`' . admin_sql_ident($field) . '` = :' . $field;
    }
    $data['__id'] = $id;
    $sql = 'UPDATE `' . admin_sql_ident($table) . '` SET ' . implode(', ', $sets)
        . ' WHERE `' . admin_sql_ident($primary) . '` = :__id';
    $st = $pdo->prepare($sql);

    return $st->execute($data);
}

function admin_delete_row(PDO $pdo, string $table, int $id): bool
{
    $def = admin_table_def($table);
    $st = $pdo->prepare(
        'DELETE FROM `' . admin_sql_ident($table) . '` WHERE `' . admin_sql_ident($def['primary']) . '` = :id'
    );
    $st->execute(['id' => $id]);

    return $st->rowCount() > 0;
}

function admin_sql_ident(string $name): string
{
    return str_replace('`', '``', $name);
}

/**
 * @param array<string, mixed> $meta
 * @param mixed $raw
 * @return mixed|false
 */
function admin_parse_field(string $name, array $meta, $raw, string $table)
{
    $type = (string) ($meta['type'] ?? 'text');

    if ($type === 'bool') {
        return isset($raw) && ($raw === '1' || $raw === 1 || $raw === true || $raw === 'on') ? 1 : 0;
    }

    if ($type === 'int') {
        if ($raw === '' || $raw === null) {
            return null;
        }
        if (!is_numeric($raw)) {
            return false;
        }

        return (int) $raw;
    }

    if ($type === 'password') {
        return null;
    }

    if ($type === 'datetime') {
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }

        return $s;
    }

    if ($type === 'select') {
        $s = trim((string) $raw);
        $opts = $meta['options'] ?? [];

        return in_array($s, $opts, true) ? $s : false;
    }

    $s = trim((string) $raw);
    if ($s === '' && !empty($meta['required'])) {
        return false;
    }
    if ($s === '') {
        return null;
    }

    $max = (int) ($meta['max'] ?? 0);
    if ($max > 0) {
        $s = app_substr($s, 0, $max);
    }

    if ($name === 'email' && filter_var($s, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }

    if ($table === 'player_game' && $name === 'profile_url' && $s !== '') {
        $normalized = normalize_game_profile_url($s);

        return $normalized ?? false;
    }

    if ($table === 'player_game' && $name === 'skill_level' && $s !== null && $s !== '') {
        return parse_skill_level_value($raw) ?? false;
    }

    return $s;
}

function admin_require_access(): void
{
    if (!function_exists('auth_user_id') || auth_user_id() === null) {
        header('Location: ../login.php', true, 302);
        exit;
    }
    if (!function_exists('auth_is_admin') || !auth_is_admin()) {
        if (function_exists('flash_set')) {
            flash_set('err', 'Доступ только для администратора.');
        }
        header('Location: ../account.php', true, 302);
        exit;
    }
}
