# Напарник.game

Веб-приложение для поиска напарников в онлайн-играх (дипломный проект).  
Стек: PHP, MySQL, HTML/CSS, JavaScript.

## Возможности

- Регистрация с подтверждением email
- Личный кабинет и профили по играм
- Поиск напарника (matchmaking API)
- Админ-панель: таблицы БД и статистика

## Установка (MAMP)

1. Склонируйте репозиторий в `htdocs`.
2. Создайте БД `partner_match` (или импортируйте `database/schema.sql`).
3. Скопируйте `config/database.local.example.php` → `config/database.local.php` и укажите хост/логин MySQL.
4. Опционально: `config/admin.local.example.php` → `config/admin.local.php` — email администратора.
5. Откройте сайт в браузере, например `http://localhost:8888/Диплом/`.

Таблицы создаются автоматически при первом заходе (`bootstrap_database`).

## Структура

- `config/` — БД, авторизация, matchmaking, почта
- `api/` — JSON API игр и подбора
- `admin/` — админ-панель и статистика
- `database/schema.sql` — схема MySQL

## GitHub

Репозиторий: [github.com/Molodkin/naparnik-game](https://github.com/Molodkin/naparnik-game)

После клонирования не забудьте `config/database.local.php` (см. `database.local.example.php`).

## Лицензия

Учебный проект.
