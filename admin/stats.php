<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/config/admin_stats.php';

$stats = admin_collect_stats($pdo);
$totals = $stats['totals'];
$chartData = json_encode([
    'registrations_30d'  => $stats['registrations_30d'],
    'match_by_status'    => $stats['match_by_status'],
    'profiles_by_game'   => $stats['profiles_by_game'],
    'queue_by_game'      => $stats['queue_by_game'],
    'skill_distribution' => $stats['skill_distribution'],
    'verification'       => [
        'labels' => ['Подтверждён', 'Не подтверждён'],
        'values' => [
            (int) $totals['users_verified'],
            (int) $totals['users_unverified'],
        ],
    ],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <?php require dirname(__DIR__) . '/partials/admin-head.php'; ?>
    <title>Статистика — админ</title>
</head>
<body class="page page--admin">
    <?php require dirname(__DIR__) . '/partials/admin-nav.php'; ?>

    <main class="content">
        <section class="section">
            <h1 class="page-title">Статистика сайта</h1>
            <p class="intro">Сводка по пользователям, играм, профилям и подбору напарников.</p>

            <div class="admin-kpi-grid">
                <div class="admin-kpi card">
                    <span class="admin-kpi__label">Пользователей</span>
                    <span class="admin-kpi__value"><?= (int) $totals['users'] ?></span>
                    <span class="admin-kpi__hint muted">+<?= (int) $stats['registrations_7d'] ?> за 7 дней</span>
                </div>
                <div class="admin-kpi card">
                    <span class="admin-kpi__label">Подтверждён email</span>
                    <span class="admin-kpi__value"><?= (int) $totals['users_verified'] ?></span>
                    <span class="admin-kpi__hint muted"><?= (int) $totals['users_unverified'] ?> без подтверждения</span>
                </div>
                <div class="admin-kpi card">
                    <span class="admin-kpi__label">Профилей в играх</span>
                    <span class="admin-kpi__value"><?= (int) $totals['player_profiles'] ?></span>
                    <span class="admin-kpi__hint muted"><?= (int) $totals['games'] ?> игр в каталоге</span>
                </div>
                <div class="admin-kpi card">
                    <span class="admin-kpi__label">Успешных матчей</span>
                    <span class="admin-kpi__value"><?= (int) $totals['matches_done'] ?></span>
                    <span class="admin-kpi__hint muted">+<?= (int) $stats['matches_7d'] ?> за 7 дней</span>
                </div>
                <div class="admin-kpi card">
                    <span class="admin-kpi__label">Записей в очереди</span>
                    <span class="admin-kpi__value"><?= (int) $totals['match_queue'] ?></span>
                    <span class="admin-kpi__hint muted">всего в match_queue</span>
                </div>
                <div class="admin-kpi card">
                    <span class="admin-kpi__label">Администраторов</span>
                    <span class="admin-kpi__value"><?= (int) $totals['admins'] ?></span>
                </div>
            </div>

            <div class="admin-charts">
                <div class="admin-chart-card card">
                    <h2 class="admin-chart-card__title">Регистрации за 30 дней</h2>
                    <div class="admin-chart-wrap">
                        <canvas id="chart-registrations" aria-label="График регистраций"></canvas>
                    </div>
                </div>

                <div class="admin-chart-card card">
                    <h2 class="admin-chart-card__title">Подтверждение email</h2>
                    <div class="admin-chart-wrap admin-chart-wrap--compact">
                        <canvas id="chart-verification" aria-label="Круговая диаграмма верификации"></canvas>
                    </div>
                </div>

                <div class="admin-chart-card card">
                    <h2 class="admin-chart-card__title">Очередь подбора по статусу</h2>
                    <div class="admin-chart-wrap admin-chart-wrap--compact">
                        <canvas id="chart-match-status" aria-label="Статусы очереди"></canvas>
                    </div>
                </div>

                <div class="admin-chart-card card admin-chart-card--wide">
                    <h2 class="admin-chart-card__title">Профили игроков по играм</h2>
                    <div class="admin-chart-wrap">
                        <canvas id="chart-profiles-game" aria-label="Профили по играм"></canvas>
                    </div>
                </div>

                <div class="admin-chart-card card admin-chart-card--wide">
                    <h2 class="admin-chart-card__title">Уровень навыка в профилях (1–10)</h2>
                    <div class="admin-chart-wrap">
                        <canvas id="chart-skill" aria-label="Распределение уровня навыка"></canvas>
                    </div>
                </div>

                <?php if ($stats['queue_by_game']['labels'] !== []): ?>
                <div class="admin-chart-card card admin-chart-card--wide">
                    <h2 class="admin-chart-card__title">Сейчас в поиске (waiting) по играм</h2>
                    <div class="admin-chart-wrap">
                        <canvas id="chart-queue-game" aria-label="Ожидающие в очереди по играм"></canvas>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" crossorigin="anonymous"></script>
    <script>
    (function () {
        const data = <?= $chartData ?>;
        const gridColor = 'rgba(148, 163, 184, 0.2)';
        const textColor = '#94a3b8';
        const accent = '#38bdf8';
        const accent2 = '#a78bfa';
        const palette = ['#38bdf8', '#a78bfa', '#34d399', '#fbbf24', '#f87171', '#fb923c', '#2dd4bf', '#e879f9'];

        const baseOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    labels: { color: textColor, font: { family: 'system-ui' } }
                }
            },
            scales: {
                x: {
                    ticks: { color: textColor, maxRotation: 45 },
                    grid: { color: gridColor }
                },
                y: {
                    beginAtZero: true,
                    ticks: { color: textColor, precision: 0 },
                    grid: { color: gridColor }
                }
            }
        };

        function lineChart(id, dataset) {
            const el = document.getElementById(id);
            if (!el) return;
            new Chart(el, {
                type: 'line',
                data: {
                    labels: dataset.labels,
                    datasets: [{
                        label: 'Регистрации',
                        data: dataset.values,
                        borderColor: accent,
                        backgroundColor: 'rgba(56, 189, 248, 0.15)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 2
                    }]
                },
                options: baseOptions
            });
        }

        function barChart(id, label, dataset, horizontal) {
            const el = document.getElementById(id);
            if (!el) return;
            new Chart(el, {
                type: 'bar',
                data: {
                    labels: dataset.labels,
                    datasets: [{
                        label: label,
                        data: dataset.values,
                        backgroundColor: palette.slice(0, dataset.labels.length),
                        borderRadius: 4
                    }]
                },
                options: Object.assign({}, baseOptions, {
                    indexAxis: horizontal ? 'y' : 'x',
                    scales: horizontal ? {
                        x: { beginAtZero: true, ticks: { color: textColor, precision: 0 }, grid: { color: gridColor } },
                        y: { ticks: { color: textColor }, grid: { display: false } }
                    } : baseOptions.scales
                })
            });
        }

        function doughnutChart(id, dataset) {
            const el = document.getElementById(id);
            if (!el) return;
            new Chart(el, {
                type: 'doughnut',
                data: {
                    labels: dataset.labels,
                    datasets: [{
                        data: dataset.values,
                        backgroundColor: palette,
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { color: textColor }
                        }
                    }
                }
            });
        }

        lineChart('chart-registrations', data.registrations_30d);
        doughnutChart('chart-verification', data.verification);
        doughnutChart('chart-match-status', data.match_by_status);
        barChart('chart-profiles-game', 'Профилей', data.profiles_by_game, true);
        barChart('chart-skill', 'Игроков', data.skill_distribution, false);
        if (data.queue_by_game.labels.length) {
            barChart('chart-queue-game', 'В поиске', data.queue_by_game, true);
        }
    })();
    </script>
</body>
</html>
