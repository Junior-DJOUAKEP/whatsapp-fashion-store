<?php
require __DIR__ . '/inc/boot.php';
require_permission('produits.voir');

// ------------------------------------------------------------------ actions (une ligne ou groupées)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
    $action = (string)($_POST['action'] ?? '');
    $back = admin_url('articles.php') . (!empty($_POST['back']) && str_starts_with($_POST['back'], '?') ? $_POST['back'] : '');

    if (!$ids) { flash('warning', 'Cochez au moins un article.'); redirect($back); }
    $in = implode(',', $ids);
    $n = count($ids);

    $needs = $action === 'corbeille' ? 'produits.supprimer' : 'produits.gerer';
    if (!can($needs)) forbidden();

    switch ($action) {
        case 'publier':
            q("UPDATE produits SET statut = 'publie', publie_le = COALESCE(publie_le, NOW()) WHERE id IN ($in) AND supprime_le IS NULL");
            flash('success', "$n article(s) publié(s).");
            break;
        case 'brouillon':
            q("UPDATE produits SET statut = 'brouillon' WHERE id IN ($in)");
            flash('success', "$n article(s) passé(s) en brouillon (invisibles sur le site).");
            break;
        case 'solde':
            $pct = max(1, min(90, (int)($_POST['pct'] ?? 0)));
            q("UPDATE produits SET prix_promo = GREATEST(1, ROUND(prix * (100 - ?) / 100 / 50) * 50), promo_debut = NULL, promo_fin = ? WHERE id IN ($in)",
              [$pct, dt_or_null($_POST['fin'] ?? null)]);
            flash('success', "Solde de -$pct % appliqué à $n article(s) (prix arrondis à 50 FCFA).");
            break;
        case 'retirer_solde':
            q("UPDATE produits SET prix_promo = NULL, promo_debut = NULL, promo_fin = NULL WHERE id IN ($in)");
            flash('success', "Solde retiré sur $n article(s).");
            break;
        case 'deplacer':
            $cid = (int)($_POST['categorie_id'] ?? 0);
            if (!in_array($cid, array_column(categories_pour_articles(), 'id'), true)) { flash('danger', 'Choisissez une catégorie.'); break; }
            q("UPDATE produits SET categorie_id = ? WHERE id IN ($in)", [$cid]);
            flash('success', "$n article(s) déplacé(s).");
            break;
        case 'stock':
            $s = (string)($_POST['stock'] ?? '');
            if (!in_array($s, ['en_stock', 'stock_limite', 'rupture'], true)) break;
            q("UPDATE produits SET statut_stock = ? WHERE id IN ($in)", [$s]);
            flash('success', "Stock mis à jour pour $n article(s).");
            break;
        case 'avant':
        case 'pas_avant':
            q("UPDATE produits SET en_avant = ? WHERE id IN ($in)", [$action === 'avant' ? 1 : 0]);
            flash('success', $action === 'avant' ? "$n article(s) mis en avant sur l'accueil." : "$n article(s) retiré(s) de l'accueil.");
            break;
        case 'nouveaute':
            q("UPDATE produits SET publie_le = NOW() WHERE id IN ($in)");
            flash('success', "Badge Nouveauté relancé pour $n article(s).");
            break;
        case 'dupliquer':
            foreach ($ids as $pid) $newId = dupliquer_article($pid);
            flash('success', "$n article(s) dupliqué(s) en brouillon. Modifiez la copie puis publiez-la.");
            if ($n === 1 && !empty($newId)) redirect(admin_url('article-edit.php?id=' . $newId));
            break;
        case 'corbeille':
            q("UPDATE produits SET supprime_le = NOW(), supprime_par = ? WHERE id IN ($in) AND supprime_le IS NULL", [current_admin()['id']]);
            flash('success', "$n article(s) placé(s) dans la corbeille (restaurables pendant " . setting_int('corbeille_jours', 30) . ' jours).');
            break;
        default:
            flash('warning', 'Choisissez une action.');
            redirect($back);
    }
    journal($action, 'produit', $n === 1 ? $ids[0] : null, ['ids' => $ids]);
    redirect($back);
}

