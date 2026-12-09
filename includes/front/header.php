<?php
/**
 * En-tête du site public.
 * Variables facultatives : $pageTitle, $metaDescription, $ogImage, $canonical, $bodyClass, $noFloatingWa, $jsonLd
 */
$shop     = setting('nom_boutique', 'Boutique');
$title    = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' · ' . $shop : $shop;
$desc     = $metaDescription ?? setting('meta_description', '');
$tree     = nav_tree();
$nbPanier = panier_nombre();
$nbFav    = count(favoris_ids());
$wa       = setting('whatsapp_numero');
$current  = basename($_SERVER['SCRIPT_NAME']);
$or       = setting('couleur_principale', '#B8860B');
$promo    = setting('couleur_promo', '#D0021B');
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title) ?></title>
<?php if ($desc): ?><meta name="description" content="<?= h(mb_substr(strip_tags($desc), 0, 160)) ?>"><?php endif; ?>
<?php if (!empty($robots)): ?><meta name="robots" content="<?= h($robots) ?>"><?php endif; ?>
<?php if (!empty($canonical)): ?><link rel="canonical" href="<?= h($canonical) ?>"><?php endif; ?>
<meta property="og:site_name" content="<?= h($shop) ?>">
<meta property="og:title" content="<?= h($pageTitle ?? $shop) ?>">
<?php if ($desc): ?><meta property="og:description" content="<?= h(mb_substr(strip_tags($desc), 0, 200)) ?>"><?php endif; ?>
<meta property="og:image" content="<?= h($ogImage ?? url(setting('logo_badge', ''))) ?>">
<meta property="og:type" content="website">
<meta name="theme-color" content="<?= h(setting('pwa_couleur') ?: '#111111') ?>">
<?php if (setting('pwa_actif', '1') === '1'): ?>
<link rel="manifest" href="<?= h(url('manifest.php')) ?>">
<link rel="apple-touch-icon" href="<?= h(url('pwa-icon.php?s=180')) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black">
<meta name="apple-mobile-web-app-title" content="<?= h(mb_substr((string)(setting('pwa_nom_court') ?: setting('nom_boutique', '')), 0, 12)) ?>">
<?php endif; ?>
<link rel="icon" href="<?= h(url(setting('favicon', ''))) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= h(asset('assets/css/site.css')) ?>" rel="stylesheet">
<style>:root{--or:<?= h($or) ?>;--promo:<?= h($promo) ?>}</style>
<?php if (!empty($jsonLd)): ?><script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script><?php endif; ?>
</head>
<body class="<?= h($bodyClass ?? '') ?>">
<a class="visually-hidden-focusable skip-link" href="#contenu">Aller au contenu</a>

<?php if (setting('bandeau_actif') === '1' && setting('bandeau_texte')): ?>
  <div class="top-banner" style="background:<?= h(setting('bandeau_couleur', '#111111')) ?>"><?= h(setting('bandeau_texte')) ?></div>
<?php endif; ?>

