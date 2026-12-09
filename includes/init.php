<?php
/**
 * Point d'entrée commun : à inclure en première ligne de chaque page.
 *   require __DIR__ . '/includes/init.php';            (site public)
 *   require __DIR__ . '/../includes/init.php';         (espace pro)
 */
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('INC_PATH', __DIR__);

// Pas encore installé → installateur
if (!is_file(INC_PATH . '/config.php')) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $base = preg_replace('#/espace-pro$#', '', $base);
    header('Location: ' . $base . '/install.php');
    exit;
}
require INC_PATH . '/config.php';

date_default_timezone_set('Africa/Douala');
mb_internal_encoding('UTF-8');

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', INC_PATH . '/logs/php-errors.log');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// En-têtes de sécurité
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Session durcie
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
session_name('SHOPSESS');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_start();

require INC_PATH . '/db.php';
require INC_PATH . '/functions.php';
require INC_PATH . '/auth.php';
require INC_PATH . '/maintenance.php';
maybe_run_migrations();

// Mode maintenance (l'espace pro reste accessible)
if (!defined('IS_ADMIN_AREA') && setting('maintenance') === '1' && !current_admin()) {
    http_response_code(503);
    header('Retry-After: 3600');
    require INC_PATH . '/views/maintenance.php';
    exit;
}
