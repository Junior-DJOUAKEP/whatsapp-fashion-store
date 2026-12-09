<?php
require __DIR__ . '/includes/front/boot.php';
header('Content-Type: application/xml; charset=utf-8');
$urls = [[url(), null], [url('catalogue.php?vue=nouveautes'), null], [url('catalogue.php?vue=promos'), null]];
foreach (q('SELECT c.slug, c.updated_at FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id
            WHERE c.supprime_le IS NULL AND c.visible = 1 AND (cp.id IS NULL OR (cp.visible = 1 AND cp.supprime_le IS NULL))')->fetchAll() as $c)
    $urls[] = [url('categorie.php?c=' . $c['slug']), $c['updated_at']];
foreach (q('SELECT p.slug, COALESCE(p.updated_at, p.created_at) d ' . SQL_FROM . ' WHERE ' . SQL_VISIBLE)->fetchAll() as $p)
    $urls[] = [url('produit.php?a=' . $p['slug']), $p['d']];
foreach (q('SELECT slug, updated_at FROM pages WHERE actif = 1')->fetchAll() as $pg)
    $urls[] = [url('page.php?p=' . $pg['slug']), $pg['updated_at']];
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$u, $d]) echo '  <url><loc>' . h($u) . '</loc>' . ($d ? '<lastmod>' . date('Y-m-d', strtotime($d)) . '</lastmod>' : '') . "</url>\n";
echo '</urlset>';
