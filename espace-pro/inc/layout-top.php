<?php
/** @var string $pageTitle */
require_once __DIR__ . '/icons.php';
$admin   = current_admin();
$menu    = require __DIR__ . '/menu.php';
$current = basename($_SERVER['SCRIPT_NAME']);
$shop    = setting('nom_boutique', 'Boutique');

$visible = function (array $it): bool {
    if ($it['perm'] === null) return true;
    if ($it['perm'] === 'super') return is_super_admin();
    return can($it['perm']);
};
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($pageTitle ?? 'Espace pro') ?> · <?= h($shop) ?></title>
<link rel="icon" href="<?= h(url(setting('favicon', ''))) ?>">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= h(asset('assets/css/admin.css')) ?>" rel="stylesheet">
</head>
<body class="admin">

<?php if ($admin): ?>
<aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="sidebar" aria-label="Menu de l'espace pro">
  <div class="sidebar-head">
    <a href="<?= h(admin_url()) ?>" class="sidebar-brand">
      <img src="<?= h(url(setting('logo_sombre', ''))) ?>" alt="<?= h($shop) ?>" width="44" height="44">
      <span>Espace pro</span>
    </a>
    <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Fermer le menu"></button>
  </div>
  <nav class="sidebar-nav">
    <?php foreach ($menu as $section):
        $items = array_filter($section['items'], $visible);
        if (!$items) continue; ?>
      <p class="sidebar-title"><?= h($section['titre']) ?></p>
      <?php foreach ($items as $it):
          $active = $current === $it['href'] || in_array($current, $it['also'] ?? [], true); ?>
        <?php if ($it['pret']): ?>
          <a href="<?= h(admin_url($it['href'])) ?>" class="sidebar-link<?= $active ? ' active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
            <?= icon($it['icon']) ?><span><?= h($it['label']) ?></span></a>
        <?php else: ?>
          <span class="sidebar-link disabled" aria-disabled="true"><?= icon($it['icon']) ?><span><?= h($it['label']) ?></span><small>à venir</small></span>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-foot">
    <a href="<?= h(url()) ?>" target="_blank" rel="noopener" class="sidebar-link"><?= icon('external') ?><span>Voir le site</span></a>
    <a href="https://wa.me/<?= DEV_WHATSAPP ?>?text=<?= rawurlencode('Bonjour, j\'ai besoin d\'aide sur l\'espace pro du site ' . $shop . '.') ?>" target="_blank" rel="noopener" class="support-box">
      <span class="support-title">Support technique</span>
      <span class="support-name"><?= h(DEV_NOM) ?></span>
      <span class="support-wa"><?= icon('whatsapp', 14) ?> <?= DEV_WHATSAPP_AFFICHE ?></span>
    </a>
  </div>
</aside>
<?php endif; ?>

<div class="admin-main">
  <?php if ($admin): ?>
  <header class="admin-topbar">
    <button class="btn btn-light d-lg-none topbar-burger" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Ouvrir le menu"><?= icon('menu', 20) ?></button>
    <h1 class="topbar-title"><?= h($pageTitle ?? '') ?></h1>
    <div class="dropdown ms-auto">
      <button class="btn btn-light dropdown-toggle topbar-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <span class="avatar"><?= h(mb_strtoupper(mb_substr($admin['nom'], 0, 1))) ?></span>
        <span class="d-none d-sm-inline"><?= h($admin['nom']) ?></span>
      </button>
      <ul class="dropdown-menu dropdown-menu-end shadow-sm">
        <li><span class="dropdown-item-text small text-secondary"><?= $admin['role'] === 'super_admin' ? 'Administratrice principale' : 'Employé(e)' ?></span></li>
        <li><a class="dropdown-item" href="<?= h(admin_url('mon-compte.php')) ?>"><?= icon('user', 16) ?> Mon compte</a></li>
        <li><hr class="dropdown-divider"></li>
        <li>
          <form method="post" action="<?= h(admin_url('deconnexion.php')) ?>"><?= csrf_field() ?>
            <button class="dropdown-item text-danger"><?= icon('logout', 16) ?> Se déconnecter</button>
          </form>
        </li>
      </ul>
    </div>
  </header>
  <?php endif; ?>

  <main class="admin-content">
  <?php foreach (flashes() as $f): ?>
    <div class="alert alert-<?= h($f['type']) ?> alert-dismissible fade show" role="alert">
      <?= h($f['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
    </div>
  <?php endforeach; ?>
