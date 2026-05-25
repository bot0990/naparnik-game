<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/admin.php';

$pdo = db_connect();
bootstrap_database($pdo);
admin_require_access();
