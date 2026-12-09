<?php
declare(strict_types=1);

const SESSION_INACTIVITE = 7200;   // déconnexion après 2 h sans activité

/** Admin connecté (relu en base à chaque requête : un compte désactivé est éjecté). */
function current_admin(): ?array
{
    static $admin = false;
    if ($admin !== false) return $admin;

    $admin = null;
    if (empty($_SESSION['admin_id'])) return null;

    if (time() - ($_SESSION['admin_last'] ?? 0) > SESSION_INACTIVITE
        || ($_SESSION['admin_ua'] ?? '') !== hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '')) {
        admin_logout();
        return null;
    }
    try {
        $row = q('SELECT id, nom, email, role, actif, doit_changer_mdp FROM admins WHERE id = ?', [$_SESSION['admin_id']])->fetch();
    } catch (PDOException $e) {   // base pas encore mise à jour
        $row = q('SELECT id, nom, email, role, actif, 0 AS doit_changer_mdp FROM admins WHERE id = ?', [$_SESSION['admin_id']])->fetch();
    }
    if (!$row || !$row['actif']) {
        admin_logout();
        return null;
    }
    $_SESSION['admin_last'] = time();
    return $admin = $row;
}

function is_super_admin(): bool
{
    return (current_admin()['role'] ?? '') === 'super_admin';
}

/** Le super admin a tous les droits ; un employé seulement ceux qui lui sont cochés. */
function can(string $permission): bool
{
    static $perms = null;
    $admin = current_admin();
    if (!$admin) return false;
    if ($admin['role'] === 'super_admin') return true;
    if ($perms === null) {
        $perms = q('SELECT permission FROM admin_permissions WHERE admin_id = ?', [$admin['id']])->fetchAll(PDO::FETCH_COLUMN);
    }
    return in_array($permission, $perms, true);
}

function require_login(): array
{
    $admin = current_admin();
    if (!$admin) {
        $back = $_SERVER['REQUEST_URI'] ?? '';
        redirect(admin_url('connexion.php') . ($back ? '?r=' . urlencode($back) : ''));
    }
    // mot de passe provisoire : obligation de le changer avant toute autre action
    if (!empty($admin['doit_changer_mdp']) && !in_array(basename($_SERVER['SCRIPT_NAME']), ['mon-compte.php', 'deconnexion.php'], true)) {
        flash('warning', 'Pour votre sécurité, choisissez votre propre mot de passe avant de continuer.');
        redirect(admin_url('mon-compte.php'));
    }
    return $admin;
}

function forbidden(): never
{
    http_response_code(403);
    $pageTitle = 'Accès refusé';
    require ROOT_PATH . '/espace-pro/inc/layout-top.php';
    echo '<div class="alert alert-warning">Vous n\'avez pas le droit d\'accéder à cette page. '
       . 'Demandez à l\'administratrice principale de vous l\'attribuer.</div>';
    require ROOT_PATH . '/espace-pro/inc/layout-bottom.php';
    exit;
}

function require_permission(string $permission): void
{
    require_login();
    if (!can($permission)) forbidden();
}

function require_super_admin(): void
{
    require_login();
    if (!is_super_admin()) forbidden();
}

// ------------------------------------------------------------------ connexion
/** Minutes restantes de blocage pour cet e-mail ou cette IP (0 = pas bloqué). */
function login_lock_minutes(string $email): int
{
    $max = setting_int('tentatives_max', 5);
    $min = setting_int('blocage_minutes', 15);
    $row = q('SELECT COUNT(*) n, MAX(created_at) dernier FROM tentatives_connexion
              WHERE reussie = 0 AND created_at > NOW() - INTERVAL ? MINUTE AND (email = ? OR ip = ?)',
             [$min, $email, client_ip()])->fetch();
    if ((int)$row['n'] < $max) return 0;
    $reste = $min * 60 - (time() - strtotime($row['dernier']));
    return max(1, (int)ceil($reste / 60));
}

/**
 * Tente la connexion. Retourne null si OK, sinon le message d'erreur à afficher.
 */
