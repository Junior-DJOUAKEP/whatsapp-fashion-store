<?php
require __DIR__ . '/includes/front/boot.php';

$vue = (string)($_GET['vue'] ?? '');
$vues = [
    'nouveautes' => ['Nouveautés', ['nouveau' => true], 'Les derniers articles arrivés en boutique.'],
    'promos'     => ['Promos et soldes', ['promo' => true], 'Tous nos articles à prix réduit, pour une durée limitée.'],
    'tout'       => ['Tous les articles', [], null],
];

// ------------------------------------------------------------------ liste d'articles (nouveautés, promos, tout)
if (isset($vues[$vue])) {
    [$titre, $base, $intro] = $vues[$vue];
    $baseQuery = ['vue' => $vue];
    $breadcrumb = [['Catalogue', url('catalogue.php')], [$titre, null]];
    $pageTitle = $titre;
    $canonical = url('catalogue.php?vue=' . $vue);
    $emptyHtml = $vue === 'promos' ? '<p class="mb-3">Pas de soldes en ce moment. Revenez bientôt !</p>' : null;
    require INC_PATH . '/front/listing.php';
    exit;
}

// ------------------------------------------------------------------ page d'accueil du catalogue : tous les univers
$tree = nav_tree();
$compte = [];
foreach ($tree as $u) {
    $ids = array_merge([(int)$u['id']], array_map(fn($e) => (int)$e['id'], $u['enfants']));
    $compte[$u['id']] = produits_liste(['categories' => $ids], 'nouveautes', 1, 1)['total'];
}
$nbNouv = produits_liste(['nouveau' => true], 'nouveautes', 1, 1)['total'];
$nbPromo = produits_liste(['promo' => true], 'nouveautes', 1, 1)['total'];

$pageTitle = 'Catalogue';
$metaDescription = setting('catalogue_intro', '');
$canonical = url('catalogue.php');
require INC_PATH . '/front/header.php';
?>
<div class="listing-head">
  <div class="container-xl">
    <nav aria-label="Fil d'Ariane"><ol class="crumbs"><li><a href="<?= h(url()) ?>">Accueil</a></li><li><span aria-current="page">Catalogue</span></li></ol></nav>
    <h1 class="listing-title">Catalogue</h1>
    <?php if ($t = setting('catalogue_intro')): ?><p class="listing-intro mb-0"><?= h($t) ?></p><?php endif; ?>
    <div class="chips mt-3">
      <?php if ($nbNouv): ?><a class="chip" href="<?= h(url('catalogue.php?vue=nouveautes')) ?>">Nouveautés <span class="text-secondary">(<?= $nbNouv ?>)</span></a><?php endif; ?>
      <?php if ($nbPromo): ?><a class="chip text-promo" href="<?= h(url('catalogue.php?vue=promos')) ?>">Promos <span class="text-secondary">(<?= $nbPromo ?>)</span></a><?php endif; ?>
      <a class="chip" href="<?= h(url('catalogue.php?vue=tout')) ?>">Tous les articles</a>
    </div>
  </div>
</div>

<div class="container-xl py-4">
  <?php if (!$tree): ?>
    <div class="empty-state"><p class="mb-0">Le catalogue arrive très bientôt.</p></div>
  <?php else: ?>
    <div class="catalogue-grid">
      <?php foreach ($tree as $u): ?>
        <section class="cat-block">
          <a href="<?= h(categorie_url($u)) ?>" class="cat-block-media">
            <?php if ($u['image']): ?><img src="<?= h(url($u['image'])) ?>" alt="" loading="lazy"><?php else: ?><span class="univers-ph"><?= h(mb_substr($u['nom'], 0, 1)) ?></span><?php endif; ?>
          </a>
          <div class="cat-block-body">
            <h2><a href="<?= h(categorie_url($u)) ?>"><?= h(nom_affiche($u['nom'])) ?></a></h2>
            <p class="small text-secondary mb-2"><?= (int)$compte[$u['id']] ?> article<?= $compte[$u['id']] > 1 ? 's' : '' ?></p>
            <?php if ($u['enfants']): ?>
              <ul class="cat-block-links">
                <?php foreach ($u['enfants'] as $e): ?><li><a href="<?= h(categorie_url($e)) ?>"><?= h(nom_affiche($e['nom'])) ?></a></li><?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <a href="<?= h(categorie_url($u)) ?>" class="see-all">Tout voir</a>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require INC_PATH . '/front/footer.php';
