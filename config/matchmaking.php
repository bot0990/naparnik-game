<?php
declare(strict_types=1);

require_once __DIR__ . '/strings.php';

const MATCH_SKILL_MIN = 1;
const MATCH_SKILL_MAX = 10;
const MATCH_QUEUE_TTL_MINUTES = 30;

function match_lower(string $value): string
{
    $value = trim($value);

    return function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
}

function ensure_match_queue_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS match_queue (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            game_id INT UNSIGNED NOT NULL,
            skill_level TINYINT UNSIGNED NOT NULL,
            region VARCHAR(64) NOT NULL,
            position VARCHAR(64) NOT NULL,
            status ENUM(\'waiting\', \'matched\', \'cancelled\') NOT NULL DEFAULT \'waiting\',
            matched_user_id INT UNSIGNED DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            matched_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_mq_status_game (status, game_id, region),
            KEY idx_mq_user_status (user_id, status),
            CONSTRAINT fk_mq_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_mq_game FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE,
            CONSTRAINT fk_mq_matched_user FOREIGN KEY (matched_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function match_queue_cleanup(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE match_queue
         SET status = 'cancelled'
         WHERE status = 'waiting'
           AND created_at < DATE_SUB(NOW(), INTERVAL " . (int) MATCH_QUEUE_TTL_MINUTES . ' MINUTE)'
    );
}

function match_cancel_user_waiting(PDO $pdo, int $userId): void
{
    $st = $pdo->prepare(
        "UPDATE match_queue SET status = 'cancelled'
         WHERE user_id = :uid AND status = 'waiting'"
    );
    $st->execute(['uid' => $userId]);
}

/**
 * @return array{skill_level: int, region: string, position: string, game: string}|null
 */
function match_parse_preferences(array $input): ?array
{
    $game = trim((string) ($input['game'] ?? $input['game_slug'] ?? ''));
    $region = trim((string) ($input['region'] ?? ''));
    $position = trim((string) ($input['position'] ?? $input['role'] ?? ''));
    $skillRaw = $input['skill_level'] ?? $input['skill'] ?? null;

    if ($game === '') {
        return null;
    }

    $skill = null;
    if ($skillRaw !== null && $skillRaw !== '') {
        if (!is_numeric($skillRaw)) {
            return null;
        }
        $skill = (int) $skillRaw;
        if ($skill < MATCH_SKILL_MIN || $skill > MATCH_SKILL_MAX) {
            return null;
        }
    }

    if ($region === '' || $position === '' || $skill === null) {
        return null;
    }

    return [
        'game'        => $game,
        'skill_level' => $skill,
        'region'      => app_substr($region, 0, 64),
        'position'    => app_substr($position, 0, 64),
    ];
}

/**
 * Берёт параметры из запроса API; недостающие — из player_game в личном кабинете.
 *
 * @return array{skill_level: int, region: string, position: string, game: string, from_profile: bool}|null
 */
function match_resolve_preferences(PDO $pdo, int $userId, array $input): ?array
{
    $gameSlug = trim((string) ($input['game'] ?? $input['game_slug'] ?? ''));
    if ($gameSlug === '') {
        return null;
    }

    $saved = fetch_player_game_by_slug($pdo, $userId, $gameSlug);
    $fromProfile = false;

    $region = trim((string) ($input['region'] ?? ''));
    $position = trim((string) ($input['position'] ?? $input['role'] ?? ''));
    $skillRaw = $input['skill_level'] ?? $input['skill'] ?? null;

    if ($region === '' && $saved !== null && !empty($saved['region'])) {
        $region = trim((string) $saved['region']);
        $fromProfile = true;
    }
    if ($position === '' && $saved !== null && !empty($saved['position'])) {
        $position = trim((string) $saved['position']);
        $fromProfile = true;
    }
    if (($skillRaw === null || $skillRaw === '') && $saved !== null && !empty($saved['skill_level'])) {
        $skillRaw = $saved['skill_level'];
        $fromProfile = true;
    }

    $merged = [
        'game'         => $gameSlug,
        'region'       => $region,
        'position'     => $position,
        'skill_level'  => $skillRaw,
        'skill'        => $skillRaw,
    ];

    $parsed = match_parse_preferences($merged);
    if ($parsed === null) {
        return null;
    }

    $parsed['from_profile'] = $fromProfile;

    return $parsed;
}

/**
 * @return array<string, mixed>|null
 */
function match_format_saved_game_prefs(?array $saved): ?array
{
    if ($saved === null) {
        return null;
    }

    $skill = $saved['skill_level'] ?? null;

    return [
        'game_slug'    => (string) ($saved['game_slug'] ?? ''),
        'game_title'   => (string) ($saved['game_title'] ?? ''),
        'in_game_name' => (string) ($saved['in_game_name'] ?? ''),
        'rank_note'    => (string) ($saved['rank_note'] ?? ''),
        'profile_url'  => (string) ($saved['profile_url'] ?? ''),
        'skill_level'  => is_numeric($skill) ? (int) $skill : null,
        'region'       => (string) ($saved['region'] ?? ''),
        'position'     => (string) ($saved['position'] ?? ''),
    ];
}

/**
 * @param array{skill_level: int, region: string, position: string} $prefs
 * @return array<string, mixed>|null
 */
function match_join_queue(PDO $pdo, int $userId, int $gameId, array $prefs): ?array
{
    match_cancel_user_waiting($pdo, $userId);

    $st = $pdo->prepare(
        'INSERT INTO match_queue (user_id, game_id, skill_level, region, position, status)
         VALUES (:uid, :gid, :skill, :region, :pos, \'waiting\')'
    );
    $st->execute([
        'uid'    => $userId,
        'gid'    => $gameId,
        'skill'  => $prefs['skill_level'],
        'region' => $prefs['region'],
        'pos'    => $prefs['position'],
    ]);

    $queueId = (int) $pdo->lastInsertId();
    if ($queueId <= 0) {
        return null;
    }

    return match_queue_row_by_id($pdo, $queueId);
}

/**
 * @return array<string, mixed>|null
 */
function match_queue_row_by_id(PDO $pdo, int $queueId): ?array
{
    $st = $pdo->prepare(
        'SELECT mq.*, g.slug AS game_slug, g.title AS game_title
         FROM match_queue mq
         INNER JOIN games g ON g.id = mq.game_id
         WHERE mq.id = :id
         LIMIT 1'
    );
    $st->execute(['id' => $queueId]);
    $row = $st->fetch();

    return $row !== false ? $row : null;
}

/**
 * @return array<string, mixed>|null
 */
function match_user_active_queue(PDO $pdo, int $userId): ?array
{
    $st = $pdo->prepare(
        "SELECT mq.*, g.slug AS game_slug, g.title AS game_title
         FROM match_queue mq
         INNER JOIN games g ON g.id = mq.game_id
         WHERE mq.user_id = :uid AND mq.status IN ('waiting', 'matched')
         ORDER BY mq.id DESC
         LIMIT 1"
    );
    $st->execute(['uid' => $userId]);
    $row = $st->fetch();

    return $row !== false ? $row : null;
}

/**
 * @return array<string, mixed>|null
 */
function match_pick_best_candidate(array $candidates, string $seekerPosition, bool $requireDifferentRole = true): ?array
{
    $position = match_lower($seekerPosition);

    foreach ($candidates as $candidate) {
        $otherPos = match_lower((string) ($candidate['position'] ?? ''));
        if ($requireDifferentRole && $position !== '' && $otherPos !== '' && $position === $otherPos) {
            continue;
        }

        return $candidate;
    }

    return null;
}

/**
 * Сначала другая роль, если никого нет — ближайший игрок с любой ролью.
 *
 * @return array{0: ?array, 1: bool} [candidate, same_role_fallback]
 */
function match_pick_with_fallback(array $candidates, string $seekerPosition): array
{
    $strict = match_pick_best_candidate($candidates, $seekerPosition, true);
    if ($strict !== null) {
        return [$strict, false];
    }

    $relaxed = match_pick_best_candidate($candidates, $seekerPosition, false);
    if ($relaxed !== null) {
        return [$relaxed, true];
    }

    return [null, false];
}

/**
 * @return array{hint: string, players_in_catalog: int, same_role_only: int}
 */
function match_diagnose_search(PDO $pdo, array $seeker): array
{
    $userId = (int) ($seeker['user_id'] ?? 0);
    $gameId = (int) ($seeker['game_id'] ?? 0);
    $region = (string) ($seeker['region'] ?? '');
    $position = match_lower((string) ($seeker['position'] ?? ''));

    $out = [
        'hint'              => '',
        'players_in_catalog'=> 0,
        'same_role_only'    => 0,
    ];

    if ($userId <= 0 || $gameId <= 0) {
        $out['hint'] = 'Некорректные параметры поиска.';

        return $out;
    }

    try {
        $st = $pdo->prepare(
            'SELECT pg.position
             FROM player_game pg
             INNER JOIN users u ON u.id = pg.user_id
             WHERE pg.game_id = :gid
               AND pg.user_id != :uid
               AND u.email_verified_at IS NOT NULL
               AND pg.skill_level IS NOT NULL
               AND pg.region IS NOT NULL AND TRIM(pg.region) != \'\'
               AND pg.position IS NOT NULL AND TRIM(pg.position) != \'\'
               AND LOWER(TRIM(pg.region)) = LOWER(TRIM(:region))'
        );
        $st->execute(['gid' => $gameId, 'uid' => $userId, 'region' => $region]);
        $rows = $st->fetchAll();
        $out['players_in_catalog'] = count($rows);

        foreach ($rows as $row) {
            $otherPos = match_lower((string) ($row['position'] ?? ''));
            if ($position !== '' && $otherPos !== '' && $position === $otherPos) {
                $out['same_role_only']++;
            }
        }

        if ($out['players_in_catalog'] === 0) {
            $out['hint'] = 'В каталоге нет других игроков с этой игрой и регионом. Попросите друга зарегистрироваться и заполнить вкладку «Игры» в личном кабинете.';
        } elseif ($out['same_role_only'] === $out['players_in_catalog']) {
            $out['hint'] = 'Есть игроки, но у всех та же роль (' . ($seeker['position'] ?? '') . '). Укажите другую роль или дождитесь игрока с иной позицией.';
        }

        return $out;
    } catch (PDOException) {
        $out['hint'] = 'Не удалось проверить каталог игроков.';

        return $out;
    }
}

/**
 * Ищет напарника в активной очереди.
 *
 * @param array<string, mixed> $seeker
 * @return array<string, mixed>|null
 */
function match_find_partner_in_queue(PDO $pdo, array $seeker): ?array
{
    $seekerId = (int) ($seeker['id'] ?? 0);
    $userId = (int) ($seeker['user_id'] ?? 0);
    $gameId = (int) ($seeker['game_id'] ?? 0);
    $skill = (int) ($seeker['skill_level'] ?? 0);
    $region = (string) ($seeker['region'] ?? '');
    $position = (string) ($seeker['position'] ?? '');

    if ($seekerId <= 0 || $userId <= 0 || $gameId <= 0) {
        return null;
    }

    $st = $pdo->prepare(
        "SELECT mq.*, ABS(mq.skill_level - :skill) AS skill_diff
         FROM match_queue mq
         WHERE mq.status = 'waiting'
           AND mq.game_id = :gid
           AND LOWER(TRIM(mq.region)) = LOWER(TRIM(:region))
           AND mq.user_id != :uid
           AND mq.id != :qid
         ORDER BY skill_diff ASC, mq.created_at ASC
         LIMIT 20"
    );
    $st->execute([
        'skill'  => $skill,
        'gid'    => $gameId,
        'region' => $region,
        'uid'    => $userId,
        'qid'    => $seekerId,
    ]);

    [$picked, $sameRole] = match_pick_with_fallback($st->fetchAll(), $position);
    if ($picked === null) {
        return null;
    }

    $picked['match_source'] = 'queue';
    $picked['same_role_fallback'] = $sameRole;

    return $picked;
}

/**
 * Ищет напарника среди тех, кто указал данные в личном кабинете (каталог), без очереди.
 *
 * @param array<string, mixed> $seeker
 * @return array<string, mixed>|null
 */
function match_find_partner_in_profiles(PDO $pdo, array $seeker): ?array
{
    $userId = (int) ($seeker['user_id'] ?? 0);
    $gameId = (int) ($seeker['game_id'] ?? 0);
    $skill = (int) ($seeker['skill_level'] ?? 0);
    $region = (string) ($seeker['region'] ?? '');
    $position = (string) ($seeker['position'] ?? '');

    if ($userId <= 0 || $gameId <= 0) {
        return null;
    }

    $st = $pdo->prepare(
        'SELECT pg.user_id, pg.game_id, pg.skill_level, pg.region, pg.position,
                ABS(pg.skill_level - :skill) AS skill_diff
         FROM player_game pg
         INNER JOIN users u ON u.id = pg.user_id
         WHERE pg.game_id = :gid
           AND pg.user_id != :uid
           AND u.email_verified_at IS NOT NULL
           AND pg.skill_level IS NOT NULL
           AND pg.region IS NOT NULL AND TRIM(pg.region) != \'\'
           AND pg.position IS NOT NULL AND TRIM(pg.position) != \'\'
           AND LOWER(TRIM(pg.region)) = LOWER(TRIM(:region))
           AND pg.user_id NOT IN (
               SELECT mq.user_id FROM match_queue mq
               WHERE mq.game_id = :gid2 AND mq.status = \'waiting\'
           )
         ORDER BY skill_diff ASC, pg.updated_at DESC
         LIMIT 30'
    );
    $st->execute([
        'skill'  => $skill,
        'gid'    => $gameId,
        'gid2'   => $gameId,
        'uid'    => $userId,
        'region' => $region,
    ]);

    [$picked, $sameRole] = match_pick_with_fallback($st->fetchAll(), $position);
    if ($picked === null) {
        return null;
    }

    $picked['match_source'] = 'profile';
    $picked['same_role_fallback'] = $sameRole;

    return $picked;
}

/**
 * Сначала очередь, затем каталог игроков на сайте.
 *
 * @param array<string, mixed> $seeker
 * @return array<string, mixed>|null
 */
function match_find_partner(PDO $pdo, array $seeker): ?array
{
    $fromQueue = match_find_partner_in_queue($pdo, $seeker);
    if ($fromQueue !== null) {
        return $fromQueue;
    }

    return match_find_partner_in_profiles($pdo, $seeker);
}

function match_apply_seeker_matched(PDO $pdo, array $seeker, int $partnerUserId): bool
{
    $seekerQueueId = (int) ($seeker['id'] ?? 0);
    if ($seekerQueueId <= 0 || $partnerUserId <= 0) {
        return false;
    }

    try {
        $upd = $pdo->prepare(
            "UPDATE match_queue
             SET status = 'matched', matched_user_id = :partner, matched_at = NOW()
             WHERE id = :id AND status = 'waiting'"
        );
        $upd->execute(['partner' => $partnerUserId, 'id' => $seekerQueueId]);

        return $upd->rowCount() > 0;
    } catch (PDOException) {
        return false;
    }
}

function match_apply_pair(PDO $pdo, array $seeker, array $partner): bool
{
    $seekerQueueId = (int) ($seeker['id'] ?? 0);
    $partnerQueueId = (int) ($partner['id'] ?? 0);
    $seekerUserId = (int) ($seeker['user_id'] ?? 0);
    $partnerUserId = (int) ($partner['user_id'] ?? 0);

    if ($seekerQueueId <= 0 || $partnerQueueId <= 0) {
        return false;
    }

    try {
        $pdo->beginTransaction();

        $upd = $pdo->prepare(
            "UPDATE match_queue
             SET status = 'matched', matched_user_id = :partner, matched_at = NOW()
             WHERE id = :id AND status = 'waiting'"
        );

        $upd->execute(['partner' => $partnerUserId, 'id' => $seekerQueueId]);
        if ($upd->rowCount() === 0) {
            $pdo->rollBack();

            return false;
        }

        $upd->execute(['partner' => $seekerUserId, 'id' => $partnerQueueId]);
        if ($upd->rowCount() === 0) {
            $pdo->rollBack();

            return false;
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

/**
 * @return array<string, mixed>|null
 */
function match_partner_profile(PDO $pdo, int $partnerUserId, int $gameId): ?array
{
    $st = $pdo->prepare(
        'SELECT u.id, u.display_name, pg.in_game_name, pg.rank_note, pg.profile_url
         FROM users u
         LEFT JOIN player_game pg ON pg.user_id = u.id AND pg.game_id = :gid
         WHERE u.id = :uid AND u.email_verified_at IS NOT NULL
         LIMIT 1'
    );
    $st->execute(['uid' => $partnerUserId, 'gid' => $gameId]);
    $row = $st->fetch();

    return $row !== false ? $row : null;
}

/**
 * @param array<string, mixed> $queueRow
 */
function match_partner_from_queue(PDO $pdo, array $queueRow): ?array
{
    $partnerUserId = (int) ($queueRow['user_id'] ?? 0);
    $gameId = (int) ($queueRow['game_id'] ?? 0);

    return match_partner_profile($pdo, $partnerUserId, $gameId);
}

/**
 * @return array<string, mixed>
 */
function match_format_partner(array $profile, array $queueRow): array
{
    return [
        'nickname'     => (string) ($profile['display_name'] ?? ''),
        'in_game_name' => (string) ($profile['in_game_name'] ?? ''),
        'skill_level'  => (int) ($queueRow['skill_level'] ?? 0),
        'region'       => (string) ($queueRow['region'] ?? ''),
        'position'     => (string) ($queueRow['position'] ?? ''),
        'rank_note'    => (string) ($profile['rank_note'] ?? ''),
        'profile_url'  => (string) ($profile['profile_url'] ?? ''),
    ];
}

/**
 * @param array<string, mixed> $queueRow
 * @return array<string, mixed>
 */
function match_try_match(PDO $pdo, array $queueRow): array
{
    if (($queueRow['status'] ?? '') !== 'waiting') {
        return match_build_status_response($pdo, $queueRow);
    }

    $partner = match_find_partner($pdo, $queueRow);
    if ($partner === null) {
        $diag = match_diagnose_search($pdo, $queueRow);

        return [
            'ok'      => true,
            'status'  => 'waiting',
            'message' => 'Ищем напарника в очереди и среди игроков в каталоге…',
            'hint'    => $diag['hint'] !== '' ? $diag['hint'] : null,
            'queue'   => match_format_queue($queueRow),
        ];
    }

    $source = (string) ($partner['match_source'] ?? 'queue');
    $sameRoleFallback = !empty($partner['same_role_fallback']);
    $applied = false;
    if ($source === 'queue') {
        $applied = match_apply_pair($pdo, $queueRow, $partner);
    } else {
        $applied = match_apply_seeker_matched($pdo, $queueRow, (int) ($partner['user_id'] ?? 0));
    }

    if (!$applied) {
        return [
            'ok'      => true,
            'status'  => 'waiting',
            'message' => 'Ищем напарника в очереди и среди игроков в каталоге…',
            'queue'   => match_format_queue($queueRow),
        ];
    }

    $fresh = match_queue_row_by_id($pdo, (int) $queueRow['id']);
    if ($fresh === null) {
        api_json_error('Ошибка очереди.', 500);
    }

    $partnerUserId = (int) ($partner['user_id'] ?? 0);
    $profile = match_partner_profile($pdo, $partnerUserId, (int) $fresh['game_id']);
    if ($profile === null) {
        api_json_error('Напарник найден, но профиль недоступен.', 500);
    }

    $message = $source === 'queue'
        ? 'Напарник найден! Он тоже в поиске.'
        : 'Напарник найден по данным в каталоге игроков.';
    if ($sameRoleFallback) {
        $message .= ' (та же роль — других позиций не было)';
    }

    return [
        'ok'            => true,
        'status'        => 'matched',
        'message'       => $message,
        'match_source'  => $source,
        'same_role'     => $sameRoleFallback,
        'partner'       => match_format_partner($profile, $partner),
        'game'          => [
            'slug'  => (string) ($fresh['game_slug'] ?? ''),
            'title' => (string) ($fresh['game_title'] ?? ''),
        ],
        'queue'         => match_format_queue($fresh),
    ];
}

/**
 * @param array<string, mixed> $queueRow
 * @return array<string, mixed>
 */
function match_build_status_response(PDO $pdo, array $queueRow): array
{
    if (($queueRow['status'] ?? '') === 'matched') {
        $partnerUserId = (int) ($queueRow['matched_user_id'] ?? 0);
        if ($partnerUserId <= 0) {
            return ['ok' => true, 'status' => 'idle', 'message' => 'Сессия подбора завершена.'];
        }

        $gameId = (int) $queueRow['game_id'];
        $profile = match_partner_profile($pdo, $partnerUserId, $gameId);
        if ($profile === null) {
            return ['ok' => true, 'status' => 'idle', 'message' => 'Сессия подбора завершена.'];
        }

        $partnerMeta = match_find_partner_queue_for_users($pdo, $partnerUserId, $gameId);
        if ($partnerMeta === null) {
            $partnerMeta = match_fetch_profile_match_meta($pdo, $partnerUserId, $gameId);
        }
        if ($partnerMeta === null) {
            return ['ok' => true, 'status' => 'idle', 'message' => 'Сессия подбора завершена.'];
        }

        return [
            'ok'      => true,
            'status'  => 'matched',
            'message' => 'Ваш напарник',
            'partner' => match_format_partner($profile, $partnerMeta),
            'game'    => [
                'slug'  => (string) ($queueRow['game_slug'] ?? ''),
                'title' => (string) ($queueRow['game_title'] ?? ''),
            ],
            'queue'   => match_format_queue($queueRow),
        ];
    }

    $diag = match_diagnose_search($pdo, $queueRow);

    return [
        'ok'      => true,
        'status'  => 'waiting',
        'message' => 'Ищем напарника в очереди и среди игроков в каталоге…',
        'hint'    => $diag['hint'] !== '' ? $diag['hint'] : null,
        'queue'   => match_format_queue($queueRow),
    ];
}

/**
 * @return array<string, mixed>|null
 */
function match_fetch_profile_match_meta(PDO $pdo, int $userId, int $gameId): ?array
{
    if ($userId <= 0 || $gameId <= 0) {
        return null;
    }

    try {
        $st = $pdo->prepare(
            'SELECT user_id, game_id, skill_level, region, position
             FROM player_game WHERE user_id = :uid AND game_id = :gid LIMIT 1'
        );
        $st->execute(['uid' => $userId, 'gid' => $gameId]);
        $row = $st->fetch();

        return $row !== false ? $row : null;
    } catch (PDOException) {
        return null;
    }
}

/**
 * @return array<string, mixed>|null
 */
function match_find_partner_queue_for_users(PDO $pdo, int $partnerUserId, int $gameId): ?array
{
    $st = $pdo->prepare(
        "SELECT mq.* FROM match_queue mq
         WHERE mq.user_id = :uid AND mq.game_id = :gid AND mq.status = 'matched'
         ORDER BY mq.matched_at DESC
         LIMIT 1"
    );
    $st->execute(['uid' => $partnerUserId, 'gid' => $gameId]);
    $row = $st->fetch();

    return $row !== false ? $row : null;
}

/**
 * @param array<string, mixed> $queueRow
 * @return array<string, mixed>
 */
function match_format_queue(array $queueRow): array
{
    return [
        'skill_level' => (int) ($queueRow['skill_level'] ?? 0),
        'region'      => (string) ($queueRow['region'] ?? ''),
        'position'    => (string) ($queueRow['position'] ?? ''),
        'game'        => [
            'slug'  => (string) ($queueRow['game_slug'] ?? ''),
            'title' => (string) ($queueRow['game_title'] ?? ''),
        ],
    ];
}
