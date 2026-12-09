<?php
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/auth-layout.php';

if (current_admin()) redirect(admin_url());

$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) password_reset_request($email);
    $sent = true;   // même message dans tous les cas : on ne révèle pas quels e-mails existent
}

auth_page_start('Mot de passe oublié');
if ($sent): ?>
  <div class="alert alert-success">Si cette adresse correspond au compte de l'administratrice, un lien de réinitialisation vient d'être envoyé. Il est valable 1 heure.</div>
  <p class="small text-secondary">Employé(e) : aucun e-mail n'est envoyé, c'est l'administratrice qui réinitialise votre mot de passe.</p>
  <p class="small text-secondary">Pensez à vérifier le dossier « Spam » ou « Courrier indésirable ».</p>
  <a href="<?= h(admin_url('connexion.php')) ?>" class="btn btn-dark w-100">Retour à la connexion</a>
<?php else: ?>
  <p class="text-secondary">Saisissez l'adresse e-mail de votre compte : vous recevrez un lien pour choisir un nouveau mot de passe.</p>
  <div class="alert alert-light border small">Vous êtes <strong>employé(e)</strong> ? Demandez à l'administratrice de réinitialiser votre mot de passe depuis l'espace pro.</div>
  <form method="post">
    <?= csrf_field() ?>
    <div class="mb-4">
      <label class="form-label" for="email">Adresse e-mail</label>
      <input class="form-control form-control-lg" type="email" id="email" name="email" autocomplete="username" required autofocus>
    </div>
    <button class="btn btn-dark btn-lg w-100 mb-3">Envoyer le lien</button>
    <a href="<?= h(admin_url('connexion.php')) ?>" class="d-block text-center small">Retour à la connexion</a>
  </form>
<?php endif;
auth_page_end();
