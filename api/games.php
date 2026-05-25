<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/api.php';

$pdo = db_connect();
bootstrap_database($pdo);

api_require_method('GET');

$games = fetch_games_for_home($pdo);
$list = [];
foreach ($games as $g) {
    if (empty($g['id']) || empty($g['slug'])) {
        continue;
    }
    $list[] = [
        'id'    => (int) $g['id'],
        'slug'  => (string) $g['slug'],
        'title' => (string) ($g['title'] ?? ''),
        'blurb' => (string) ($g['blurb'] ?? ''),
    ];
}

api_json_response(['ok' => true, 'games' => $list]);
