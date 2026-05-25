<?php
declare(strict_types=1);



function db_connection_settings(): array
{
    $host = 'localhost:8889';
    $dbname = 'partner_match';
    $username = 'root';
    $password = 'root';

    $local = __DIR__ . '/database.local.php';
    if (is_file($local)) {
        $cfg = require $local;
        if (is_array($cfg)) {
            $host = (string) ($cfg['host'] ?? $host);
            $dbname = (string) ($cfg['dbname'] ?? $dbname);
            $username = (string) ($cfg['username'] ?? $username);
            $password = (string) ($cfg['password'] ?? $password);
        }
    }

    $hostOnly = $host;
    $port = 3306;
    if (str_contains($host, ':')) {
        $parts = explode(':', $host, 2);
        $hostOnly = $parts[0];
        $port = (int) ($parts[1] ?? 3306);
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $hostOnly,
        $port,
        $dbname
    );

    return [
        'dsn'    => $dsn,
        'user'   => $username,
        'pass'   => $password,
        'dbname' => $dbname,
    ];
}

function db_connect(): ?PDO
{
    static $cached = null;
    if ($cached instanceof PDO) {
        return $cached;
    }
    if ($cached === false) {
        return null;
    }

    $cfg = db_connection_settings();

    try {
        $pdo = new PDO($cfg['dsn'], $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $cached = $pdo;
        return $pdo;
    } catch (PDOException) {
        $cached = false;
        return null;
    }
}

function database_use_app(PDO $pdo): bool
{
    $db = db_connection_settings()['dbname'];
    $dbIdent = '`' . str_replace('`', '``', $db) . '`';

    try {
        $current = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($current === $db) {
            return true;
        }
        $pdo->exec('USE ' . $dbIdent);
        return true;
    } catch (PDOException) {
        try {
            $pdo->exec(
                'CREATE DATABASE IF NOT EXISTS ' . $dbIdent . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
            );
            $pdo->exec('USE ' . $dbIdent);
            return true;
        } catch (PDOException) {
            return false;
        }
    }
}

function bootstrap_database(?PDO $pdo): void
{
    if ($pdo === null) {
        return;
    }
    if (!database_use_app($pdo)) {
        return;
    }

    try {
        ensure_games_table_and_seed($pdo);
        ensure_users_table($pdo);
        ensure_users_email_verification_columns($pdo);
        ensure_users_profile_columns($pdo);
        require_once __DIR__ . '/admin.php';
        ensure_users_admin_column($pdo);
        ensure_player_game_table($pdo);
        ensure_player_game_profile_url_column($pdo);
        ensure_player_game_match_columns($pdo);
        require_once __DIR__ . '/matchmaking.php';
        ensure_match_queue_table($pdo);
        ensure_game_description_column($pdo);
    } catch (PDOException) {
        // страницы откроются с запасными данными там, где возможно
    }
}

function ensure_games_table_and_seed(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS games (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(64) NOT NULL,
            title VARCHAR(128) NOT NULL,
            blurb VARCHAR(255) DEFAULT NULL,
            description TEXT NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_games_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    ensure_game_description_column($pdo);

    $countRow = $pdo->query('SELECT COUNT(*) AS c FROM games')->fetch();
    $count = (int) ($countRow['c'] ?? 0);
    if ($count > 0) {
        return;
    }

    $demo = [
        ['cs2', 'Counter-Strike 2', 'Тактический шутер, командные матчи.', 'CS2 — соревновательный и обычный режимы, премьер и классика. Подберите напарника по роли, рангу и карте.', 10],
        ['dota2', 'Dota 2', 'MOBA, роли и синергия с напарником.', 'Пати из двух-трёх человек: кор, саппорт, оффлейн. Укажите MMR и предпочитаемые герои.', 20],
        ['lol', 'League of Legends', 'Соревновательная MOBA.', 'Соло/дуо или флекс: роль в лесу, мид, ADC. Ищите людей с похожим онлайном.', 30],
        ['valorant', 'Valorant', 'Тактический шутер с агентами.', 'Рейтинговые и unrated матчи. Важны агент и стиль игры (entry, IGL, support).', 40],
        ['apex', 'Apex Legends', 'Королевская битва, отряды из трёх.', 'Три стака, ранги Apex. Подбор по легенде и микрофону.', 50],
        ['fortnite', 'Fortnite', 'Стройка, баттл-ройал, кроссплатформа.', 'Zero build или обычный режим, ранги арены. Кроссплатформа.', 60],
        ['minecraft', 'Minecraft', 'Песочница, выживание и творчество.', 'Java/Bedrock, моды или ваниль, возраст и часовой пояс.', 70],
        ['wow', 'World of Warcraft', 'MMORPG, рейды и данжи.', 'Ключи M+, рейды, PvP. Класс, спек, ilvl и расписание рейдов.', 80],
        ['destiny2', 'Destiny 2', 'Шутер с MMO-элементами, активности.', 'Ночные падения, рейды, PvP. Укажите платформу и CL.', 90],
        ['overwatch2', 'Overwatch 2', 'Командный геройский шутер.', 'Роли танк/дд/саппорт, рейтинговые матчи и быстрые игры.', 100],
        ['rocket', 'Rocket League', 'Футбол на машинах, ранги 2v2.', 'Дуо-режим, ранг MMR, голосовой чат.', 110],
        ['rust', 'Rust', 'Выживание, кланы и PvP.', 'Вайпы, размер клана, стиль фарма или рейды.', 120],
    ];

    $st = $pdo->prepare(
        'INSERT INTO games (slug, title, blurb, description, sort_order) VALUES (:slug, :title, :blurb, :description, :sort_order)'
    );
    foreach ($demo as $row) {
        $st->execute([
            'slug'        => $row[0],
            'title'       => $row[1],
            'blurb'       => $row[2],
            'description' => $row[3],
            'sort_order'  => $row[4],
        ]);
    }
}

function ensure_users_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            display_name VARCHAR(64) NOT NULL,
            email_verified_at TIMESTAMP NULL DEFAULT NULL,
            verification_code_hash VARCHAR(255) DEFAULT NULL,
            verification_code_expires_at TIMESTAMP NULL DEFAULT NULL,
            avatar_path VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_users_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensure_users_profile_columns(PDO $pdo): void
{
    $row = $pdo->query(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar_path'"
    )->fetch();
    if ((int) ($row['c'] ?? 0) === 0) {
        $pdo->exec('ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) DEFAULT NULL AFTER verification_code_expires_at');
    }
}

function ensure_users_email_verification_columns(PDO $pdo): void
{
    $columns = [
        'email_verified_at' => 'TIMESTAMP NULL DEFAULT NULL AFTER display_name',
        'verification_code_hash' => 'VARCHAR(255) DEFAULT NULL AFTER email_verified_at',
        'verification_code_expires_at' => 'TIMESTAMP NULL DEFAULT NULL AFTER verification_code_hash',
    ];

    $addedAny = false;
    foreach ($columns as $name => $definition) {
        $row = $pdo->query(
            "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = " . $pdo->quote($name)
        )->fetch();
        if ((int) ($row['c'] ?? 0) === 0) {
            $pdo->exec('ALTER TABLE users ADD COLUMN ' . $name . ' ' . $definition);
            $addedAny = true;
        }
    }

    if ($addedAny) {
        $pdo->exec('UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL');
    }
}

function ensure_player_game_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS player_game (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            game_id INT UNSIGNED NOT NULL,
            in_game_name VARCHAR(64) DEFAULT NULL,
            rank_note VARCHAR(160) DEFAULT NULL,
            profile_url VARCHAR(512) DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_player_game_user_game (user_id, game_id),
            CONSTRAINT fk_player_game_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_player_game_game FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    ensure_player_game_profile_url_column($pdo);
    ensure_player_game_match_columns($pdo);
}

function ensure_player_game_match_columns(PDO $pdo): void
{
    $columns = [
        'skill_level' => 'TINYINT UNSIGNED DEFAULT NULL AFTER rank_note',
        'region'      => 'VARCHAR(64) DEFAULT NULL AFTER skill_level',
        'position'    => 'VARCHAR(64) DEFAULT NULL AFTER region',
    ];

    foreach ($columns as $name => $definition) {
        $row = $pdo->query(
            "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'player_game' AND COLUMN_NAME = " . $pdo->quote($name)
        )->fetch();
        if ((int) ($row['c'] ?? 0) === 0) {
            $pdo->exec('ALTER TABLE player_game ADD COLUMN ' . $name . ' ' . $definition);
        }
    }
}

function ensure_player_game_profile_url_column(PDO $pdo): void
{
    $row = $pdo->query(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'player_game' AND COLUMN_NAME = 'profile_url'"
    )->fetch();
    if ((int) ($row['c'] ?? 0) === 0) {
        $pdo->exec('ALTER TABLE player_game ADD COLUMN profile_url VARCHAR(512) DEFAULT NULL AFTER rank_note');
    }
}

function normalize_game_profile_url(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . $url;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    return strlen($url) > 512 ? substr($url, 0, 512) : $url;
}

function ensure_game_description_column(PDO $pdo): void
{
    $row = $pdo->query(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'games' AND COLUMN_NAME = 'description'"
    )->fetch();
    if ((int) ($row['c'] ?? 0) === 0) {
        $pdo->exec('ALTER TABLE games ADD COLUMN description TEXT NULL AFTER blurb');
        $pdo->exec('UPDATE games SET description = blurb WHERE description IS NULL OR description = \'\'');
    }
}

/** Список игр для главной и форм. */
function fetch_games_for_home(?PDO $pdo): array
{
    $fallback = [
        ['slug' => 'cs2', 'title' => 'Counter-Strike 2', 'blurb' => 'Тактический шутер.', 'id' => null],
        ['slug' => 'dota2', 'title' => 'Dota 2', 'blurb' => 'MOBA.', 'id' => null],
        ['slug' => 'lol', 'title' => 'League of Legends', 'blurb' => 'MOBA.', 'id' => null],
        ['slug' => 'valorant', 'title' => 'Valorant', 'blurb' => 'Тактический шутер.', 'id' => null],
        ['slug' => 'apex', 'title' => 'Apex Legends', 'blurb' => 'Королевская битва.', 'id' => null],
        ['slug' => 'fortnite', 'title' => 'Fortnite', 'blurb' => 'Баттл-ройал.', 'id' => null],
        ['slug' => 'minecraft', 'title' => 'Minecraft', 'blurb' => 'Песочница.', 'id' => null],
        ['slug' => 'wow', 'title' => 'World of Warcraft', 'blurb' => 'MMORPG.', 'id' => null],
    ];

    if ($pdo === null) {
        return $fallback;
    }

    try {
        $rows = $pdo->query(
            'SELECT id, slug, title, blurb FROM games ORDER BY sort_order ASC, title ASC'
        )->fetchAll();
        return $rows !== [] ? $rows : $fallback;
    } catch (PDOException) {
        return $fallback;
    }
}

function fetch_game_by_slug(?PDO $pdo, string $slug): ?array
{
    $slug = preg_replace('/[^a-z0-9_-]/i', '', $slug) ?? '';
    if ($slug === '' || $pdo === null) {
        return null;
    }

    try {
        $st = $pdo->prepare(
            'SELECT id, slug, title, blurb, description FROM games WHERE slug = :slug LIMIT 1'
        );
        $st->execute(['slug' => $slug]);
        $row = $st->fetch();
        return $row !== false ? $row : null;
    } catch (PDOException) {
        return null;
    }
}

/** Игроки, отметившие игру в личном кабинете. */
function fetch_players_for_game(?PDO $pdo, int $gameId): array
{
    if ($pdo === null || $gameId <= 0) {
        return [];
    }

    try {
        $st = $pdo->prepare(
            'SELECT u.display_name, pg.in_game_name, pg.rank_note, pg.profile_url,
                    pg.skill_level, pg.region, pg.position, pg.updated_at
             FROM player_game pg
             INNER JOIN users u ON u.id = pg.user_id
             WHERE pg.game_id = :gid AND u.email_verified_at IS NOT NULL
             ORDER BY pg.updated_at DESC'
        );
        $st->execute(['gid' => $gameId]);
        return $st->fetchAll();
    } catch (PDOException) {
        return [];
    }
}

function fetch_user_listing_game_ids(?PDO $pdo, int $userId): array
{
    if ($pdo === null || $userId <= 0) {
        return [];
    }

    try {
        $st = $pdo->prepare('SELECT game_id FROM player_game WHERE user_id = :uid');
        $st->execute(['uid' => $userId]);
        return array_map('intval', array_column($st->fetchAll(), 'game_id'));
    } catch (PDOException) {
        return [];
    }
}

/**
 * Данные по каждой игре для личного кабинета: game_id => [in_game_name, rank_note].
 *
 * @return array<int, array{in_game_name: string, rank_note: string, profile_url: string, skill_level: ?int, region: string, position: string}>
 */
function fetch_user_player_game_details(?PDO $pdo, int $userId): array
{
    if ($pdo === null || $userId <= 0) {
        return [];
    }

    try {
        $st = $pdo->prepare(
            'SELECT game_id, in_game_name, rank_note, profile_url, skill_level, region, position
             FROM player_game WHERE user_id = :uid'
        );
        $st->execute(['uid' => $userId]);
        $out = [];
        foreach ($st->fetchAll() as $row) {
            $gid = (int) ($row['game_id'] ?? 0);
            if ($gid <= 0) {
                continue;
            }
            $skill = $row['skill_level'] ?? null;
            $out[$gid] = [
                'in_game_name' => (string) ($row['in_game_name'] ?? ''),
                'rank_note'    => (string) ($row['rank_note'] ?? ''),
                'profile_url'  => (string) ($row['profile_url'] ?? ''),
                'skill_level'  => is_numeric($skill) ? (int) $skill : null,
                'region'       => (string) ($row['region'] ?? ''),
                'position'     => (string) ($row['position'] ?? ''),
            ];
        }
        return $out;
    } catch (PDOException) {
        return [];
    }
}

function parse_skill_level_value(mixed $raw): ?int
{
    if ($raw === null || $raw === '') {
        return null;
    }
    if (!is_numeric($raw)) {
        return null;
    }
    $skill = (int) $raw;

    return ($skill >= 1 && $skill <= 10) ? $skill : null;
}

/**
 * @return array<string, mixed>|null
 */
function fetch_player_game_by_slug(?PDO $pdo, int $userId, string $gameSlug): ?array
{
    if ($pdo === null || $userId <= 0) {
        return null;
    }
    $game = fetch_game_by_slug($pdo, $gameSlug);
    if ($game === null || empty($game['id'])) {
        return null;
    }

    try {
        $st = $pdo->prepare(
            'SELECT pg.*, g.slug AS game_slug, g.title AS game_title
             FROM player_game pg
             INNER JOIN games g ON g.id = pg.game_id
             WHERE pg.user_id = :uid AND pg.game_id = :gid
             LIMIT 1'
        );
        $st->execute(['uid' => $userId, 'gid' => (int) $game['id']]);
        $row = $st->fetch();

        return $row !== false ? $row : null;
    } catch (PDOException) {
        return null;
    }
}

function user_find_by_email(?PDO $pdo, string $email): ?array
{
    if ($pdo === null) {
        return null;
    }
    $email = trim($email);
    if ($email === '') {
        return null;
    }
    try {
        $st = $pdo->prepare(
            'SELECT id, email, password_hash, display_name, is_admin, email_verified_at FROM users WHERE email = :e LIMIT 1'
        );
        $st->execute(['e' => $email]);
        $row = $st->fetch();
        return $row !== false ? $row : null;
    } catch (PDOException) {
        return null;
    }
}

function user_find_by_id(?PDO $pdo, int $id): ?array
{
    if ($pdo === null || $id <= 0) {
        return null;
    }
    try {
        $st = $pdo->prepare(
            'SELECT id, email, display_name, is_admin, email_verified_at, avatar_path FROM users WHERE id = :id LIMIT 1'
        );
        $st->execute(['id' => $id]);
        $row = $st->fetch();
        return $row !== false ? $row : null;
    } catch (PDOException) {
        return null;
    }
}

function user_create(?PDO $pdo, string $email, string $passwordHash, string $displayName): ?int
{
    if ($pdo === null) {
        return null;
    }
    try {
        $st = $pdo->prepare(
            'INSERT INTO users (email, password_hash, display_name, email_verified_at)
             VALUES (:email, :ph, :dn, NULL)'
        );
        $st->execute([
            'email' => $email,
            'ph'    => $passwordHash,
            'dn'    => $displayName,
        ]);
        return (int) $pdo->lastInsertId();
    } catch (PDOException) {
        return null;
    }
}

function user_is_email_verified(?array $user): bool
{
    return $user !== null && !empty($user['email_verified_at']);
}

function user_issue_verification_code(?PDO $pdo, int $userId): ?string
{
    if ($pdo === null || $userId <= 0) {
        return null;
    }

    $code = (string) random_int(100000, 999999);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    if ($hash === false) {
        return null;
    }

    try {
        $st = $pdo->prepare(
            'UPDATE users
             SET verification_code_hash = :hash,
                 verification_code_expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE)
             WHERE id = :id AND email_verified_at IS NULL'
        );
        $st->execute(['hash' => $hash, 'id' => $userId]);
        return $st->rowCount() > 0 ? $code : null;
    } catch (PDOException) {
        return null;
    }
}

function user_verify_email_code(?PDO $pdo, int $userId, string $code): bool
{
    if ($pdo === null || $userId <= 0) {
        return false;
    }

    $code = trim($code);
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }

    try {
        $st = $pdo->prepare(
            'SELECT verification_code_hash, verification_code_expires_at
             FROM users
             WHERE id = :id AND email_verified_at IS NULL
             LIMIT 1'
        );
        $st->execute(['id' => $userId]);
        $row = $st->fetch();
        if ($row === false) {
            return false;
        }

        $hash = (string) ($row['verification_code_hash'] ?? '');
        $expires = $row['verification_code_expires_at'] ?? null;
        if ($hash === '' || $expires === null) {
            return false;
        }

        if (strtotime((string) $expires) < time()) {
            return false;
        }

        if (!password_verify($code, $hash)) {
            return false;
        }

        $upd = $pdo->prepare(
            'UPDATE users
             SET email_verified_at = NOW(),
                 verification_code_hash = NULL,
                 verification_code_expires_at = NULL
             WHERE id = :id AND email_verified_at IS NULL'
        );
        $upd->execute(['id' => $userId]);

        return $upd->rowCount() > 0;
    } catch (PDOException) {
        return false;
    }
}