/** Copie un article (sans les photos, qui restent à l'original) et retourne l'id de la copie. */
function dupliquer_article(int $id): ?int
{
    $p = q('SELECT * FROM produits WHERE id = ?', [$id])->fetch();
    if (!$p) return null;
    $nom = $p['nom'] . ' (copie)';
    q('INSERT INTO produits (categorie_id, nom, slug, description, details, composition, info_taille, prix, prix_promo, promo_debut, promo_fin,
                             statut_stock, nouveaute_jours, statut, en_avant, meta_titre, meta_description, cree_par)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,\'brouillon\',0,?,?,?)',
      [$p['categorie_id'], $nom, unique_slug('produits', $nom), $p['description'], $p['details'], $p['composition'], $p['info_taille'],
       $p['prix'], $p['prix_promo'], $p['promo_debut'], $p['promo_fin'], $p['statut_stock'], $p['nouveaute_jours'],
       $p['meta_titre'], $p['meta_description'], current_admin()['id']]);
    $new = (int)db()->lastInsertId();
    q('UPDATE produits SET reference = ? WHERE id = ?', [sprintf('CBK-%06d', $new), $new]);
    foreach (q('SELECT couleur_id, ordre FROM produit_couleurs WHERE produit_id = ?', [$id])->fetchAll() as $c) {
        q('INSERT INTO produit_couleurs (produit_id, couleur_id, ordre) VALUES (?,?,?)', [$new, $c['couleur_id'], $c['ordre']]);
    }
    q('INSERT INTO produit_tailles (produit_id, taille_id) SELECT ?, taille_id FROM produit_tailles WHERE produit_id = ?', [$new, $id]);
    return $new;
}

// ------------------------------------------------------------------ liste
$f = [
    'q'      => trim((string)($_GET['q'] ?? '')),
    'cat'    => (int)($_GET['cat'] ?? 0),
    'statut' => (string)($_GET['statut'] ?? ''),
    'stock'  => (string)($_GET['stock'] ?? ''),
    'vue'    => (string)($_GET['vue'] ?? ''),
];
$where = ['p.supprime_le IS NULL']; $params = [];
if ($f['q'] !== '') { $where[] = '(p.nom LIKE ? OR p.reference LIKE ?)'; $params[] = "%{$f['q']}%"; $params[] = "%{$f['q']}%"; }
if ($f['cat'])      { $where[] = '(p.categorie_id = ? OR c.parent_id = ?)'; $params[] = $f['cat']; $params[] = $f['cat']; }
if (in_array($f['statut'], ['publie', 'brouillon'], true)) { $where[] = 'p.statut = ?'; $params[] = $f['statut']; }
if (in_array($f['stock'], ['en_stock', 'stock_limite', 'rupture'], true)) { $where[] = 'p.statut_stock = ?'; $params[] = $f['stock']; }
if ($f['vue'] === 'promo')    $where[] = SQL_PROMO;
if ($f['vue'] === 'nouveau')  $where[] = sql_nouveau();
if ($f['vue'] === 'avant')    $where[] = 'p.en_avant = 1';
if ($f['vue'] === 'sansphoto') $where[] = 'NOT EXISTS (SELECT 1 FROM produit_images i WHERE i.produit_id = p.id)';
$whereSql = implode(' AND ', $where);

