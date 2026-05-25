<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';

$pdo = db_connect();
bootstrap_database($pdo);

$navActive = 'match';
$uid = auth_user_id();
$games = fetch_games_for_home($pdo);
$detailsByGame = $uid !== null ? fetch_user_player_game_details($pdo, $uid) : [];
$gamePrefsForJs = [];
foreach ($games as $g) {
    $gid = isset($g['id']) ? (int) $g['id'] : 0;
    $slug = (string) ($g['slug'] ?? '');
    if ($gid <= 0 || $slug === '') {
        continue;
    }
    $d = $detailsByGame[$gid] ?? null;
    if ($d === null) {
        continue;
    }
    $gamePrefsForJs[$slug] = [
        'skill_level' => $d['skill_level'],
        'region'      => $d['region'],
        'position'    => $d['position'],
    ];
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Поиск напарника</title>
    <?php require __DIR__ . '/partials/layout-css.php'; ?>
</head>
<body class="page">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main class="content content--narrow">
        <section class="section">
            <h1 class="page-title">Поиск напарника</h1>
            <p class="intro">Система ищет напарника в <strong>очереди</strong> и среди игроков, которые указали уровень, регион и роль в <a href="account.php?tab=games">личном кабинете</a>.</p>

            <?php if ($uid === null): ?>
                <p class="alert alert--error">Для поиска нужно <a href="login.php">войти</a> в аккаунт.</p>
            <?php else: ?>
                <form class="form-stack intro-block" id="match-form">
                    <label class="field">
                        <span class="field__label">Игра</span>
                        <select class="field__input" name="game" id="match-game" required>
                            <option value="">Выберите игру</option>
                            <?php foreach ($games as $g): ?>
                                <?php if (empty($g['slug'])) {
                                    continue;
                                } ?>
                                <option value="<?= htmlspecialchars((string) $g['slug'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string) ($g['title'] ?? $g['slug']), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field">
                        <span class="field__label">Уровень / ранг (1 — новичок, 10 — про)</span>
                        <input class="field__input" type="number" name="skill_level" id="match-skill" min="1" max="10" value="5" required>
                    </label>

                    <label class="field">
                        <span class="field__label">Регион</span>
                        <input class="field__input" type="text" name="region" id="match-region" required maxlength="64"
                               placeholder="EU West, RU, NA East…">
                    </label>

                    <label class="field">
                        <span class="field__label">Позиция / роль</span>
                        <input class="field__input" type="text" name="position" id="match-position" required maxlength="64"
                               placeholder="AWP, саппорт, дуэлянт, IGL…">
                    </label>

                    <p>
                        <button class="btn btn--primary" type="submit" id="match-submit">Найти напарника</button>
                        <button class="btn btn--ghost" type="button" id="match-cancel" hidden>Отменить поиск</button>
                    </p>
                </form>

                <div id="match-result" class="intro-block match-result" hidden></div>
            <?php endif; ?>
        </section>
    </main>

    <?php if ($uid !== null): ?>
    <script>
    const GAME_PREFS = <?= json_encode($gamePrefsForJs, JSON_UNESCAPED_UNICODE) ?: '{}' ?>;
    (function () {
        const form = document.getElementById('match-form');
        const gameSelect = document.getElementById('match-game');
        const skillInput = document.getElementById('match-skill');
        const regionInput = document.getElementById('match-region');
        const positionInput = document.getElementById('match-position');

        function applySavedPrefs(slug) {
            const p = GAME_PREFS[slug];
            if (!p) return;
            if (p.skill_level) skillInput.value = p.skill_level;
            if (p.region) regionInput.value = p.region;
            if (p.position) positionInput.value = p.position;
        }

        gameSelect.addEventListener('change', function () {
            applySavedPrefs(gameSelect.value);
        });
        if (gameSelect.value) applySavedPrefs(gameSelect.value);
        const result = document.getElementById('match-result');
        const cancelBtn = document.getElementById('match-cancel');
        const submitBtn = document.getElementById('match-submit');
        let pollTimer = null;

        function showResult(html, isError) {
            result.hidden = false;
            result.className = 'intro-block match-result' + (isError ? ' match-result--error' : ' match-result--ok');
            result.innerHTML = html;
        }

        function setWaitingUI(active) {
            cancelBtn.hidden = !active;
            submitBtn.disabled = active;
        }

        function renderResponse(data) {
            if (data.status === 'matched' && data.partner) {
                setWaitingUI(false);
                if (pollTimer) clearInterval(pollTimer);
                const p = data.partner;
                const nick = escapeHtml(p.nickname || 'Игрок');
                const ign = p.in_game_name ? ' <span class="muted">(' + escapeHtml(p.in_game_name) + ')</span>' : '';
                const link = p.profile_url
                    ? ' <a href="' + escapeHtml(p.profile_url) + '" target="_blank" rel="noopener">Профиль</a>'
                    : '';
                const srcNote = data.match_source === 'profile'
                    ? '<p class="muted">Подобран по данным в каталоге (не в активном поиске).</p>'
                    : '<p class="muted">Подобран из очереди — игрок тоже ищет напарника.</p>';
                showResult(
                    '<h2 class="section-title" style="margin-top:0">Напарник найден</h2>' +
                    srcNote +
                    '<p class="match-result__partner">' + nick + ign + link + '</p>' +
                    '<ul class="match-result__meta">' +
                    '<li>Ранг (очередь): ' + escapeHtml(String(p.skill_level)) + '</li>' +
                    '<li>Регион: ' + escapeHtml(p.region) + '</li>' +
                    '<li>Роль: ' + escapeHtml(p.position) + '</li>' +
                    (p.rank_note ? '<li>Примечание: ' + escapeHtml(p.rank_note) + '</li>' : '') +
                    '</ul>',
                    false
                );
                return;
            }

            if (data.status === 'waiting') {
                setWaitingUI(true);
                let html = '<p class="alert alert--ok">' + escapeHtml(data.message || 'Ищем напарника…') + '</p>';
                if (data.hint) {
                    html += '<p class="muted" style="margin-top:0.75rem">' + escapeHtml(data.hint) + '</p>';
                }
                showResult(html, false);
                return;
            }

            setWaitingUI(false);
            if (pollTimer) clearInterval(pollTimer);
            showResult('<p class="muted">' + escapeHtml(data.message || 'Очередь пуста.') + '</p>', false);
        }

        function escapeHtml(s) {
            const d = document.createElement('div');
            d.textContent = s;
            return d.innerHTML;
        }

        async function apiMatch(method, body) {
            const opts = { method, credentials: 'same-origin', headers: {} };
            if (body) {
                opts.headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(body);
            }
            const res = await fetch('api/match.php', opts);
            const data = await res.json();
            if (!res.ok || data.ok === false) {
                throw new Error(data.error || 'Ошибка API');
            }
            return data;
        }

        async function pollStatus() {
            try {
                const data = await apiMatch('GET');
                renderResponse(data);
                if (data.status !== 'waiting' && pollTimer) {
                    clearInterval(pollTimer);
                    pollTimer = null;
                }
            } catch (e) {
                setWaitingUI(false);
                if (pollTimer) clearInterval(pollTimer);
                showResult('<p class="alert alert--error">' + escapeHtml(e.message) + '</p>', true);
            }
        }

        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const payload = {
                game: document.getElementById('match-game').value,
                skill_level: parseInt(document.getElementById('match-skill').value, 10),
                region: document.getElementById('match-region').value.trim(),
                position: document.getElementById('match-position').value.trim()
            };
            try {
                const data = await apiMatch('POST', payload);
                renderResponse(data);
                if (data.status === 'waiting' && !pollTimer) {
                    pollTimer = setInterval(pollStatus, 3000);
                }
            } catch (err) {
                setWaitingUI(false);
                showResult('<p class="alert alert--error">' + escapeHtml(err.message) + '</p>', true);
            }
        });

        cancelBtn.addEventListener('click', async function () {
            try {
                await apiMatch('DELETE');
                if (pollTimer) clearInterval(pollTimer);
                pollTimer = null;
                setWaitingUI(false);
                showResult('<p class="muted">Поиск отменён.</p>', false);
            } catch (err) {
                showResult('<p class="alert alert--error">' + escapeHtml(err.message) + '</p>', true);
            }
        });

        pollStatus();
    })();
    </script>
    <?php endif; ?>

    <?php require __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
