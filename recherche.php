<?php
require __DIR__ . '/includes/front/boot.php';

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$titre = $q !== '' ? '« ' . $q . ' »' : 'Recherche';
$base = $q !== '' ? ['q' => $q] : [];
$baseQuery = ['q' => $q];
$breadcrumb = [['Recherche', null]];
$pageTitle = $q !== '' ? 'Recherche : ' . $q : 'Recherche';
$robots = 'noindex';

$pop = q('SELECT libelle, terme FROM recherches_populaires WHERE actif = 1 ORDER BY ordre, id LIMIT 12')->fetchAll();
$chips = '';
foreach ($pop as $r) $chips .= '<a class="chip" href="' . h(url('recherche.php?q=' . rawurlencode($r['terme']))) . '">' . h($r['libelle']) . '</a>';
$emptyHtml = '<p class="mb-2">Aucun article trouvé' . ($q !== '' ? ' pour « ' . h($q) . ' »' : '') . '.</p><p class="small text-secondary mb-3">Essayez un mot plus simple (ex. « robe », « basket ») ou écrivez-nous sur WhatsApp.</p>'
           . ($chips ? '<p class="fw-semibold mb-2">Recherches populaires</p><div class="chips justify-content-center mb-4">' . $chips . '</div>' : '');
if ($q === '') $intro = 'Tapez ce que vous cherchez dans la barre de recherche.';
require INC_PATH . '/front/listing.php';
