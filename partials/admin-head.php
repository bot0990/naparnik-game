<?php
declare(strict_types=1);

$layoutCssPath = dirname(__DIR__) . '/layout.css';
$layoutCssVersion = is_file($layoutCssPath) ? (string) filemtime($layoutCssPath) : '1';
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="../layout.css?v=<?= htmlspecialchars($layoutCssVersion, ENT_QUOTES, 'UTF-8') ?>">