function user_email_taken_by_other(?PDO $pdo, string $email, int $excludeUserId): bool
{
    if ($pdo === null) {
        return false;
    }
    $other = user_find_by_email($pdo, $email);

    return $other !== null && (int) ($other['id'] ?? 0) !== $excludeUserId;
}

function user_update_profile(?PDO $pdo, int $userId, string $email, string $displayName): bool
{
    if ($pdo === null || $userId <= 0) {
        return false;
    }

    try {
        $st = $pdo->prepare(
            'UPDATE users SET email = :email, display_name = :dn WHERE id = :id'
        );
        $st->execute([
            'email' => $email,
            'dn'    => $displayName,
            'id'    => $userId,
        ]);

        return true;
    } catch (PDOException) {
        return false;
    }
}

function user_update_avatar(?PDO $pdo, int $userId, ?string $avatarPath): bool
{
    if ($pdo === null || $userId <= 0) {
        return false;
    }

    try {
        $st = $pdo->prepare('UPDATE users SET avatar_path = :av WHERE id = :id');
        $st->execute(['av' => $avatarPath, 'id' => $userId]);

        return true;
    } catch (PDOException) {
        return false;
    }
}

/**
 * Сохраняет выбранные игры и отдельные ник/примечание для каждой игры.
 *
 * @param array<int, mixed> $gameIds
 * @param array<int, array{in_game_name?: ?string, rank_note?: ?string, profile_url?: ?string, skill_level?: ?int, region?: ?string, position?: ?string}> $perGame ключ — game_id
 */
