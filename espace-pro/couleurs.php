<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

$familles = ['noir' => 'Noir', 'blanc' => 'Blanc', 'gris' => 'Gris', 'beige' => 'Beige', 'marron' => 'Marron', 'rouge' => 'Rouge', 'rose' => 'Rose',
             'orange' => 'Orange', 'jaune' => 'Jaune', 'vert' => 'Vert', 'bleu' => 'Bleu', 'violet' => 'Violet', 'multi' => 'Multicolore / motif'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nom = trim((string)($_POST['nom'] ?? ''));
    $hex = strtoupper((string)($_POST['code_hex'] ?? ''));
    $fam = isset($familles[$_POST['famille'] ?? '']) ? $_POST['famille'] : 'multi';
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'actif') {
        q('UPDATE couleurs SET actif = 1 - actif WHERE id = ?', [$id]);
    } elseif ($nom === '' || !preg_match('/^#[0-9A-F]{6}$/', $hex)) {
        flash('danger', 'Nom et couleur obligatoires.');
    } elseif (q('SELECT 1 FROM couleurs WHERE nom = ? AND id <> ?', [$nom, $id])->fetchColumn()) {
        flash('danger', 'La couleur « ' . $nom . ' » existe déjà.');
    } elseif ($id) {
        q('UPDATE couleurs SET nom = ?, code_hex = ?, famille = ? WHERE id = ?', [$nom, $hex, $fam, $id]);
        flash('success', 'Couleur modifiée (tous les articles qui l\'utilisent suivent).');
    } else {
        q('INSERT INTO couleurs (nom, code_hex, famille) VALUES (?,?,?)', [$nom, $hex, $fam]);
        flash('success', 'Couleur « ' . $nom . ' » ajoutée : elle est maintenant proposée dans les articles.');
    }
    journal('modifier', 'couleur', $id ?: null, ['nom' => $nom, 'hex' => $hex]);
    redirect(admin_url('couleurs.php'));
}

$rows = q('SELECT c.*, (SELECT COUNT(*) FROM produit_couleurs pc WHERE pc.couleur_id = c.id) AS nb
           FROM couleurs c ORDER BY FIELD(famille,"' . implode('","', array_keys($familles)) . '"), nom')->fetchAll();
$edit = isset($_GET['id']) ? q('SELECT * FROM couleurs WHERE id = ?', [(int)$_GET['id']])->fetch() : null;

$pageTitle = 'Couleurs';
require __DIR__ . '/inc/layout-top.php';
?>
<div class="row g-4">
  <div class="col-lg-4">
    <form method="post" class="panel sticky-lg-top" style="top:84px">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <h2 class="panel-title"><?= $edit ? 'Modifier la couleur' : 'Ajouter une couleur' ?></h2>
      <div class="mb-3"><label class="form-label" for="nom">Nom</label><input class="form-control" id="nom" name="nom" maxlength="60" required value="<?= h($edit['nom'] ?? '') ?>" placeholder="ex. Vert jade"></div>
      <div class="mb-3"><label class="form-label" for="code_hex">Teinte de la pastille</label><input class="form-control form-control-color" type="color" id="code_hex" name="code_hex" value="<?= h($edit['code_hex'] ?? '#888888') ?>"></div>
      <div class="mb-3"><label class="form-label" for="famille">Famille (sert au filtre du site)</label>
        <select class="form-select" id="famille" name="famille"><?php foreach ($familles as $k => $l): ?><option value="<?= $k ?>"<?= selected(($edit['famille'] ?? '') === $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <button class="btn btn-dark"><?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
      <?php if ($edit): ?><a href="<?= h(admin_url('couleurs.php')) ?>" class="btn btn-light">Annuler</a><?php endif; ?>
    </form>
  </div>
  <div class="col-lg-8">
    <div class="panel p-0"><div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Couleur</th><th>Famille</th><th class="text-center">Articles</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $c): ?>
          <tr class="<?= $c['actif'] ? '' : 'opacity-50' ?>">
            <td><span class="swatch me-2" style="background:<?= h($c['code_hex']) ?>"></span><?= h($c['nom']) ?></td>
            <td class="small"><?= h($familles[$c['famille']] ?? $c['famille']) ?></td>
            <td class="text-center"><?= (int)$c['nb'] ?></td>
            <td class="text-end"><div class="d-inline-flex gap-1">
              <a class="btn btn-sm btn-outline-dark" href="?id=<?= $c['id'] ?>" aria-label="Modifier"><?= icon('edit', 16) ?></a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button name="action" value="actif" class="btn btn-sm btn-light"><?= $c['actif'] ? 'Masquer' : 'Réactiver' ?></button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php';
