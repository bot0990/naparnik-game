<?php
declare(strict_types=1);

/**
 * @return array<string, mixed>
 */
function admin_collect_stats(?PDO $pdo): array
{
    $empty = [
        'totals'              => [
            'users'           => 0,
            'users_verified'  => 0,
            'users_unverified'=> 0,
            'admins'          => 0,
            'games'           => 0,
            'player_profiles' => 0,
            'match_queue'     => 0,
            'matches_done'    => 0,
        ],
        'registrations_30d'   => ['labels' => [], 'values' => []],
        'match_by_status'     => ['labels' => [], 'values' => []],
        'profiles_by_game'    => ['labels' => [], 'values' => []],
        'queue_by_game'       => ['labels' => [], 'values' => []],
        'skill_distribution'  => ['labels' => [], 'values' => []],
        'registrations_7d'    => 0,
        'matches_7d'          => 0,
    ];

    if ($pdo === null) {
        return $empty;
    }

    try {
        $totals = admin_stats_totals($pdo);
        $reg30 = admin_stats_registrations_by_day($pdo, 30);
        $matchStatus = admin_stats_match_queue_by_status($pdo);
        $profilesGame = admin_stats_profiles_by_game($pdo, 12);
        $queueGame = admin_stats_queue_waiting_by_game($pdo, 10);
        $skill = admin_stats_skill_distribution($pdo);

        return [
            'totals'             => $totals,
            'registrations_30d'  => $reg30,
            'match_by_status'    => $matchStatus,
            'profiles_by_game'   => $profilesGame,
            'queue_by_game'      => $queueGame,
            'skill_distribution' => $skill,
            'registrations_7d'   => admin_stats_count_since($pdo, 'users', 'created_at', 7),
            'matches_7d'         => admin_stats_count_matches_since($pdo, 7),
        ];
    } catch (PDOException) {
        return $empty;
    }
}

/**
 * @return array<string, int>
 */
function admin_stats_totals(PDO $pdo): array
{
    $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $verified = (int) $pdo->query(
        'SELECT COUNT(*) FROM users WHERE email_verified_at IS NOT NULL'
    )->fetchColumn();
    $admins = 0;
    try {
        $admins = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
    } catch (PDOException) {
        // колонка is_admin может отсутствовать на старой схеме
    }
    $games = (int) $pdo->query('SELECT COUNT(*) FROM games')->fetchColumn();
    $profiles = (int) $pdo->query('SELECT COUNT(*) FROM player_game')->fetchColumn();
    $queueAll = 0;
    $matched = 0;
    try {
        $queueAll = (int) $pdo->query('SELECT COUNT(*) FROM match_queue')->fetchColumn();
        $matched = (int) $pdo->query(
            "SELECT COUNT(*) FROM match_queue WHERE status = 'matched'"
        )->fetchColumn();
    } catch (PDOException) {
        // таблица очереди может отсутствовать
    }

    return [
        'users'            => $users,
        'users_verified'   => $verified,
        'users_unverified' => max(0, $users - $verified),
        'admins'           => $admins,
        'games'            => $games,
        'player_profiles'  => $profiles,
        'match_queue'      => $queueAll,
        'matches_done'     => $matched,
    ];
}

/**
 * @return array{labels: list<string>, values: list<int>}
 */
function admin_stats_registrations_by_day(PDO $pdo, int $days): array
{
    $days = max(7, min(90, $days));
    $intervalDays = $days - 1;
    $rows = $pdo->query(
        'SELECT DATE(created_at) AS d, COUNT(*) AS c
         FROM users
         WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ' . (int) $intervalDays . ' DAY)
         GROUP BY DATE(created_at)
         ORDER BY d ASC'
    )->fetchAll();

    $byDate = [];
    foreach ($rows as $row) {
        $byDate[(string) $row['d']] = (int) $row['c'];
    }

    $labels = [];
    $values = [];
    $start = new DateTimeImmutable('today');
    $start = $start->modify('-' . ($days - 1) . ' days');

    for ($i = 0; $i < $days; $i++) {
        $d = $start->modify('+' . $i . ' days');
        $key = $d->format('Y-m-d');
        $labels[] = $d->format('d.m');
        $values[] = $byDate[$key] ?? 0;
    }

    return ['labels' => $labels, 'values' => $values];
}

