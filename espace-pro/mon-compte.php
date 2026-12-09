<?php
require __DIR__ . '/inc/boot.php';
$admin = require_login();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'profil') {
        $nom   = trim((string)($_POST['nom'] ?? ''));
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        if ($nom === '') $errors[] = 'Le nom est obligatoire.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Adresse e-mail invalide.';
        elseif (q('SELECT 1 FROM admins WHERE email = ? AND id <> ?', [$email, $admin['id']])->fetchColumn()) $errors[] = 'Cette adresse est déjà utilisée par un autre compte.';
        if (!$errors) {
            q('UPDATE admins SET nom = ?, email = ? WHERE id = ?', [$nom, $email, $admin['id']]);
            journal('modifier', 'admin', (int)$admin['id'], ['nom' => $nom, 'email' => $email]);
            flash('success', 'Profil mis à jour.');
            redirect(admin_url('mon-compte.php'));
        }
    }

    if ($action === 'mdp') {
        $hash = q('SELECT mot_de_passe FROM admins WHERE id = ?', [$admin['id']])->fetchColumn();
        if (!password_verify((string)($_POST['actuel'] ?? ''), $hash)) {
            $errors[] = 'Le mot de passe actuel est incorrect.';
        } elseif ($e = password_policy((string)($_POST['nouveau'] ?? ''), (string)($_POST['confirmation'] ?? ''))) {
            $errors[] = $e;
        } else {
            q('UPDATE admins SET mot_de_passe = ?, doit_changer_mdp = 0 WHERE id = ?', [password_hash($_POST['nouveau'], PASSWORD_DEFAULT), $admin['id']]);
            session_regenerate_id(true);
            journal('modifier_mdp', 'admin', (int)$admin['id']);
            flash('success', 'Mot de passe modifié.');
            redirect(admin_url(!empty($admin['doit_changer_mdp']) ? 'index.php' : 'mon-compte.php'));
        }
    }
}

$connexions = q('SELECT ip, reussie, user_agent, created_at FROM tentatives_connexion WHERE email = ? ORDER BY id DESC LIMIT 10', [$admin['email']])->fetchAll();

$pageTitle = 'Mon compte';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>
<?php if (!empty($admin['doit_changer_mdp'])): ?>
  <div class="alert alert-warning"><strong>Mot de passe provisoire.</strong> Choisissez votre propre mot de passe ci-dessous (le « mot de passe actuel » est celui que l'administratrice vous a donné). L'accès au reste de l'espace pro sera ensuite débloqué.</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-6">
    <section class="panel">
      <h2 class="panel-title">Mes informations</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="profil">
        <div class="mb-3"><label class="form-label" for="nom">Nom</label><input class="form-control" id="nom" name="nom" value="<?= h($_POST['nom'] ?? $admin['nom']) ?>" required></div>
        <div class="mb-3"><label class="form-label" for="email">E-mail de connexion</label><input class="form-control" type="email" id="email" name="email" value="<?= h($_POST['email'] ?? $admin['email']) ?>" required></div>
        <button class="btn btn-dark">Enregistrer</button>
      </form>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="panel">
      <h2 class="panel-title">Changer mon mot de passe</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="mdp">
        <div class="mb-3"><label class="form-label" for="actuel">Mot de passe actuel</label><input class="form-control" type="password" id="actuel" name="actuel" autocomplete="current-password" required></div>
        <div class="mb-3"><label class="form-label" for="nouveau">Nouveau mot de passe</label><input class="form-control" type="password" id="nouveau" name="nouveau" minlength="8" autocomplete="new-password" required>
          <div class="form-text">8 caractères minimum, avec au moins une lettre et un chiffre.</div></div>
        <div class="mb-3"><label class="form-label" for="confirmation">Confirmer</label><input class="form-control" type="password" id="confirmation" name="confirmation" minlength="8" autocomplete="new-password" required></div>
        <button class="btn btn-dark">Modifier le mot de passe</button>
      </form>
    </section>
  </div>
  <div class="col-12">
    <section class="panel">
      <h2 class="panel-title">Mes dernières connexions</h2>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>Date</th><th>Résultat</th><th>Adresse IP</th><th class="d-none d-md-table-cell">Appareil</th></tr></thead>
          <tbody>
          <?php foreach ($connexions as $c): ?>
            <tr>
              <td class="text-nowrap"><?= h(date('d/m/Y H:i', strtotime($c['created_at']))) ?></td>
              <td><span class="badge text-bg-<?= $c['reussie'] ? 'success' : 'danger' ?>"><?= $c['reussie'] ? 'Réussie' : 'Échouée' ?></span></td>
              <td><?= h($c['ip']) ?></td>
              <td class="d-none d-md-table-cell small text-secondary text-truncate" style="max-width:360px"><?= h($c['user_agent']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="small text-secondary mt-3 mb-0">Une connexion que vous ne reconnaissez pas ? Changez immédiatement votre mot de passe.</p>
    </section>
  </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php';
