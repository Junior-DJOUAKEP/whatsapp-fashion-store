<?php
require __DIR__ . '/includes/front/boot.php';

$nb = max(4, min(16, setting_int('accueil_nb_articles', 8)));
$bannieres = q('SELECT * FROM bannieres WHERE actif = 1 AND (date_debut IS NULL OR date_debut <= NOW()) AND (date_fin IS NULL OR date_fin >= NOW()) ORDER BY ordre, id')->fetchAll();
$sections = [
    ['titre' => setting('accueil_titre_nouveautes', 'Nouveautés'), 'f' => ['nouveau' => true], 'tri' => 'nouveautes', 'lien' => url('catalogue.php?vue=nouveautes')],
    ['titre' => setting('accueil_titre_promos', 'En solde'), 'f' => ['promo' => true], 'tri' => 'remise', 'lien' => url('catalogue.php?vue=promos')],
    ['titre' => setting('accueil_titre_selection', 'Notre sélection'), 'f' => ['en_avant' => true], 'tri' => 'nouveautes', 'lien' => null],
];
foreach ($sections as &$s) $s['items'] = produits_liste($s['f'], $s['tri'], 1, $nb)['items'];
unset($s);
$aucun = !array_filter(array_column($sections, 'items'));
$derniers = $aucun ? [] : null;
if ($aucun) $derniers = produits_liste([], 'nouveautes', 1, $nb)['items'];
$pop = q('SELECT libelle, terme FROM recherches_populaires WHERE actif = 1 ORDER BY ordre, id LIMIT 12')->fetchAll();
$tree = nav_tree();

$pageTitle = '';
$canonical = url();
$jsonLd = ['@context' => 'https://schema.org', '@type' => 'ClothingStore', 'name' => setting('nom_boutique'), 'url' => url(),
           'logo' => url(setting('logo_badge', '')), 'telephone' => setting('telephone') ?: null, 'address' => setting('adresse') ?: null];
require INC_PATH . '/front/header.php';
?>

<?php if ($bannieres): ?>
<section id="hero" class="carousel slide hero-carousel" data-bs-ride="carousel" data-bs-interval="5500" aria-label="À la une">
  <?php if (count($bannieres) > 1): ?>
  <div class="carousel-indicators">
    <?php foreach ($bannieres as $i => $b): ?><button type="button" data-bs-target="#hero" data-bs-slide-to="<?= $i ?>"<?= $i === 0 ? ' class="active" aria-current="true"' : '' ?> aria-label="Bannière <?= $i + 1 ?>"></button><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="carousel-inner">
    <?php foreach ($bannieres as $i => $b): ?>
      <div class="carousel-item<?= $i === 0 ? ' active' : '' ?>">
        <picture>
          <?php if ($b['image_mobile']): ?><source media="(max-width: 767px)" srcset="<?= h(url($b['image_mobile'])) ?>"><?php endif; ?>
          <img src="<?= h(url($b['image'])) ?>" alt="<?= h($b['titre'] ?? '') ?>" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>>
        </picture>
        <?php if ($b['titre'] || $b['sous_titre'] || ($b['bouton_texte'] && $b['lien']) || !empty($b['compte_rebours'])): ?>
        <div class="hero-caption">
          <div class="container-xl">
            <?php if ($b['titre']): ?><h2><?= h($b['titre']) ?></h2><?php endif; ?>
            <?php if ($b['sous_titre']): ?><p><?= h($b['sous_titre']) ?></p><?php endif; ?>
            <?php if (!empty($b['compte_rebours']) && $b['date_fin']): ?><div class="hero-countdown" data-countdown="<?= max(0, strtotime($b['date_fin']) - time()) ?>"><span>⚡ Se termine dans</span> <span data-cd-out>…</span></div><?php endif; ?>
            <?php if ($b['bouton_texte'] && $b['lien']): ?><a href="<?= h($b['lien']) ?>" class="btn btn-light rounded-pill px-4"><?= h($b['bouton_texte']) ?></a><?php endif; ?>
          </div>
        </div>
        <?php elseif ($b['lien']): ?><a href="<?= h($b['lien']) ?>" class="stretched-link" aria-label="Voir"></a><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (count($bannieres) > 1): ?>
    <button class="carousel-control-prev" type="button" data-bs-target="#hero" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Précédente</span></button>
    <button class="carousel-control-next" type="button" data-bs-target="#hero" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Suivante</span></button>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="hero-default">
  <div class="container-xl text-center">
    <img src="<?= h(url(setting('logo_sombre', ''))) ?>" alt="<?= h(setting('nom_boutique')) ?>" width="150" height="150">
    <h1><?= h(setting('accueil_hero_titre', 'Mode, élégance et style')) ?></h1>
    <p><?= h(setting('accueil_hero_texte', '')) ?></p>
    <div class="d-flex flex-wrap gap-2 justify-content-center">
      <a href="<?= h(url('catalogue.php?vue=nouveautes')) ?>" class="btn btn-or rounded-pill px-4">Voir les nouveautés</a>
      <a href="<?= h(url('catalogue.php?vue=promos')) ?>" class="btn btn-outline-light rounded-pill px-4">Promos</a>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($tree): ?>
<section class="home-section container-xl">
  <div class="section-head"><h2>Nos univers</h2><a href="<?= h(url('catalogue.php')) ?>" class="see-all">Tout le catalogue</a></div>
  <div class="univers-grid">
    <?php foreach ($tree as $u): ?>
      <a href="<?= h(categorie_url($u)) ?>" class="univers-card">
        <?php if ($u['image']): ?><img src="<?= h(url($u['image'])) ?>" alt="" loading="lazy"><?php else: ?><span class="univers-ph"><?= h(mb_substr($u['nom'], 0, 1)) ?></span><?php endif; ?>
        <span class="univers-name"><?= h(nom_affiche($u['nom'])) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php foreach ($sections as $s): if (!$s['items']) continue; ?>
<section class="home-section container-xl">
  <div class="section-head">
    <h2><?= h($s['titre']) ?></h2>
    <?php if ($s['lien']): ?><a href="<?= h($s['lien']) ?>" class="see-all">Voir tout</a><?php endif; ?>
  </div>
  <?php product_grid($s['items'], 'pgrid pgrid-scroll'); ?>
</section>
<?php endforeach; ?>

<?php if ($derniers): ?>
<section class="home-section container-xl">
  <div class="section-head"><h2>Nos articles</h2><a href="<?= h(url('catalogue.php')) ?>" class="see-all">Voir tout</a></div>
  <?php product_grid($derniers, 'pgrid pgrid-scroll'); ?>
</section>
<?php elseif ($aucun): ?>
<section class="home-section container-xl"><div class="empty-state"><p class="mb-0">Les articles arrivent très bientôt. Suivez-nous sur WhatsApp pour être informé(e) des nouveautés.</p></div></section>
<?php endif; ?>

<?php if ($pop): ?>
<section class="home-section container-xl">
  <div class="section-head"><h2>Recherches populaires</h2></div>
  <div class="chips"><?php foreach ($pop as $r): ?><a class="chip" href="<?= h(url('recherche.php?q=' . rawurlencode($r['terme']))) ?>"><?= h($r['libelle']) ?></a><?php endforeach; ?></div>
</section>
<?php endif; ?>
<?php require INC_PATH . '/front/footer.php';
