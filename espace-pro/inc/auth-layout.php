<?php
/**
 * Gabarit des pages hors connexion (connexion, mot de passe oublié).
 * Usage : auth_page_start('Titre'); ...contenu... auth_page_end();
 */
function auth_page_start(string $title): void
{
    $shop = setting('nom_boutique', 'Boutique'); ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title) ?> · <?= h($shop) ?></title>
<link rel="icon" href="<?= h(url(setting('favicon', ''))) ?>">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= h(asset('assets/css/admin.css')) ?>" rel="stylesheet">
</head>
<body class="auth-page">
<main class="auth-wrap">
  <div class="auth-brand">
    <img src="<?= h(url(setting('logo_badge', ''))) ?>" alt="<?= h($shop) ?>" width="96" height="96">
    <p>Espace pro</p>
  </div>
  <div class="auth-card">
    <h1 class="h4 mb-4"><?= h($title) ?></h1>
<?php
}

function auth_page_end(): void
{ ?>
  </div>
  <p class="auth-back"><a href="<?= h(url()) ?>">← Retour au site</a></p>
  <p class="auth-credit">Développé par <?= h(DEV_NOM) ?> · <a href="https://wa.me/<?= DEV_WHATSAPP ?>" target="_blank" rel="noopener">WhatsApp <?= DEV_WHATSAPP_AFFICHE ?></a></p>
</main>
</body>
</html>
<?php
}
