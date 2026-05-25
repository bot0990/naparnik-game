<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/api.php';
require_once dirname(__DIR__) . '/config/matchmaking.php';

$pdo = db_connect();
bootstrap_database($pdo);

if ($pdo === null) {
    api_json_error('База данных недоступна.', 503);
}

try {
    match_queue_cleanup($pdo);

    $userId = api_require_auth();
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($method === 'POST') {
        api_require_method('POST');
        $body = api_read_json_body();
        if ($body === [] && $_POST !== []) {
            $body = $_POST;
        }

        $prefs = match_resolve_preferences($pdo, $userId, $body);
        if ($prefs === null) {
            api_json_error(
                'Укажите game и параметры поиска (skill_level, region, position) в запросе или сохраните их в личном кабинете → Игры.',
                422,
                ['example' => [
                    'game'        => 'cs2',
                    'skill_level' => 5,
                    'region'      => 'EU West',
                    'position'    => 'AWP',
                ]]
            );
        }

        $game = fetch_game_by_slug($pdo, $prefs['game']);
        if ($game === null || empty($game['id'])) {
            api_json_error('Игра не найдена. Передайте slug из каталога (например cs2, valorant).', 404);
        }

        $queueRow = match_join_queue($pdo, $userId, (int) $game['id'], $prefs);
        if ($queueRow === null) {
            api_json_error('Не удалось добавить в очередь.', 500);
        }

        api_json_response(match_try_match($pdo, $queueRow));
    }

    if ($method === 'GET') {
        $gameSlug = trim((string) ($_GET['game'] ?? ''));
        if (isset($_GET['prefs']) && $gameSlug !== '') {
            $saved = fetch_player_game_by_slug($pdo, $userId, $gameSlug);
            api_json_response([
                'ok'    => true,
                'saved' => match_format_saved_game_prefs($saved),
            ]);
        }

        $active = match_user_active_queue($pdo, $userId);
        if ($active === null) {
            api_json_response([
                'ok'      => true,
                'status'  => 'idle',
                'message' => 'Вы не в очереди. Отправьте POST для поиска напарника.',
            ]);
        }

        if (($active['status'] ?? '') === 'waiting') {
            api_json_response(match_try_match($pdo, $active));
        }

        api_json_response(match_build_status_response($pdo, $active));
    }

    if ($method === 'DELETE') {
        match_cancel_user_waiting($pdo, $userId);
        api_json_response([
            'ok'      => true,
            'status'  => 'idle',
            'message' => 'Поиск отменён.',
        ]);
    }

    api_json_error('Метод не поддерживается.', 405);
} catch (JsonException) {
    api_json_error('Некорректный JSON в теле запроса.', 400);
}
