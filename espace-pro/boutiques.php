<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $b = q('SELECT * FROM boutiques WHERE id = ?', [$id])->fetch();
    if ($b) {
        switch ($_POST['action'] ?? '') {
            case 'actif': q('UPDATE boutiques SET actif = 1 - actif WHERE id = ?', [$id]); break;
            case 'monter':
            case 'descendre':
                $all = array_map('intval', q('SELECT id FROM boutiques ORDER BY ordre, id')->fetchAll(PDO::FETCH_COLUMN));
                $i = array_search($id, $all, true); $j = $_POST['action'] === 'monter' ? $i - 1 : $i + 1;
                if ($i !== false && isset($all[$j])) [$all[$i], $all[$j]] = [$all[$j], $all[$i]];
                foreach ($all as $k => $bid) q('UPDATE boutiques SET ordre = ? WHERE id = ?', [($k + 1) * 10, $bid]);
                break;
            case 'supprimer':
                foreach (boutique_photos($id) as $ph) { delete_upload($ph['fichier']); delete_upload($ph['miniature']); }
                q('DELETE FROM boutiques WHERE id = ?', [$id]);
                journal('supprimer', 'boutique', $id, ['nom' => $b['nom']]);
                flash('success', 'Point de vente « ' . $b['nom'] . ' » supprimé.');
                break;
        }
    }
    redirect(admin_url('boutiques.php'));
}

$rows = q('SELECT b.*, (SELECT COUNT(*) FROM boutique_photos p WHERE p.boutique_id = b.id) AS nb_photos FROM boutiques b ORDER BY ordre, id')->fetchAll();
$pageTitle = 'Points de vente';
require __DIR__ . '/inc/layout-top.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="text-secondary mb-0">Les boutiques physiques affichées sur la page « Notre boutique » (carte, itinéraire, horaires, photos) et proposées pour le retrait des commandes.</p>
  <a href="<?= h(admin_url('boutique-edit.php')) ?>" class="btn btn-dark"><?= icon('plus', 16) ?> Nouveau point de vente</a>
</div>
<?php if (!$rows): ?>
  <div class="panel text-center py-5"><p class="mb-3">Aucun point de vente.</p><a class="btn btn-dark" href="<?= h(admin_url('boutique-edit.php')) ?>">Ajouter la boutique</a></div>
<?php else: foreach ($rows as $i => $b): $st = boutique_statut($b); ?>
  <section class="panel mb-3<?= $b['actif'] ? '' : ' opacity-75' ?>">
    <div class="d-flex flex-wrap align-items-center gap-3">
      <div class="me-auto">
        <h2 class="h5 mb-1"><?= h($b['nom']) ?>
          <?php if (!$b['actif']): ?><span class="badge text-bg-secondary">Masqué</span><?php endif; ?>
          <?php if ($st && $b['actif']): ?><span class="badge text-bg-<?= $st['ouvert'] ? 'success' : 'light border' ?>"><?= h($st['texte']) ?></span><?php endif; ?></h2>
        <p class="small text-secondary mb-0"><?= h(implode(' · ', array_filter([$b['adresse'], $b['ville']]))) ?: 'Adresse non renseignée' ?></p>
        <p class="small mb-0">
          <?= boutique_a_gps($b) ? '<span class="text-success">● Position GPS renseignée</span>' : '<span class="text-danger">● Position GPS manquante (pas de carte ni d\'itinéraire)</span>' ?>
          · <?= (int)$b['nb_photos'] ?> photo(s) · <?= $b['retrait'] ? 'Retrait des commandes possible' : 'Pas de retrait' ?>
        </p>
      </div>
      <div class="d-flex flex-wrap gap-1">
        <form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>">
          <button name="action" value="monter" class="btn btn-sm btn-light" <?= $i === 0 ? 'disabled' : '' ?> aria-label="Monter"><?= icon('up', 16) ?></button>
          <button name="action" value="descendre" class="btn btn-sm btn-light" <?= $i === count($rows) - 1 ? 'disabled' : '' ?> aria-label="Descendre"><?= icon('down', 16) ?></button>
          <button name="action" value="actif" class="btn btn-sm btn-outline-secondary"><?= $b['actif'] ? 'Masquer' : 'Afficher' ?></button>
        </form>
        <a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('boutique-edit.php?id=' . $b['id'])) ?>"><?= icon('edit', 16) ?> Modifier</a>
        <form method="post" data-confirm="Supprimer le point de vente « <?= h($b['nom']) ?> » et ses photos ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>">
          <button name="action" value="supprimer" class="btn btn-sm btn-outline-danger" aria-label="Supprimer"><?= icon('trash', 16) ?></button></form>
      </div>
    </div>
  </section>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
