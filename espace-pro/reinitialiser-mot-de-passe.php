<?php
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/auth-layout.php';

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$reset = password_reset_find($token);
$error = null;

if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $p1 = (string)($_POST['password'] ?? '');
    $error = password_policy($p1, (string)($_POST['password2'] ?? ''));
    if ($error === null) {
        password_reset_apply($reset, $p1);
        admin_logout();
        flash('success', 'Mot de passe modifié. Vous pouvez vous connecter.');
        redirect(admin_url('connexion.php'));
    }
}

auth_page_start('Nouveau mot de passe');
if (!$reset): ?>
  <div class="alert alert-warning">Ce lien n'est plus valable (expiré ou déjà utilisé).</div>
  <a href="<?= h(admin_url('mot-de-passe-oublie.php')) ?>" class="btn btn-dark w-100">Demander un nouveau lien</a>
<?php else: ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= h($token) ?>">
    <div class="mb-3">
      <label class="form-label" for="password">Nouveau mot de passe</label>
      <input class="form-control form-control-lg" type="password" id="password" name="password" minlength="8" autocomplete="new-password" required autofocus>
      <div class="form-text">8 caractères minimum, avec au moins une lettre et un chiffre.</div>
    </div>
    <div class="mb-4">
      <label class="form-label" for="password2">Confirmer</label>
      <input class="form-control form-control-lg" type="password" id="password2" name="password2" minlength="8" autocomplete="new-password" required>
    </div>
    <button class="btn btn-dark btn-lg w-100">Enregistrer</button>
  </form>
<?php endif;
auth_page_end();
