<?php
/**
 * Installateur automatique — Maison Élégance
 * 1. Vérifie le serveur  2. Crée/importe la base  3. Crée le super admin
 * 4. Écrit includes/config.php puis se verrouille (et s'efface si possible).
 */
declare(strict_types=1);
date_default_timezone_set('Africa/Douala');
session_start();

const ROOT        = __DIR__;
const SCHEMA_FILE = ROOT . '/database/schema.sql';
const CONFIG_FILE = ROOT . '/includes/config.php';
const LOCK_FILE   = ROOT . '/includes/install.lock';

function h(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/** Découpe un fichier SQL en requêtes (gère les chaînes '...' et les commentaires --). */
function split_sql(string $sql): array
{
    $out = []; $buf = ''; $inStr = false; $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if (!$inStr && $c === '-' && ($sql[$i + 1] ?? '') === '-') {      // commentaire jusqu'à la fin de ligne
            $nl = strpos($sql, "\n", $i);
            $i = $nl === false ? $len : $nl;
            $buf .= "\n";
            continue;
        }
        if ($inStr && $c === '\\') { $buf .= $c . ($sql[$i + 1] ?? ''); $i++; continue; }   // \' \\ \n…
        if ($c === "'") {
            if ($inStr && ($sql[$i + 1] ?? '') === "'") { $buf .= "''"; $i++; continue; } // '' échappé
            $inStr = !$inStr;
        }
        if ($c === ';' && !$inStr) {
            if (trim($buf) !== '') $out[] = trim($buf);
            $buf = '';
            continue;
        }
        $buf .= $c;
    }
    if (trim($buf) !== '') $out[] = trim($buf);
    return $out;
}

function pdo_connect(array $db, bool $withDb = true): PDO
{
    $dsn = "mysql:host={$db['host']};port={$db['port']};charset=utf8mb4" . ($withDb ? ";dbname={$db['name']}" : '');
    return new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

// ---------------------------------------------------------------- déjà installé ?
if (is_file(LOCK_FILE)) {
    http_response_code(403);
    exit('<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif;padding:40px">Le site est déjà installé. '
       . 'Supprimez <code>install.php</code> du serveur.</p>');
}

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$step   = (int)($_GET['step'] ?? 1);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $errors[] = 'Session expirée, rechargez la page.';
    $step = 1;
}

// ---------------------------------------------------------------- étape 1 : prérequis
$checks = [
    'PHP 8.0 ou plus (actuel : ' . PHP_VERSION . ')' => version_compare(PHP_VERSION, '8.0.0', '>='),
    'Extension PDO MySQL'                           => extension_loaded('pdo_mysql'),
    'Extension GD (redimensionnement des photos)'   => extension_loaded('gd'),
    'Extension mbstring'                            => extension_loaded('mbstring'),
    'Fichier database/schema.sql présent'           => is_file(SCHEMA_FILE),
    'Dossier includes/ inscriptible'                => is_writable(ROOT . '/includes'),
    'Dossier uploads/ inscriptible'                 => is_dir(ROOT . '/uploads') ? is_writable(ROOT . '/uploads') : @mkdir(ROOT . '/uploads', 0755, true),
];
$allOk = !in_array(false, $checks, true);

// ---------------------------------------------------------------- étape 2 : base de données
if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    $db = [
        'host' => trim($_POST['host'] ?? 'localhost'),
        'port' => (int)($_POST['port'] ?? 3306),
        'name' => trim($_POST['name'] ?? ''),
        'user' => trim($_POST['user'] ?? ''),
        'pass' => (string)($_POST['pass'] ?? ''),
    ];
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $db['name'])) $errors[] = 'Nom de base invalide (lettres, chiffres, _).';
    if ($db['user'] === '') $errors[] = 'Utilisateur MySQL obligatoire.';

    if (!$errors) {
        try {
            if (!empty($_POST['create_db'])) {           // marche en local (XAMPP/WAMP) ; sur cPanel, créer la base dans cPanel
                pdo_connect($db, false)->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            }
            $pdo = pdo_connect($db);
            $exists = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'admins'")->fetchColumn();
            if ($exists) {
                $errors[] = 'Cette base contient déjà les tables du site. Choisissez une base vide.';
            } else {
                foreach (split_sql(file_get_contents(SCHEMA_FILE)) as $q) $pdo->exec($q);
                $pdo->exec("INSERT INTO migrations (fichier) VALUES ('000_schema_initial')");
                // mises à jour livrées avec le site (paramètres et textes complémentaires)
                $migs = glob(ROOT . '/database/migrations/*.sql') ?: [];
                sort($migs, SORT_STRING);
                foreach ($migs as $m) {
                    foreach (split_sql(file_get_contents($m)) as $q) $pdo->exec($q);
                    $pdo->prepare('INSERT INTO migrations (fichier) VALUES (?)')->execute([basename($m, '.sql')]);
                }
                $_SESSION['db'] = $db;
                header('Location: install.php?step=3');
                exit;
            }
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'Access denied'))       $errors[] = 'Accès refusé : vérifiez l\'utilisateur, le mot de passe et ses droits sur la base.';
            elseif (str_contains($msg, 'Unknown database')) $errors[] = 'La base n\'existe pas. Créez-la dans cPanel ou cochez « Créer la base ».';
            else                                            $errors[] = 'Erreur MySQL : ' . $msg;
        }
    }
}