<header class="site-header">
  <div class="container-xl header-main">
    <button class="icon-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuSite" aria-controls="menuSite" aria-label="Ouvrir le menu">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
    </button>
    <a href="<?= h(url()) ?>" class="brand" aria-label="<?= h($shop) ?> — accueil">
      <img src="<?= h(url(setting('logo_clair', ''))) ?>" alt="<?= h($shop) ?>" width="64" height="64">
    </a>
    <form class="header-search d-none d-lg-flex" action="<?= h(url('recherche.php')) ?>" method="get" role="search">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      <label class="visually-hidden" for="q-desk">Rechercher</label>
      <input id="q-desk" type="search" name="q" placeholder="Que recherchez-vous ?" value="<?= h($_GET['q'] ?? '') ?>" autocomplete="off">
    </form>
    <nav class="header-icons" aria-label="Raccourcis">
      <a href="<?= h(url('favoris.php')) ?>" class="icon-btn<?= empty($noBottomNav) ? ' d-none d-lg-inline-flex' : '' ?>" aria-label="Mes favoris">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
        <span class="count-badge" data-fav-count<?= $nbFav ? '' : ' hidden' ?>><?= $nbFav ?></span>
      </a>
      <a href="<?= h(url('panier.php')) ?>" class="icon-btn<?= empty($noBottomNav) ? ' d-none d-lg-inline-flex' : '' ?>" aria-label="Mon panier (<?= $nbPanier ?> article<?= $nbPanier > 1 ? 's' : '' ?>)">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8a3 3 0 0 1 6 0"/></svg>
        <?php if ($nbPanier): ?><span class="count-badge"><?= $nbPanier ?></span><?php endif; ?>
      </a>
      <?php if ($wa): ?>
      <a href="<?= h(whatsapp_link()) ?>" class="icon-btn" target="_blank" rel="noopener" aria-label="Nous écrire sur WhatsApp">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/><path d="M9 10c0 3 2 5 5 5l1-1.3-2-1-.8.8c-.9-.4-1.7-1.2-2.1-2.1l.8-.8-1-2L9 10z"/></svg>
      </a>
      <?php endif; ?>
    </nav>
  </div>
  <form class="container-xl header-search-mobile d-lg-none" action="<?= h(url('recherche.php')) ?>" method="get" role="search">
    <div class="header-search">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      <label class="visually-hidden" for="q-mob">Rechercher</label>
      <input id="q-mob" type="search" name="q" placeholder="Que recherchez-vous ?" value="<?= h($_GET['q'] ?? '') ?>" autocomplete="off">
    </div>
  </form>

  <nav class="main-nav d-none d-lg-block" aria-label="Menu principal">
    <div class="container-xl d-flex align-items-center gap-1">
      <?php foreach (menu_liens() as $l):
          $actif = menu_lien_actif($l);
          $cls = 'nav-link-top' . ($actif ? ' active' : '') . ($l['surligne'] ? ' text-promo' : '');
          $target = $l['nouvel_onglet'] ? ' target="_blank" rel="noopener"' : ''; ?>
        <?php if ($l['type'] === 'catalogue'): ?>
          <div class="nav-item-mega">
            <a href="<?= h(menu_lien_url($l)) ?>" class="<?= $cls ?>"<?= $actif ? ' aria-current="page"' : '' ?>><?= h($l['libelle']) ?>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>
            <div class="mega">
              <div class="container-xl py-4">
                <div class="mega-wrap">
                <div class="mega-grid">
                  <?php foreach ($tree as $u): ?>
                    <div class="mega-col">
                      <a href="<?= h(categorie_url($u)) ?>" class="mega-head">
                        <?php if ($u['image']): ?><img src="<?= h(url($u['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
                        <span><?= h(nom_affiche($u['nom'])) ?></span>
                      </a>
                      <?php if ($u['enfants']): ?>
                        <ul>
                          <?php foreach ($u['enfants'] as $e): ?><li><a href="<?= h(categorie_url($e)) ?>"><?= h(nom_affiche($e['nom'])) ?></a></li><?php endforeach; ?>
                          <li><a href="<?= h(categorie_url($u)) ?>" class="mega-all">Tout voir</a></li>
                        </ul>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                  <div class="mega-side">
                    <a href="<?= h(url('catalogue.php?vue=nouveautes')) ?>" class="mega-pill">Nouveautés</a>
                    <a href="<?= h(url('catalogue.php?vue=promos')) ?>" class="mega-pill promo">Promos</a>
                    <a href="<?= h(url('catalogue.php')) ?>" class="btn btn-dark rounded-pill mt-2">Tout le catalogue</a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        <?php elseif ($l['type'] === 'aide'): ?>
          <div class="nav-item-drop">
            <a href="<?= h(menu_lien_url($l)) ?>" class="<?= $cls ?>"<?= $actif ? ' aria-current="page"' : '' ?>><?= h($l['libelle']) ?>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>
            <div class="drop">
              <a href="<?= h(url('page.php?p=comment-commander')) ?>"><?= picto('panier', 20) ?><span><strong>Comment commander ?</strong><small>Les 4 étapes, du panier à WhatsApp</small></span></a>
              <a href="<?= h(url('page.php?p=livraison')) ?>"><?= picto('camion', 20) ?><span><strong>Livraison et paiement</strong><small>Zones, tarifs et moyens de paiement</small></span></a>
              <?php if ($wa): ?><a href="<?= h(whatsapp_link('Bonjour, j\'ai une question.')) ?>" target="_blank" rel="noopener"><?= picto('whatsapp', 20) ?><span><strong>Nous écrire</strong><small>Réponse rapide sur WhatsApp</small></span></a><?php endif; ?>
            </div>
          </div>
        <?php else: ?>
          <a href="<?= h(menu_lien_url($l)) ?>" class="<?= $cls ?>"<?= $target ?><?= $actif ? ' aria-current="page"' : '' ?>><?= h($l['libelle']) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
      <a href="<?= h(admin_url()) ?>" class="nav-link-top ms-auto nav-pro">Espace pro</a>
    </div>
  </nav>
</header>

