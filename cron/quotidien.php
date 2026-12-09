<?php
/**
 * Tâche cron facultative (cPanel › Tâches cron, 1 fois par jour) :
 *   php /home/VOTRE_COMPTE/public_html/cron/quotidien.php
 * Sans cron, les mêmes tâches tournent à la première ouverture de l'espace pro de la journée.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('IS_ADMIN_AREA', true);
$_SERVER['SCRIPT_NAME'] = '/cron/quotidien.php';
require dirname(__DIR__) . '/includes/init.php';
run_daily_tasks(true);
echo date('c') . " tâches quotidiennes OK\n";