// ---------------------------------------------------------------- étape 3 : super admin + config
if ($step === 3 && empty($_SESSION['db'])) { header('Location: install.php?step=2'); exit; }

if ($step === 3 && $_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    $nom   = trim($_POST['nom'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass  = (string)($_POST['pass'] ?? '');
    $whats = preg_replace('/\D/', '', $_POST['whatsapp'] ?? '');

    if ($nom === '')                                   $errors[] = 'Nom obligatoire.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))    $errors[] = 'E-mail invalide.';
    if (strlen($pass) < 8)                             $errors[] = 'Mot de passe : 8 caractères minimum.';
    if ($pass !== ($_POST['pass2'] ?? ''))             $errors[] = 'Les deux mots de passe ne correspondent pas.';

    if (!$errors) {
        try {
            $db  = $_SESSION['db'];
            $pdo = pdo_connect($db);
            $pdo->prepare("INSERT INTO admins (nom, email, mot_de_passe, role) VALUES (?, ?, ?, 'super_admin')")
                ->execute([$nom, $email, password_hash($pass, PASSWORD_DEFAULT)]);
            if ($whats !== '') {
                $pdo->prepare("UPDATE parametres SET valeur = ? WHERE cle = 'whatsapp_numero'")->execute([$whats]);
            }

            $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $baseUrl = rtrim($scheme . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']), '/\\');

            $config = "<?php\n// Généré par install.php le " . date('Y-m-d H:i') . " — ne pas partager ce fichier.\n"
                . "define('DB_HOST', " . var_export($db['host'], true) . ");\n"
                . "define('DB_PORT', " . var_export($db['port'], true) . ");\n"
                . "define('DB_NAME', " . var_export($db['name'], true) . ");\n"
                . "define('DB_USER', " . var_export($db['user'], true) . ");\n"
                . "define('DB_PASS', " . var_export($db['pass'], true) . ");\n"
                . "define('BASE_URL', " . var_export($baseUrl, true) . ");\n"
                . "define('APP_KEY', " . var_export(bin2hex(random_bytes(32)), true) . ");\n"
                . "define('APP_ENV', 'production');\n";

            if (file_put_contents(CONFIG_FILE, $config, LOCK_EX) === false) throw new RuntimeException('Impossible d\'écrire includes/config.php');
            @chmod(CONFIG_FILE, 0640);
            file_put_contents(LOCK_FILE, date('c'));
            if (!is_file(ROOT . '/includes/.htaccess')) file_put_contents(ROOT . '/includes/.htaccess', "Require all denied\n");

            $_SESSION = [];
            session_destroy();
            $deleted = @unlink(__FILE__);
            header('Location: ' . ($deleted ? 'espace-pro/' : 'install.php?step=4'));
            exit;
        } catch (Throwable $e) {
            $errors[] = $e instanceof PDOException && str_contains($e->getMessage(), 'Duplicate')
                ? 'Un compte avec cet e-mail existe déjà.' : $e->getMessage();
        }
    }
}
$csrf = $_SESSION['csrf'] ?? '';
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Installation — Maison Élégance</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f6f3ee}.card{border:0;border-radius:16px}.step{width:34px;height:34px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#e5ded3;font-weight:600}.step.on{background:#111;color:#fff}</style>
</head>
<body>
<div class="container py-5" style="max-width:620px">
  <h1 class="h3 text-center mb-4">Installation du site</h1>
  <div class="d-flex justify-content-center gap-3 mb-4">
    <?php foreach ([1 => 'Serveur', 2 => 'Base', 3 => 'Compte'] as $n => $lbl): ?>
      <div class="text-center small"><span class="step <?= $step >= $n ? 'on' : '' ?>"><?= $n ?></span><div><?= $lbl ?></div></div>
    <?php endforeach; ?>
  </div>

  <div class="card shadow-sm"><div class="card-body p-4">
  <?php foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>

  <?php if ($step === 1): ?>
    <h2 class="h5 mb-3">Vérification du serveur</h2>
    <ul class="list-group mb-4">
      <?php foreach ($checks as $label => $ok): ?>
        <li class="list-group-item d-flex justify-content-between"><?= h($label) ?>
          <span class="badge <?= $ok ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $ok ? 'OK' : 'Manquant' ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($allOk): ?>
      <a href="install.php?step=2" class="btn btn-dark w-100 py-2">Continuer</a>
    <?php else: ?>
      <div class="alert alert-warning mb-0">Corrigez les points en rouge (cPanel › Sélecteur de version PHP / permissions), puis rechargez.</div>
    <?php endif; ?>

  <?php elseif ($step === 2): ?>
    <h2 class="h5 mb-1">Base de données</h2>
    <p class="text-secondary small mb-3">Sur cPanel : créez d'abord la base et l'utilisateur dans « Bases de données MySQL ». En local (XAMPP) : utilisateur <code>root</code>, mot de passe vide, et cochez « Créer la base ».</p>
    <form method="post" action="install.php?step=2">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <div class="row g-3">
        <div class="col-8"><label class="form-label" for="host">Serveur</label><input class="form-control" id="host" name="host" value="<?= h($_POST['host'] ?? 'localhost') ?>" required></div>
        <div class="col-4"><label class="form-label" for="port">Port</label><input class="form-control" id="port" name="port" type="number" value="<?= h($_POST['port'] ?? '3306') ?>" required></div>
        <div class="col-12"><label class="form-label" for="name">Nom de la base</label><input class="form-control" id="name" name="name" value="<?= h($_POST['name'] ?? '') ?>" placeholder="ex. moncompte_boutique" required></div>
        <div class="col-12"><label class="form-label" for="user">Utilisateur MySQL</label><input class="form-control" id="user" name="user" value="<?= h($_POST['user'] ?? '') ?>" autocomplete="off" required></div>
        <div class="col-12"><label class="form-label" for="pass">Mot de passe MySQL</label><input class="form-control" id="pass" name="pass" type="password" autocomplete="new-password"></div>
        <div class="col-12 form-check ms-1"><input class="form-check-input" type="checkbox" id="create_db" name="create_db" value="1" <?= !empty($_POST['create_db']) ? 'checked' : '' ?>><label class="form-check-label" for="create_db">Créer la base si elle n'existe pas (en local)</label></div>
      </div>
      <button class="btn btn-dark w-100 py-2 mt-4">Installer les tables</button>
    </form>

  <?php elseif ($step === 3): ?>
    <div class="alert alert-success">Base installée : tables, couleurs, tailles et paramètres créés.</div>
    <h2 class="h5 mb-3">Compte super admin (la propriétaire)</h2>
    <form method="post" action="install.php?step=3">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <div class="mb-3"><label class="form-label" for="nom">Nom</label><input class="form-control" id="nom" name="nom" value="<?= h($_POST['nom'] ?? '') ?>" required></div>
      <div class="mb-3"><label class="form-label" for="email">E-mail (sert à la connexion et au mot de passe oublié)</label><input class="form-control" id="email" name="email" type="email" value="<?= h($_POST['email'] ?? '') ?>" required></div>
      <div class="mb-3"><label class="form-label" for="p1">Mot de passe (8 caractères minimum)</label><input class="form-control" id="p1" name="pass" type="password" minlength="8" autocomplete="new-password" required></div>
      <div class="mb-3"><label class="form-label" for="p2">Confirmer le mot de passe</label><input class="form-control" id="p2" name="pass2" type="password" minlength="8" autocomplete="new-password" required></div>
      <div class="mb-3"><label class="form-label" for="wa">Numéro WhatsApp de la boutique (facultatif)</label><input class="form-control" id="wa" name="whatsapp" value="<?= h($_POST['whatsapp'] ?? '') ?>" placeholder="2376XXXXXXXX"></div>
      <button class="btn btn-dark w-100 py-2">Terminer l'installation</button>
    </form>

  <?php else: ?>
    <div class="alert alert-success">Installation terminée.</div>
    <div class="alert alert-warning">Le serveur n'a pas pu effacer <code>install.php</code> : supprimez-le dans le Gestionnaire de fichiers. Il est de toute façon verrouillé.</div>
    <a href="espace-pro/" class="btn btn-dark w-100 py-2">Aller à l'espace pro</a>
  <?php endif; ?>
  </div></div>
</div>
</body>
</html>
