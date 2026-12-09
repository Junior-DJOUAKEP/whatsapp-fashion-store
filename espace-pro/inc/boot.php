<?php
declare(strict_types=1);
define('IS_ADMIN_AREA', true);
require dirname(__DIR__, 2) . '/includes/init.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private');
require __DIR__ . '/helpers.php';