$total = (int)q("SELECT COUNT(*) FROM produits p JOIN categories c ON c.id = p.categorie_id WHERE $whereSql", $params)->fetchColumn();
$parPage = 30;
$page = max(1, min((int)($_GET['page'] ?? 1), max(1, (int)ceil($total / $parPage))));
$rows = q("SELECT p.*, c.nom AS cat_nom, cp.nom AS univ_nom, " . SQL_PROMO . " AS en_promo, " . sql_nouveau() . " AS nouveau,
             (SELECT miniature FROM produit_images i WHERE i.produit_id = p.id ORDER BY (i.produit_couleur_id IS NOT NULL), i.ordre, i.id LIMIT 1) AS img,
             (SELECT COUNT(*) FROM produit_couleurs pc WHERE pc.produit_id = p.id) AS nb_couleurs
           FROM produits p JOIN categories c ON c.id = p.categorie_id LEFT JOIN categories cp ON cp.id = c.parent_id
           WHERE $whereSql ORDER BY p.id DESC LIMIT $parPage OFFSET " . (($page - 1) * $parPage), $params)->fetchAll();

$catsFiltre = q('SELECT c.id, c.nom, cp.nom AS parent FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id
                 WHERE c.supprime_le IS NULL ORDER BY COALESCE(cp.ordre, c.ordre), COALESCE(cp.nom, c.nom), c.parent_id IS NOT NULL, c.ordre')->fetchAll();
$catsDest = categories_pour_articles();
$stocks = ['en_stock' => ['En stock', 'success'], 'stock_limite' => ['Stock limité', 'warning'], 'rupture' => ['Rupture', 'danger']];
$query = array_filter($f);
$back = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';

$pageTitle = 'Articles';
require __DIR__ . '/inc/layout-top.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="text-secondary mb-0"><?= $total ?> article(s)</p>
  <?php if (can('produits.gerer')): ?>
    <?php if (!$catsDest): ?>
      <a href="<?= h(admin_url('categorie-edit.php')) ?>" class="btn btn-outline-dark">Créez d'abord une catégorie</a>
    <?php else: ?>
      <a href="<?= h(admin_url('article-edit.php')) ?>" class="btn btn-dark"><?= icon('plus', 16) ?> Nouvel article</a>
    <?php endif; ?>
  <?php endif; ?>
</div>

<form class="panel mb-3 row g-2 align-items-end" method="get">
  <div class="col-12 col-md-4"><label class="form-label small" for="q">Rechercher</label><input class="form-control" id="q" name="q" value="<?= h($f['q']) ?>" placeholder="Nom ou référence"></div>
  <div class="col-6 col-md-3"><label class="form-label small" for="cat">Catégorie</label>
    <select class="form-select" id="cat" name="cat"><option value="">Toutes</option>
      <?php foreach ($catsFiltre as $c): ?><option value="<?= $c['id'] ?>"<?= selected($f['cat'] === (int)$c['id']) ?>><?= h($c['parent'] ? '— ' . $c['nom'] : $c['nom']) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="statut">Statut</label>
    <select class="form-select" id="statut" name="statut"><option value="">Tous</option>
      <option value="publie"<?= selected($f['statut'] === 'publie') ?>>Publiés</option><option value="brouillon"<?= selected($f['statut'] === 'brouillon') ?>>Brouillons</option></select></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="vue">Afficher</label>
    <select class="form-select" id="vue" name="vue"><option value="">Tout</option>
      <option value="promo"<?= selected($f['vue'] === 'promo') ?>>En solde</option><option value="nouveau"<?= selected($f['vue'] === 'nouveau') ?>>Nouveautés</option>
      <option value="avant"<?= selected($f['vue'] === 'avant') ?>>Mis en avant</option><option value="sansphoto"<?= selected($f['vue'] === 'sansphoto') ?>>Sans photo</option></select></div>
  <div class="col-6 col-md-1 d-grid"><button class="btn btn-dark">OK</button></div>
</form>

<?php if (!$rows): ?>
  <div class="panel text-center py-5 text-secondary">Aucun article ne correspond.</div>
<?php else: ?>
<form method="post" id="bulkForm">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= h($back) ?>">
  <?php if (can('produits.gerer') || can('produits.supprimer')): ?>
  <div class="bulk-bar panel mb-2 d-none" data-bulk-bar>
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-auto fw-semibold"><span data-bulk-count>0</span> sélectionné(s)</div>
      <div class="col-12 col-md-3"><select class="form-select" name="action" data-bulk-action aria-label="Action groupée">
        <option value="">Choisir une action…</option>
        <?php if (can('produits.gerer')): ?>
          <option value="publier">Publier</option><option value="brouillon">Passer en brouillon</option>
          <option value="solde">Mettre en solde (-%)</option><option value="retirer_solde">Retirer le solde</option>
          <option value="deplacer">Déplacer vers une catégorie</option><option value="stock">Changer le stock</option>
          <option value="avant">Mettre en avant sur l'accueil</option><option value="pas_avant">Retirer de l'accueil</option>
          <option value="nouveaute">Relancer le badge Nouveauté</option><option value="dupliquer">Dupliquer</option>
        <?php endif; ?>
        <?php if (can('produits.supprimer')): ?><option value="corbeille">Mettre à la corbeille</option><?php endif; ?>
      </select></div>
      <div class="col-6 col-md-2 d-none" data-bulk-extra="solde"><input class="form-control" type="number" name="pct" min="1" max="90" placeholder="Remise %" aria-label="Remise en %"></div>
      <div class="col-6 col-md-3 d-none" data-bulk-extra="solde"><input class="form-control" type="datetime-local" name="fin" aria-label="Fin du solde (facultatif)" title="Fin du solde (facultatif)"></div>
      <div class="col-12 col-md-3 d-none" data-bulk-extra="deplacer"><select class="form-select" name="categorie_id" aria-label="Catégorie de destination"><option value="">Catégorie…</option>
        <?php foreach ($catsDest as $c): ?><option value="<?= $c['id'] ?>"><?= h($c['label']) ?></option><?php endforeach; ?></select></div>
      <div class="col-12 col-md-3 d-none" data-bulk-extra="stock"><select class="form-select" name="stock" aria-label="Stock">
        <?php foreach ($stocks as $k => [$l]): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="col-12 col-md-auto d-grid"><button class="btn btn-dark" data-confirm-bulk>Appliquer</button></div>
    </div>
  </div>
  <?php endif; ?>

  <div class="panel p-0">
    <div class="table-responsive">
      <table class="table align-middle mb-0 table-articles">
        <thead><tr>
          <th style="width:40px"><input class="form-check-input" type="checkbox" data-check-all aria-label="Tout sélectionner"></th>
          <th>Article</th><th class="d-none d-lg-table-cell">Catégorie</th><th class="text-end">Prix</th><th class="d-none d-md-table-cell">État</th><th class="text-end">Actions</th>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $p): [$sl, $sc] = $stocks[$p['statut_stock']]; ?>
          <tr>
            <td><input class="form-check-input row-check" type="checkbox" name="ids[]" value="<?= $p['id'] ?>" aria-label="Sélectionner <?= h($p['nom']) ?>"></td>
            <td>
              <div class="d-flex align-items-center gap-3">
                <img src="<?= h(img_url($p['img'])) ?>" alt="" class="art-thumb">
                <div class="min-w-0">
                  <a href="<?= h(admin_url('article-edit.php?id=' . $p['id'])) ?>" class="fw-semibold text-dark text-decoration-none d-block text-truncate"><?= h($p['nom']) ?></a>
                  <span class="small text-secondary"><?= h($p['reference']) ?><?= $p['nb_couleurs'] ? ' · ' . $p['nb_couleurs'] . ' couleur(s)' : '' ?></span>
                  <div class="d-flex flex-wrap gap-1 mt-1">
                    <?php if ($p['statut'] === 'brouillon'): ?><span class="badge text-bg-secondary">Brouillon</span><?php endif; ?>
                    <?php if ($p['nouveau'] && $p['statut'] === 'publie'): ?><span class="badge text-bg-dark">Nouveau</span><?php endif; ?>
                    <?php if ($p['en_promo']): ?><span class="badge text-bg-danger">-<?= (int)round(($p['prix'] - $p['prix_promo']) / $p['prix'] * 100) ?> %</span><?php endif; ?>
                    <?php if ($p['en_avant']): ?><span class="badge badge-or">Accueil</span><?php endif; ?>
                    <?php if (!$p['img']): ?><span class="badge text-bg-warning">Sans photo</span><?php endif; ?>
                  </div>
                </div>
              </div>
            </td>
            <td class="d-none d-lg-table-cell small"><?= h($p['univ_nom'] ? $p['univ_nom'] . ' › ' . $p['cat_nom'] : $p['cat_nom']) ?></td>
            <td class="text-end text-nowrap">
              <?php if ($p['en_promo']): ?><s class="small text-secondary d-block"><?= format_prix((int)$p['prix']) ?></s><span class="text-danger fw-semibold"><?= format_prix((int)$p['prix_promo']) ?></span>
              <?php else: ?><span class="fw-semibold"><?= format_prix((int)$p['prix']) ?></span><?php endif; ?>
            </td>
            <td class="d-none d-md-table-cell"><span class="badge text-bg-<?= $sc ?>"><?= $sl ?></span><div class="small text-secondary mt-1"><?= (int)$p['vues'] ?> vues</div></td>
            <td class="text-end">
              <div class="d-inline-flex gap-1">
                <?php if ($p['statut'] === 'publie'): ?><a class="btn btn-sm btn-light" href="<?= h(produit_url($p)) ?>" target="_blank" rel="noopener" aria-label="Voir sur le site"><?= icon('eye', 16) ?></a><?php endif; ?>
                <?php if (can('produits.gerer')): ?>
                  <a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('article-edit.php?id=' . $p['id'])) ?>" aria-label="Modifier"><?= icon('edit', 16) ?></a>
                  <button class="btn btn-sm btn-light" name="action" value="dupliquer" formaction="?" onclick="this.form.querySelectorAll('.row-check').forEach(c=>c.checked=c.value=='<?= $p['id'] ?>')" aria-label="Dupliquer"><?= icon('copy', 16) ?></button>
                <?php endif; ?>
                <?php if (can('produits.supprimer')): ?>
                  <button class="btn btn-sm btn-outline-danger" name="action" value="corbeille" data-confirm="Mettre « <?= h($p['nom']) ?> » à la corbeille ?" onclick="this.form.querySelectorAll('.row-check').forEach(c=>c.checked=c.value=='<?= $p['id'] ?>')" aria-label="Mettre à la corbeille"><?= icon('trash', 16) ?></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</form>
<div class="mt-3"><?= pagination($page, (int)ceil($total / $parPage), $query) ?></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