function user_save_game_listings(?PDO $pdo, int $userId, array $gameIds, array $perGame): bool
{
    if ($pdo === null || $userId <= 0) {
        return false;
    }

    $gameIds = array_values(array_unique(array_filter(array_map('intval', $gameIds), static fn (int $id): bool => $id > 0)));

    try {
        $pdo->beginTransaction();
        $del = $pdo->prepare('DELETE FROM player_game WHERE user_id = :uid');
        $del->execute(['uid' => $userId]);

        if ($gameIds !== []) {
            $placeholders = implode(',', array_fill(0, count($gameIds), '?'));
            $chk = $pdo->prepare("SELECT id FROM games WHERE id IN ($placeholders)");
            $chk->execute($gameIds);
            $valid = array_map('intval', array_column($chk->fetchAll(), 'id'));

            $ins = $pdo->prepare(
                'INSERT INTO player_game (user_id, game_id, in_game_name, rank_note, profile_url, skill_level, region, position)
                 VALUES (:uid, :gid, :ign, :rn, :purl, :skill, :region, :pos)'
            );
            foreach ($valid as $gid) {
                $row = $perGame[$gid] ?? [];
                $ignRaw = isset($row['in_game_name']) ? trim((string) $row['in_game_name']) : '';
                $rnRaw = isset($row['rank_note']) ? trim((string) $row['rank_note']) : '';
                $urlRaw = isset($row['profile_url']) ? trim((string) $row['profile_url']) : '';
                $regionRaw = isset($row['region']) ? trim((string) $row['region']) : '';
                $posRaw = isset($row['position']) ? trim((string) $row['position']) : '';
                $profileUrl = $urlRaw !== '' ? normalize_game_profile_url($urlRaw) : null;
                $ignVal = $ignRaw !== '' ? (function_exists('mb_substr') ? mb_substr($ignRaw, 0, 64) : substr($ignRaw, 0, 64)) : null;
                $rnVal = $rnRaw !== '' ? (function_exists('mb_substr') ? mb_substr($rnRaw, 0, 160) : substr($rnRaw, 0, 160)) : null;
                $regionVal = $regionRaw !== '' ? (function_exists('mb_substr') ? mb_substr($regionRaw, 0, 64) : substr($regionRaw, 0, 64)) : null;
                $posVal = $posRaw !== '' ? (function_exists('mb_substr') ? mb_substr($posRaw, 0, 64) : substr($posRaw, 0, 64)) : null;
                $skillVal = isset($row['skill_level']) ? $row['skill_level'] : null;
                $ins->execute([
                    'uid'    => $userId,
                    'gid'    => $gid,
                    'ign'    => $ignVal,
                    'rn'     => $rnVal,
                    'purl'   => $profileUrl,
                    'skill'  => $skillVal,
                    'region' => $regionVal,
                    'pos'    => $posVal,
                ]);
            }
        }

        $pdo->commit();
        return true;
    } catch (PDOException) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return false;
    }
}
