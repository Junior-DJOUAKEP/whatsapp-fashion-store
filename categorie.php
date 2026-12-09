<?php
require __DIR__ . '/includes/front/boot.php';

$slug = (string)($_GET['c'] ?? '');
$cat = q('SELECT c.*, cp.nom AS parent_nom, cp.slug AS parent_slug, cp.visible AS parent_visible, cp.supprime_le AS parent_supprime
          FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id WHERE c.slug = ? AND c.supprime_le IS NULL AND c.visible = 1', [$slug])->fetch();
if (!$cat || ($cat['parent_id'] && (!$cat['parent_visible'] || $cat['parent_supprime']))) page_404('Cette catégorie n\'existe pas ou n\'est plus en ligne.');

$sousCats = [];
if (!$cat['parent_id']) {
    foreach (nav_tree() as $u) if ((int)$u['id'] === (int)$cat['id']) $sousCats = $u['enfants'];
}
$ids = array_merge([(int)$cat['id']], array_map(fn($s) => (int)$s['id'], $sousCats));

$titre = nom_affiche($cat['nom']);
$base = ['categories' => $ids];
$baseQuery = ['c' => $cat['slug']];
$intro = $cat['description'];
$breadcrumb = $cat['parent_id']
    ? [['Catalogue', url('catalogue.php')], [nom_affiche($cat['parent_nom']), url('categorie.php?c=' . $cat['parent_slug'])], [nom_affiche($cat['nom']), null]]
    : [['Catalogue', url('catalogue.php')], [nom_affiche($cat['nom']), null]];
$pageTitle = $cat['meta_titre'] ?: ($cat['parent_nom'] ? nom_affiche($cat['nom']) . ' ' . mb_strtolower($cat['parent_nom']) : nom_affiche($cat['nom']));
$metaDescription = $cat['meta_description'] ?: ($cat['description'] ?: $cat['nom'] . ' : découvrez notre sélection et commandez sur WhatsApp. Livraison à Douala, expédition au Cameroun.');
$canonical = url('categorie.php?c=' . $cat['slug']);
if ($cat['image']) $ogImage = url($cat['image']);
require INC_PATH . '/front/listing.php';
