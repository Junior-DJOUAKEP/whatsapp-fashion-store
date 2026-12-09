<?php
require __DIR__ . '/inc/boot.php';
require_permission('pages.gerer');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'ajouter') {
        $libelle = trim((string)($_POST['libelle'] ?? ''));
        $terme = trim((string)($_POST['terme'] ?? '')) ?: $libelle;
        if ($libelle !== '') {
            $ordre = (int)q('SELECT COALESCE(MAX(ordre),0)+10 FROM recherches_populaires')->fetchColumn();
            q('INSERT INTO recherches_populaires (libelle, terme, ordre) VALUES (?,?,?)', [mb_substr($libelle, 0, 80), mb_substr($terme, 0, 80), $ordre]);
            flash('success', '« ' . $libelle . ' » ajoutée.');
        }
    } elseif ($action === 'enregistrer') {
        foreach ((array)($_POST['r'] ?? []) as $id => $r) {
            q('UPDATE recherches_populaires SET libelle = ?, terme = ?, ordre = ?, actif = ? WHERE id = ?',
              [mb_substr(trim((string)$r['libelle']), 0, 80), mb_substr(trim((string)$r['terme']) ?: trim((string)$r['libelle']), 0, 80), (int)$r['ordre'], isset($r['actif']) ? 1 : 0, (int)$id]);
        }
        flash('success', 'Recherches populaires enregistrées.');
    } elseif ($action === 'supprimer') {
        q('DELETE FROM recherches_populaires WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
    }
    redirect(admin_url('recherches.php'));
}
$rows = q('SELECT * FROM recherches_populaires ORDER BY ordre, id')->fetchAll();

$pageTitle = 'Recherches populaires';
require __DIR__ . '/inc/layout-top.php';
?>
<p class="text-secondary">Les pastilles cliquables affichées sur l'accueil et sous la recherche (ex. « Robe de soirée », « Baskets femme »). Un clic lance la recherche du terme.</p>
<form method="post" class="panel mb-4 row g-2 align-items-end">
  <?= csrf_field() ?><input type="hidden" name="action" value="ajouter">
  <div class="col-md-5"><label class="form-label" for="libelle">Texte affiché</label><input class="form-control" id="libelle" name="libelle" required maxlength="80" placeholder="Robe de soirée"></div>
  <div class="col-md-5"><label class="form-label" for="terme">Mot recherché (si différent)</label><input class="form-control" id="terme" name="terme" maxlength="80" placeholder="robe soirée"></div>
  <div class="col-md-2 d-grid"><button class="btn btn-dark">Ajouter</button></div>
</form>
<?php if ($rows): ?>
<form method="post" class="panel p-0">
  <?= csrf_field() ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Texte affiché</th><th>Mot recherché</th><th style="width:90px">Ordre</th><th>Active</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><input class="form-control" name="r[<?= $r['id'] ?>][libelle]" value="<?= h($r['libelle']) ?>" aria-label="Texte affiché"></td>
        <td><input class="form-control" name="r[<?= $r['id'] ?>][terme]" value="<?= h($r['terme']) ?>" aria-label="Mot recherché"></td>
        <td><input class="form-control" type="number" name="r[<?= $r['id'] ?>][ordre]" value="<?= (int)$r['ordre'] ?>" aria-label="Ordre"></td>
        <td><input class="form-check-input" type="checkbox" name="r[<?= $r['id'] ?>][actif]" value="1"<?= checked((bool)$r['actif']) ?> aria-label="Active"></td>
        <td class="text-end"><button class="btn btn-sm btn-outline-danger" name="action" value="supprimer" formnovalidate onclick="this.form.querySelector('[name=id]').value=<?= $r['id'] ?>" aria-label="Supprimer"><?= icon('trash', 16) ?></button></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <input type="hidden" name="id" value="">
  <div class="p-3"><button class="btn btn-dark" name="action" value="enregistrer">Enregistrer les modifications</button></div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
