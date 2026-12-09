<?php
require __DIR__ . '/includes/front/boot.php';

$pg = q('SELECT * FROM pages WHERE slug = ? AND actif = 1', [(string)($_GET['p'] ?? '')])->fetch();
if (!$pg) page_404();

$slug = $pg['slug'];
$special = in_array($slug, ['a-propos', 'comment-commander', 'livraison'], true);
$intros = [
    'a-propos'          => trim(setting('apropos_hero_titre', '') . "\n" . setting('apropos_hero_texte', '')),
    'comment-commander' => 'Commander prend moins d\'une minute : choisissez, indiquez comment recevoir, envoyez sur WhatsApp.',
    'livraison'         => setting('texte_livraison', 'Livraison à Douala, expédition au Cameroun ou retrait gratuit en boutique.'),
];
$pageTitle = $pg['meta_titre'] ?: $pg['titre'];
$metaDescription = $pg['meta_description'] ?: ($intros[$slug] ?? mb_substr(trim(preg_replace('/[#*\[\]()_-]+/', ' ', (string)$pg['contenu'])), 0, 160));
$canonical = url('page.php?p=' . $slug);
if ($slug === 'a-propos' && setting('apropos_hero_image')) $ogImage = url(setting('apropos_hero_image'));
$bodyClass = 'page-info page-' . $slug;
require INC_PATH . '/front/header.php';
?>
<div class="listing-head">
  <div class="container-xl">
    <nav aria-label="Fil d'Ariane"><ol class="crumbs"><li><a href="<?= h(url()) ?>">Accueil</a></li><li><span aria-current="page"><?= h($pg['titre']) ?></span></li></ol></nav>
    <h1 class="listing-title"><?= h($pg['titre']) ?></h1>
    <?php if (!empty($intros[$slug])): ?>
      <?php if ($slug === 'a-propos' && !setting('apropos_hero_image') && setting('apropos_hero_actif', '1') === '1'): ?>
        <p class="listing-lead"><?= h(setting('apropos_hero_titre', '')) ?></p>
        <p class="listing-intro mb-0"><?= h(setting('apropos_hero_texte', '')) ?></p>
      <?php elseif ($slug !== 'a-propos'): ?>
        <p class="listing-intro mb-0"><?= h($intros[$slug]) ?></p>
      <?php else: ?>
        <p class="listing-intro mb-0"><?= h(setting('apropos_hero_texte', '')) ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php
if ($special) require INC_PATH . '/front/pages/' . $slug . '.php';
$contenu = $slug === 'a-propos' ? '' : render_simple($pg['contenu']);
if ($contenu !== ''): ?>
  <div class="container-xl <?= $special ? 'pb-2' : 'py-4' ?>">
    <article class="page-content<?= $special ? ' page-extra' : '' ?>" data-reveal><?= $contenu ?></article>
  </div>
<?php elseif (!$special): ?>
  <div class="container-xl py-4"><p class="text-secondary">Cette page sera bientôt complétée.</p></div>
<?php endif; ?>
<?php require INC_PATH . '/front/footer.php';