function admin_login(string $email, string $password): ?string
{
    $email = mb_strtolower(trim($email));
    if ($lock = login_lock_minutes($email)) {
        return "Trop de tentatives. Réessayez dans $lock minute" . ($lock > 1 ? 's' : '') . '.';
    }

    $admin = q('SELECT id, mot_de_passe, actif FROM admins WHERE email = ?', [$email])->fetch();
    // password_verify même si le compte n'existe pas : temps de réponse identique
    $hash = $admin['mot_de_passe'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    $ok = password_verify($password, $hash) && $admin && $admin['actif'];

    q('INSERT INTO tentatives_connexion (email, ip, reussie, user_agent) VALUES (?, ?, ?, ?)',
      [$email, client_ip(), $ok ? 1 : 0, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);

    if (!$ok) {
        if ($admin && !$admin['actif']) return 'Ce compte est désactivé.';
        return 'E-mail ou mot de passe incorrect.';
    }

    if (password_needs_rehash($admin['mot_de_passe'], PASSWORD_DEFAULT)) {
        q('UPDATE admins SET mot_de_passe = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['admin_id']   = (int)$admin['id'];
    $_SESSION['admin_last'] = time();
    $_SESSION['admin_ua']   = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    unset($_SESSION['_csrf']);

    q('UPDATE admins SET derniere_connexion = NOW() WHERE id = ?', [$admin['id']]);
    journal('connexion', 'admin', (int)$admin['id']);
    return null;
}

function admin_logout(): void
{
    unset($_SESSION['admin_id'], $_SESSION['admin_last'], $_SESSION['admin_ua'], $_SESSION['_csrf']);
    session_regenerate_id(true);
}

// ------------------------------------------------------------------ mot de passe oublié
/** Envoie le lien de réinitialisation (toujours silencieux : on ne révèle pas si l'e-mail existe). */
function password_reset_request(string $email): void
{
    $email = mb_strtolower(trim($email));
    // seule l'administratrice principale réinitialise par e-mail ; les employés passent par elle
    $admin = q("SELECT id, nom FROM admins WHERE email = ? AND actif = 1 AND role = 'super_admin'", [$email])->fetch();
    if (!$admin) return;

    // anti-abus : 3 demandes max par heure et par compte
    $n = q('SELECT COUNT(*) FROM reinitialisations_mdp WHERE admin_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$admin['id']])->fetchColumn();
    if ($n >= 3) return;

    $token = bin2hex(random_bytes(32));
    q('INSERT INTO reinitialisations_mdp (admin_id, token_hash, expire_le) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)',
      [$admin['id'], hash('sha256', $token)]);

    $link = admin_url('reinitialiser-mot-de-passe.php?token=' . $token);
    $shop = h(setting('nom_boutique', 'la boutique'));
    send_mail($email, 'Réinitialisation de votre mot de passe', "
        <p>Bonjour " . h($admin['nom']) . ",</p>
        <p>Une demande de nouveau mot de passe a été faite pour l'espace pro de $shop.</p>
        <p><a href=\"$link\" style=\"display:inline-block;background:#111;color:#fff;padding:12px 22px;text-decoration:none;border-radius:6px\">Choisir un nouveau mot de passe</a></p>
        <p>Ce lien est valable 1 heure. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre mot de passe actuel reste valable.</p>
        <p style=\"color:#888;font-size:12px\">Lien : $link</p>");
}

/** Retourne la ligne de réinitialisation valide pour ce token, ou null. */
function password_reset_find(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $row = q("SELECT r.id, r.admin_id FROM reinitialisations_mdp r JOIN admins a ON a.id = r.admin_id
              WHERE r.token_hash = ? AND r.utilise = 0 AND r.expire_le > NOW() AND a.actif = 1 AND a.role = 'super_admin'",
             [hash('sha256', $token)])->fetch();
    return $row ?: null;
}

function password_reset_apply(array $reset, string $newPassword): void
{
    db()->beginTransaction();
    q('UPDATE admins SET mot_de_passe = ? WHERE id = ?', [password_hash($newPassword, PASSWORD_DEFAULT), $reset['admin_id']]);
    q('UPDATE reinitialisations_mdp SET utilise = 1 WHERE admin_id = ?', [$reset['admin_id']]);  // invalide tous les liens
    db()->commit();
    q('INSERT INTO journal_activite (admin_id, action, entite, entite_id, ip) VALUES (?, ?, ?, ?, ?)',
      [$reset['admin_id'], 'reinitialiser_mdp', 'admin', $reset['admin_id'], client_ip()]);
}

/** Règle commune de mot de passe. Retourne un message d'erreur ou null. */
function password_policy(string $pass, string $confirm): ?string
{
    if (strlen($pass) < 8) return 'Le mot de passe doit contenir au moins 8 caractères.';
    if (!preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) return 'Le mot de passe doit contenir au moins une lettre et un chiffre.';
    if ($pass !== $confirm) return 'Les deux mots de passe ne correspondent pas.';
    return null;
}
