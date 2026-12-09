<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= h(setting('nom_boutique', 'Boutique')) ?> — Bientôt de retour</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#111;color:#f5efe6;font-family:system-ui,sans-serif;text-align:center;padding:24px;box-sizing:border-box}
img{width:180px;height:auto;margin-bottom:24px}h1{font-weight:500;font-size:28px;margin:0 0 12px}p{color:#cfc6b8;margin:0 0 24px}
a{display:inline-block;background:#B8860B;color:#111;padding:12px 24px;border-radius:999px;text-decoration:none;font-weight:600}
</style>
</head>
<body>
<div>
  <img src="<?= h(url(setting('logo_sombre', ''))) ?>" alt="<?= h(setting('nom_boutique', '')) ?>">
  <h1>Nous revenons très vite</h1>
  <p>La boutique en ligne est en cours de mise à jour.</p>
  <?php if ($wa = setting('whatsapp_numero')): ?>
    <a href="https://wa.me/<?= h($wa) ?>">Nous écrire sur WhatsApp</a>
  <?php endif; ?>
</div>
</body>
</html>
