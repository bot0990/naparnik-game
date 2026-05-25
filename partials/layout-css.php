<?php
declare(strict_types=1);

$layoutCssPath = dirname(__DIR__) . '/layout.css';
$layoutCssVersion = is_file($layoutCssPath) ? (string) filemtime($layoutCssPath) : '1';
?>
<link rel="stylesheet" href="layout.css?v=<?= htmlspecialchars($layoutCssVersion, ENT_QUOTES, 'UTF-8') ?>">
