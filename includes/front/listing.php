<?php
/**
 * Page liste d'articles (catégorie, univers, nouveautés, promos, recherche).
 * Variables attendues : $titre, $base (filtres fixes), $baseQuery (paramètres GET fixes),
 * facultatives : $breadcrumb [[label, url]], $intro, $sousCats (catégories filles), $emptyHtml
 */
$tris = ['nouveautes' => 'Nouveautés', 'prix_asc' => 'Prix croissant', 'prix_desc' => 'Prix décroissant', 'remise' => 'Meilleures remises', 'populaires' => 'Les plus vus'];
$tri = isset($tris[$_GET['tri'] ?? '']) ? $_GET['tri'] : 'nouveautes';
$sel = [
    'couleurs' => array_values(array_filter(array_map('intval', (array)($_GET['couleurs'] ?? [])))),
    'tailles'  => array_values(array_filter(array_map('intval', (array)($_GET['tailles'] ?? [])))),
    'prix_min' => int_or_null_front($_GET['prix_min'] ?? null),
    'prix_max' => int_or_null_front($_GET['prix_max'] ?? null),
    'promo'    => !empty($_GET['promo']),
    'nouveau'  => !empty($_GET['nouveau']),
];
$filtres = array_merge($base, array_filter($sel));
$res = produits_liste($filtres, $tri, (int)($_GET['page'] ?? 1), setting_int('articles_par_page', 24));
$fac = facettes($base);
$nbFiltres = count($sel['couleurs']) + count($sel['tailles']) + ($sel['prix_min'] ? 1 : 0) + ($sel['prix_max'] ? 1 : 0) + ($sel['promo'] ? 1 : 0) + ($sel['nouveau'] ? 1 : 0);

function int_or_null_front($v): ?int { $v = preg_replace('/\D/', '', (string)$v); return $v === '' ? null : (int)$v; }
function listing_url(array $baseQuery, array $override = []): string
{
    $q = array_merge($baseQuery, $_GET, $override);
    unset($q['page']);
    foreach ($q as $k => $v) if ($v === null || $v === '' || $v === []) unset($q[$k]);
    if (isset($override['page']) && $override['page'] > 1) $q['page'] = $override['page'];
    return '?' . http_build_query($q);
}
$couleursNoms = array_column($fac['couleurs'], 'nom', 'id');
$taillesNoms = array_column($fac['tailles'], 'libelle', 'id');

require INC_PATH . '/front/header.php';
?>
<div class="listing-head">
  <div class="container-xl">
    <?php if (!empty($breadcrumb)): ?>
      <nav aria-label="Fil d'Ariane"><ol class="crumbs">
        <li><a href="<?= h(url()) ?>">Accueil</a></li>
        <?php foreach ($breadcrumb as $i => [$l, $u]): ?><li><?= $u && $i < count($breadcrumb) - 1 ? '<a href="' . h($u) . '">' . h($l) . '</a>' : '<span aria-current="page">' . h($l) . '</span>' ?></li><?php endforeach; ?>
      </ol></nav>
    <?php endif; ?>
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
      <h1 class="listing-title"><?= h($titre) ?></h1>
      <span class="count-pill"><?= $res['total'] ?> article<?= $res['total'] > 1 ? 's' : '' ?></span>
    </div>
    <?php if (!empty($intro)): ?>
      <div class="listing-intro" data-clamp><p><?= nl2br(h($intro)) ?></p></div>
      <button type="button" class="link-more" data-clamp-toggle hidden>Lire plus</button>
    <?php endif; ?>
    <?php if (!empty($sousCats)): ?>
      <div class="subcat-scroller" role="list">
        <?php foreach ($sousCats as $sc): ?>
          <a role="listitem" class="subcat-card" href="<?= h(categorie_url($sc)) ?>">
            <?php if ($sc['image']): ?><img src="<?= h(url($sc['image'])) ?>" alt="" loading="lazy"><?php else: ?><span class="subcat-ph"><?= h(mb_substr($sc['nom'], 0, 1)) ?></span><?php endif; ?>
            <span><?= h(nom_affiche($sc['nom'])) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="listing-tools">
  <div class="container-xl d-flex flex-wrap gap-2 align-items-center">
    <button class="tool-pill" type="button" data-bs-toggle="offcanvas" data-bs-target="#filtres" aria-controls="filtres">
      Filtrer et trier
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/></svg>
      <?php if ($nbFiltres): ?><span class="tool-count"><?= $nbFiltres ?></span><?php endif; ?>
    </button>
    <span class="small text-secondary ms-1">Trié par : <?= h($tris[$tri]) ?></span>
    <?php if ($nbFiltres): ?>
      <div class="active-filters">
        <?php if ($sel['promo']): ?><a href="<?= h(listing_url($baseQuery, ['promo' => null])) ?>">En solde ×</a><?php endif; ?>
        <?php if ($sel['nouveau']): ?><a href="<?= h(listing_url($baseQuery, ['nouveau' => null])) ?>">Nouveautés ×</a><?php endif; ?>
        <?php foreach ($sel['couleurs'] as $c): ?><a href="<?= h(listing_url($baseQuery, ['couleurs' => array_values(array_diff($sel['couleurs'], [$c]))])) ?>"><?= h($couleursNoms[$c] ?? 'Couleur') ?> ×</a><?php endforeach; ?>
        <?php foreach ($sel['tailles'] as $t): ?><a href="<?= h(listing_url($baseQuery, ['tailles' => array_values(array_diff($sel['tailles'], [$t]))])) ?>">Taille <?= h($taillesNoms[$t] ?? '') ?> ×</a><?php endforeach; ?>
        <?php if ($sel['prix_min'] || $sel['prix_max']): ?><a href="<?= h(listing_url($baseQuery, ['prix_min' => null, 'prix_max' => null])) ?>">Prix ×</a><?php endif; ?>
        <a href="?<?= h(http_build_query($baseQuery)) ?>" class="clear">Tout effacer</a>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="container-xl pb-5">
  <?php if (!$res['items']): ?>
    <div class="empty-state">
      <?= $emptyHtml ?? '<p class="mb-3">Aucun article ne correspond pour le moment.</p>' ?>
      <?php if ($nbFiltres): ?><a class="btn btn-outline-dark rounded-pill" href="?<?= h(http_build_query($baseQuery)) ?>">Effacer les filtres</a><?php endif; ?>
      <a class="btn btn-dark rounded-pill" href="<?= h(url('catalogue.php?vue=nouveautes')) ?>">Voir les nouveautés</a>
    </div>
  <?php else: ?>
    <?php product_grid($res['items']); ?>
    <?php if ($res['pages'] > 1): ?>
      <nav class="d-flex justify-content-center mt-5" aria-label="Pages">
        <ul class="pagination pagination-site">
          <?php for ($i = 1; $i <= $res['pages']; $i++):
              if ($i > 2 && $i < $res['pages'] - 1 && abs($i - $res['page']) > 1) { if ($i === 3 || $i === $res['pages'] - 2) echo '<li class="page-item disabled"><span class="page-link">…</span></li>'; continue; } ?>
            <li class="page-item<?= $i === $res['page'] ? ' active' : '' ?>"><a class="page-link" href="<?= h(listing_url($baseQuery, ['page' => $i])) ?>"><?= $i ?></a></li>
          <?php endfor; ?>
        </ul>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</div>

