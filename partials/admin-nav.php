<?php
declare(strict_types=1);
?>
<header class="topbar topbar--admin">
    <div class="topbar__inner">
        <a class="brand" href="index.php">Админ<span>.</span>панель</a>
        <nav class="nav" aria-label="Админ-меню">
            <a href="stats.php">Статистика</a>
            <a href="index.php">Таблицы</a>
            <a href="../index.php">Сайт</a>
        </nav>
        <div class="nav-auth">
            <span class="nav-auth__user"><?= htmlspecialchars((string) auth_user_display_name(), ENT_QUOTES, 'UTF-8') ?></span>
            <a href="../logout.php">Выход</a>
        </div>
    </div>
</header>
