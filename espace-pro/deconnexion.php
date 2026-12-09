<?php
require __DIR__ . '/inc/boot.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(admin_url());
csrf_check();
if ($a = current_admin()) journal('deconnexion', 'admin', (int)$a['id']);
admin_logout();
flash('success', 'Vous êtes déconnecté(e).');
redirect(admin_url('connexion.php'));