/**
 * @return array{labels: list<string>, values: list<int>}
 */
function admin_stats_match_queue_by_status(PDO $pdo): array
{
    $labels = ['В ожидании', 'Сматчено', 'Отменено'];
    $keys = ['waiting', 'matched', 'cancelled'];
    $values = [0, 0, 0];

    try {
        $rows = $pdo->query(
            'SELECT status, COUNT(*) AS c FROM match_queue GROUP BY status'
        )->fetchAll();
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['status']] = (int) $row['c'];
        }
        $values = [];
        foreach ($keys as $k) {
            $values[] = $map[$k] ?? 0;
        }
    } catch (PDOException) {
        return ['labels' => $labels, 'values' => $values];
    }

    return ['labels' => $labels, 'values' => $values];
}

/**
 * @return array{labels: list<string>, values: list<int>}
 */
function admin_stats_profiles_by_game(PDO $pdo, int $limit): array
{
    $limit = max(3, min(20, $limit));
    $st = $pdo->prepare(
        'SELECT g.title AS title, COUNT(pg.id) AS c
         FROM games g
         LEFT JOIN player_game pg ON pg.game_id = g.id
         GROUP BY g.id, g.title, g.sort_order
         ORDER BY c DESC, g.sort_order ASC
         LIMIT ' . (int) $limit
    );
    $st->execute();
    $rows = $st->fetchAll();

    $labels = [];
    $values = [];
    foreach ($rows as $row) {
        $labels[] = (string) $row['title'];
        $values[] = (int) $row['c'];
    }

    return ['labels' => $labels, 'values' => $values];
}

/**
 * @return array{labels: list<string>, values: list<int>}
 */
function admin_stats_queue_waiting_by_game(PDO $pdo, int $limit): array
{
    $limit = max(3, min(15, $limit));
    try {
        $st = $pdo->prepare(
            "SELECT g.title AS title, COUNT(mq.id) AS c
             FROM match_queue mq
             INNER JOIN games g ON g.id = mq.game_id
             WHERE mq.status = 'waiting'
             GROUP BY g.id, g.title
             ORDER BY c DESC
             LIMIT " . (int) $limit
        );
        $st->execute();
        $rows = $st->fetchAll();
    } catch (PDOException) {
        return ['labels' => [], 'values' => []];
    }

    $labels = [];
    $values = [];
    foreach ($rows as $row) {
        $labels[] = (string) $row['title'];
        $values[] = (int) $row['c'];
    }

    return ['labels' => $labels, 'values' => $values];
}

/**
 * @return array{labels: list<string>, values: list<int>}
 */
function admin_stats_skill_distribution(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT skill_level AS lvl, COUNT(*) AS c
         FROM player_game
         WHERE skill_level IS NOT NULL
         GROUP BY skill_level
         ORDER BY skill_level ASC'
    )->fetchAll();

    $labels = [];
    $values = [];
    foreach ($rows as $row) {
        $labels[] = (string) (int) $row['lvl'];
        $values[] = (int) $row['c'];
    }

    return ['labels' => $labels, 'values' => $values];
}

function admin_stats_count_since(PDO $pdo, string $table, string $dateColumn, int $days): int
{
    $allowed = ['users' => 'created_at'];
    if (!isset($allowed[$table]) || $allowed[$table] !== $dateColumn) {
        return 0;
    }
    $d = max(1, $days);

    return (int) $pdo->query(
        'SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . (int) $d . ' DAY)'
    )->fetchColumn();
}

function admin_stats_count_matches_since(PDO $pdo, int $days): int
{
    try {
        $d = max(1, $days);

        return (int) $pdo->query(
            "SELECT COUNT(*) FROM match_queue
             WHERE status = 'matched' AND matched_at >= DATE_SUB(NOW(), INTERVAL " . (int) $d . ' DAY)'
        )->fetchColumn();
    } catch (PDOException) {
        return 0;
    }
}
