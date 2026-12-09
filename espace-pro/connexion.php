<?php
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/auth-layout.php';

if (current_admin()) redirect(admin_url());

/** Redirection après connexion : uniquement vers une page de l'espace pro. */
function safe_return(?string $r): string
{
    $base = parse_url(admin_url(), PHP_URL_PATH);
    if ($r && str_starts_with($r, $base) && !str_contains($r, '//') && !str_contains($r, 'connexion.php')) return $r;
    return admin_url();
}

$error = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? ''));
    $error = admin_login($email, (string)($_POST['password'] ?? ''));
    if ($error === null) redirect(safe_return($_POST['r'] ?? null));
}

auth_page_start('Connexion');
?>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php foreach (flashes() as $f): ?><div class="alert alert-<?= h($f['type']) ?>"><?= h($f['message']) ?></div><?php endforeach; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="r" value="<?= h($_GET['r'] ?? $_POST['r'] ?? '') ?>">
  <div class="mb-3">
    <label class="form-label" for="email">Adresse e-mail</label>
    <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?= h($email) ?>" autocomplete="username" required autofocus>
  </div>
  <div class="mb-2">
    <label class="form-label" for="password">Mot de passe</label>
    <div class="input-group">
      <input class="form-control form-control-lg" type="password" id="password" name="password" autocomplete="current-password" required>
      <button class="btn btn-outline-secondary" type="button" id="togglePwd" aria-label="Afficher le mot de passe" aria-pressed="false">Afficher</button>
    </div>
  </div>
  <div class="text-end mb-4"><a href="<?= h(admin_url('mot-de-passe-oublie.php')) ?>" class="small">Mot de passe oublié ?</a></div>
  <button class="btn btn-dark btn-lg w-100">Se connecter</button>
</form>
<script>
document.getElementById('togglePwd').addEventListener('click', function () {
  var f = document.getElementById('password'), show = f.type === 'password';
  f.type = show ? 'text' : 'password';
  this.textContent = show ? 'Masquer' : 'Afficher';
  this.setAttribute('aria-pressed', show ? 'true' : 'false');
});
</script>
<?php auth_page_end();