<!-- Filtres -->
<div class="offcanvas offcanvas-end filters-offcanvas" tabindex="-1" id="filtres" aria-labelledby="filtresLabel">
  <div class="offcanvas-header">
    <h2 class="offcanvas-title h5" id="filtresLabel">Filtrer et trier</h2>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fermer"></button>
  </div>
  <form class="offcanvas-body d-flex flex-column" method="get">
    <?php foreach ($baseQuery as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endforeach; ?>
    <fieldset class="filter-block"><legend>Trier par</legend>
      <?php foreach ($tris as $k => $l): ?>
        <div class="form-check"><input class="form-check-input" type="radio" name="tri" id="tri-<?= $k ?>" value="<?= $k ?>"<?= $tri === $k ? ' checked' : '' ?>><label class="form-check-label" for="tri-<?= $k ?>"><?= $l ?></label></div>
      <?php endforeach; ?>
    </fieldset>
    <fieldset class="filter-block"><legend>Afficher</legend>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="promo" id="f-promo" value="1"<?= $sel['promo'] ? ' checked' : '' ?>><label class="form-check-label" for="f-promo">Uniquement en solde</label></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="nouveau" id="f-new" value="1"<?= $sel['nouveau'] ? ' checked' : '' ?>><label class="form-check-label" for="f-new">Uniquement les nouveautés</label></div>
    </fieldset>
    <?php if ($fac['couleurs']): ?>
    <fieldset class="filter-block"><legend>Couleur</legend>
      <div class="filter-colors">
        <?php foreach ($fac['couleurs'] as $c): ?>
          <label class="fcolor"><input type="checkbox" name="couleurs[]" value="<?= $c['id'] ?>"<?= in_array((int)$c['id'], $sel['couleurs'], true) ? ' checked' : '' ?>>
            <span class="dot" style="background:<?= h($c['code_hex']) ?>"></span><span><?= h($c['nom']) ?></span></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <?php endif; ?>
    <?php if ($fac['tailles']): ?>
    <fieldset class="filter-block"><legend>Taille</legend>
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ($fac['tailles'] as $t): ?>
          <input type="checkbox" class="btn-check" name="tailles[]" id="ft<?= $t['id'] ?>" value="<?= $t['id'] ?>"<?= in_array((int)$t['id'], $sel['tailles'], true) ? ' checked' : '' ?>>
          <label class="btn btn-outline-dark size-chip" for="ft<?= $t['id'] ?>"><?= h($t['libelle']) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <?php endif; ?>
    <fieldset class="filter-block"><legend>Prix (FCFA)</legend>
      <div class="row g-2">
        <div class="col-6"><label class="visually-hidden" for="pmin">Prix minimum</label><input class="form-control" type="number" min="0" inputmode="numeric" id="pmin" name="prix_min" value="<?= h($sel['prix_min']) ?>" placeholder="Min"></div>
        <div class="col-6"><label class="visually-hidden" for="pmax">Prix maximum</label><input class="form-control" type="number" min="0" inputmode="numeric" id="pmax" name="prix_max" value="<?= h($sel['prix_max']) ?>" placeholder="Max"></div>
      </div>
    </fieldset>
    <div class="filters-actions mt-auto">
      <a href="?<?= h(http_build_query($baseQuery)) ?>" class="btn btn-outline-dark rounded-pill">Effacer</a>
      <button class="btn btn-dark rounded-pill flex-grow-1">Voir les articles</button>
    </div>
  </form>
</div>
<?php require INC_PATH . '/front/footer.php';