<!-- Menu latéral (téléphone et tablette) -->
<div class="offcanvas offcanvas-start menu-offcanvas" tabindex="-1" id="menuSite" aria-labelledby="menuSiteLabel">
  <div class="offcanvas-header">
    <img src="<?= h(url(setting('logo_clair', ''))) ?>" alt="" width="48" height="48">
    <h2 class="offcanvas-title h5 ms-2 me-auto" id="menuSiteLabel">Menu</h2>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fermer"></button>
  </div>
  <div class="offcanvas-body">
    <div class="menu-list">
      <?php foreach (menu_liens() as $i => $l): $target = $l['nouvel_onglet'] ? ' target="_blank" rel="noopener"' : ''; ?>
        <?php if ($l['type'] === 'catalogue' && $tree): ?>
          <button class="menu-row" type="button" data-bs-toggle="collapse" data-bs-target="#mCat" aria-expanded="<?= menu_lien_actif($l) ? 'true' : 'false' ?>" aria-controls="mCat">
            <span class="flex-grow-1 text-start"><?= h($l['libelle']) ?></span>
            <svg class="chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
          </button>
          <div class="collapse<?= menu_lien_actif($l) ? ' show' : '' ?>" id="mCat">
            <div class="menu-cat">
              <?php foreach ($tree as $k => $u): ?>
                <?php if ($u['enfants']): ?>
                  <button class="menu-row sub" type="button" data-bs-toggle="collapse" data-bs-target="#mu<?= $k ?>" aria-expanded="false" aria-controls="mu<?= $k ?>">
                    <?php if ($u['image']): ?><img src="<?= h(url($u['image'])) ?>" alt="" loading="lazy"><?php else: ?><span class="menu-row-ph"><?= h(mb_substr($u['nom'], 0, 1)) ?></span><?php endif; ?>
                    <span class="flex-grow-1 text-start"><?= h(nom_affiche($u['nom'])) ?></span>
                    <svg class="chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                  </button>
                  <div class="collapse" id="mu<?= $k ?>">
                    <div class="menu-sub">
                      <a href="<?= h(categorie_url($u)) ?>" class="fw-semibold">Tout l'univers <?= h(nom_affiche($u['nom'])) ?></a>
                      <?php foreach ($u['enfants'] as $e): ?><a href="<?= h(categorie_url($e)) ?>"><?= h(nom_affiche($e['nom'])) ?></a><?php endforeach; ?>
                    </div>
                  </div>
                <?php else: ?>
                  <a class="menu-row sub" href="<?= h(categorie_url($u)) ?>">
                    <?php if ($u['image']): ?><img src="<?= h(url($u['image'])) ?>" alt="" loading="lazy"><?php else: ?><span class="menu-row-ph"><?= h(mb_substr($u['nom'], 0, 1)) ?></span><?php endif; ?>
                    <span class="flex-grow-1"><?= h(nom_affiche($u['nom'])) ?></span>
                  </a>
                <?php endif; ?>
              <?php endforeach; ?>
              <a class="menu-row sub plain" href="<?= h(url('catalogue.php?vue=nouveautes')) ?>">Nouveautés</a>
              <a class="menu-row sub plain" href="<?= h(url('catalogue.php')) ?>">Tout le catalogue</a>
            </div>
          </div>
        <?php elseif ($l['type'] === 'aide'): ?>
          <button class="menu-row" type="button" data-bs-toggle="collapse" data-bs-target="#mAide" aria-expanded="false" aria-controls="mAide">
            <span class="flex-grow-1 text-start"><?= h($l['libelle']) ?></span>
            <svg class="chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
          </button>
          <div class="collapse" id="mAide"><div class="menu-sub" style="padding-left:16px">
            <a href="<?= h(url('page.php?p=comment-commander')) ?>">Comment commander ?</a>
            <a href="<?= h(url('page.php?p=livraison')) ?>">Livraison et paiement</a>
            <?php if ($wa): ?><a href="<?= h(whatsapp_link()) ?>" target="_blank" rel="noopener">Nous écrire sur WhatsApp</a><?php endif; ?>
          </div></div>
        <?php else: ?>
          <a class="menu-row<?= $l['surligne'] ? ' text-promo' : '' ?>" href="<?= h(menu_lien_url($l)) ?>"<?= $target ?>><span class="flex-grow-1"><?= h($l['libelle']) ?></span>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <?php $aAide = (bool)array_filter(menu_liens(), fn($x) => $x['type'] === 'aide'); ?>
    <p class="menu-section"><?= $aAide ? 'Autres' : 'Aide' ?></p>
    <div class="menu-list">
      <?php if (!$aAide): ?>
        <a class="menu-row plain" href="<?= h(url('page.php?p=comment-commander')) ?>">Comment commander ?</a>
        <a class="menu-row plain" href="<?= h(url('page.php?p=livraison')) ?>">Livraison et paiement</a>
        <?php if ($wa): ?><a class="menu-row plain" href="<?= h(whatsapp_link()) ?>" target="_blank" rel="noopener">Nous écrire sur WhatsApp</a><?php endif; ?>
      <?php endif; ?>
      <a class="menu-row plain" href="<?= h(admin_url()) ?>">Espace pro</a>
    </div>
  </div>
</div>

<main id="contenu">
