<?php
require __DIR__ . '/inc/boot.php';
require_permission('corbeille.restaurer');

$jours = setting_int('corbeille_jours', 30);
$onglet = ($_GET['t'] ?? 'articles') === 'categories' ? 'categories' : 'articles';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $type = ($_POST['type'] ?? '') === 'categories' ? 'categories' : 'articles';
    $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
    if ($action === 'vider') {
        if (!is_super_admin()) forbidden();
        $ids = $type === 'categories'
            ? q('SELECT id FROM categories WHERE supprime_le IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)
            : q('SELECT id FROM produits WHERE supprime_le IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
        $ids = array_map('intval', $ids);
        $action = 'supprimer';
    }
    if (!$ids) { flash('warning', 'Cochez au moins un élément.'); redirect(admin_url('corbeille.php?t=' . $type)); }

    if ($action === 'restaurer') {
        foreach ($ids as $id) $type === 'categories' ? categorie_restaurer($id) : produit_restaurer($id);
        journal('restaurer', $type === 'categories' ? 'categorie' : 'produit', count($ids) === 1 ? $ids[0] : null, ['ids' => $ids]);
        flash('success', count($ids) . ' élément(s) restauré(s)' . ($type === 'categories' ? ' avec leur contenu.' : '.'));
    } elseif ($action === 'supprimer') {
        if (!is_super_admin()) forbidden();
        if ($type === 'categories') {
            foreach ($ids as $id) if (q('SELECT 1 FROM categories WHERE id = ? AND supprime_le IS NOT NULL', [$id])->fetchColumn()) categorie_supprimer_definitivement($id);
        } else {
            $in = implode(',', $ids);
            $ids = array_map('intval', q("SELECT id FROM produits WHERE id IN ($in) AND supprime_le IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
            delete_produits_definitivement($ids);
        }
        journal('supprimer_definitivement', $type === 'categories' ? 'categorie' : 'produit', null, ['ids' => $ids]);
        flash('success', count($ids) . ' élément(s) supprimé(s) définitivement.');
    }
    redirect(admin_url('corbeille.php?t=' . $type));
}

$articles = q("SELECT p.id, p.nom, p.reference, p.prix, p.supprime_le, a.nom AS par, c.nom AS cat_nom, c.supprime_le AS cat_supprimee,
                 (SELECT miniature FROM produit_images i WHERE i.produit_id = p.id ORDER BY i.ordre, i.id LIMIT 1) AS img
               FROM produits p JOIN categories c ON c.id = p.categorie_id LEFT JOIN admins a ON a.id = p.supprime_par
               WHERE p.supprime_le IS NOT NULL ORDER BY p.supprime_le DESC")->fetchAll();
$categories = q("SELECT c.id, c.nom, c.image, c.parent_id, c.supprime_le, cp.nom AS parent_nom, a.nom AS par,
                   (SELECT COUNT(*) FROM produits p WHERE p.categorie_id = c.id AND p.supprime_le IS NOT NULL) AS nb_articles
                 FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id LEFT JOIN admins a ON a.id = c.supprime_par
                 WHERE c.supprime_le IS NOT NULL ORDER BY c.supprime_le DESC")->fetchAll();

$reste = function (string $date) use ($jours): string {
    $j = $jours - (int)floor((time() - strtotime($date)) / 86400);
    return $j <= 1 ? 'supprimé demain' : "encore $j jours";
};

$pageTitle = 'Corbeille';
require __DIR__ . '/inc/layout-top.php';
$liste = $onglet === 'categories' ? $categories : $articles;
?>
<p class="text-secondary">Ce qui est supprimé arrive ici et reste restaurable pendant <strong><?= $jours ?> jours</strong>, puis part définitivement tout seul (photos comprises).</p>

<ul class="nav nav-pills mb-3 gap-2">
  <li class="nav-item"><a class="nav-link<?= $onglet === 'articles' ? ' active' : '' ?>" href="?t=articles">Articles <span class="badge text-bg-light"><?= count($articles) ?></span></a></li>
  <li class="nav-item"><a class="nav-link<?= $onglet === 'categories' ? ' active' : '' ?>" href="?t=categories">Catégories <span class="badge text-bg-light"><?= count($categories) ?></span></a></li>
</ul>

<?php if (!$liste): ?>
  <div class="panel text-center py-5 text-secondary">La corbeille est vide.</div>
<?php else: ?>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="type" value="<?= $onglet ?>">
  <div class="bulk-bar panel mb-2 d-none" data-bulk-bar>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="fw-semibold me-2"><span data-bulk-count>0</span> sélectionné(s)</span>
      <button class="btn btn-dark" name="action" value="restaurer"><?= icon('restore', 16) ?> Restaurer</button>
      <?php if (is_super_admin()): ?>
        <button class="btn btn-outline-danger" name="action" value="supprimer" data-confirm="Supprimer définitivement la sélection ? Cette action est irréversible (photos comprises)."><?= icon('trash', 16) ?> Supprimer définitivement</button>
      <?php endif; ?>
    </div>
  </div>
  <div class="panel p-0">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr>
          <th style="width:40px"><input class="form-check-input" type="checkbox" data-check-all aria-label="Tout sélectionner"></th>
          <th><?= $onglet === 'categories' ? 'Catégorie' : 'Article' ?></th>
          <th class="d-none d-md-table-cell">Supprimé le</th><th>Suppression auto.</th>
        </tr></thead>
        <tbody>
        <?php foreach ($liste as $r): ?>
          <tr>
            <td><input class="form-check-input row-check" type="checkbox" name="ids[]" value="<?= $r['id'] ?>" aria-label="Sélectionner <?= h($r['nom']) ?>"></td>
            <td>
              <div class="d-flex align-items-center gap-3">
                <img src="<?= h(img_url($onglet === 'categories' ? $r['image'] : $r['img'])) ?>" alt="" class="art-thumb">
                <div>
                  <span class="fw-semibold"><?= h($r['nom']) ?></span>
                  <span class="small text-secondary d-block">
                    <?php if ($onglet === 'categories'): ?>
                      <?= $r['parent_nom'] ? 'dans ' . h($r['parent_nom']) : 'Univers' ?> · <?= (int)$r['nb_articles'] ?> article(s) avec
                    <?php else: ?>
                      <?= h($r['reference']) ?> · <?= h($r['cat_nom']) ?><?= $r['cat_supprimee'] ? ' (catégorie aussi supprimée : elle sera restaurée avec)' : '' ?>
                    <?php endif; ?>
                  </span>
                </div>
              </div>
            </td>
            <td class="d-none d-md-table-cell small"><?= h(date('d/m/Y H:i', strtotime($r['supprime_le']))) ?><?= $r['par'] ? '<br><span class="text-secondary">par ' . h($r['par']) . '</span>' : '' ?></td>
            <td class="small"><?= h($reste($r['supprime_le'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php if (is_super_admin()): ?>
    <div class="text-end mt-3"><button class="btn btn-link text-danger" name="action" value="vider" data-confirm="Vider complètement cet onglet de la corbeille ? Irréversible.">Vider la corbeille (<?= $onglet ?>)</button></div>
  <?php endif; ?>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
