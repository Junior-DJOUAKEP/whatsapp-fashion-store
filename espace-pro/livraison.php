<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'zones') {
        foreach ((array)($_POST['z'] ?? []) as $id => $z) {
            $nom = trim((string)$z['nom']);
            if ($nom === '') continue;
            q('UPDATE zones_livraison SET nom=?, type=?, frais=?, delai=?, actif=?, ordre=? WHERE id=?',
              [mb_substr($nom, 0, 100), ($z['type'] ?? '') === 'expedition' ? 'expedition' : 'livraison', int_or_null($z['frais'] ?? null),
               trim((string)($z['delai'] ?? '')) ?: null, isset($z['actif']) ? 1 : 0, (int)($z['ordre'] ?? 0), (int)$id]);
        }
        if (trim((string)($_POST['new_nom'] ?? '')) !== '') {
            q('INSERT INTO zones_livraison (nom, type, frais, delai, ordre) VALUES (?,?,?,?,?)',
              [mb_substr(trim($_POST['new_nom']), 0, 100), ($_POST['new_type'] ?? '') === 'expedition' ? 'expedition' : 'livraison',
               int_or_null($_POST['new_frais'] ?? null), trim((string)($_POST['new_delai'] ?? '')) ?: null, 99]);
        }
        setting_set('texte_livraison', trim((string)($_POST['texte_livraison'] ?? '')));
        journal('modifier', 'livraison');
        flash('success', 'Livraison et expédition enregistrées.');
    } elseif ($action === 'supprimer_zone') {
        $id = (int)($_POST['zone_id'] ?? 0);
        if (q('SELECT COUNT(*) FROM zones_livraison')->fetchColumn() > 1) { q('DELETE FROM zones_livraison WHERE id = ?', [$id]); flash('success', 'Zone supprimée.'); }
    } elseif ($action === 'paiements') {
        foreach ((array)($_POST['m'] ?? []) as $id => $m) {
            $lib = trim((string)$m['libelle']);
            if ($lib === '') continue;
            q('UPDATE modes_paiement SET libelle=?, autorise_retrait=?, autorise_livraison=?, autorise_expedition=?, actif=?, ordre=? WHERE id=?',
              [mb_substr($lib, 0, 100), isset($m['retrait']) ? 1 : 0, isset($m['livraison']) ? 1 : 0, isset($m['expedition']) ? 1 : 0, isset($m['actif']) ? 1 : 0, (int)$m['ordre'], (int)$id]);
        }
        journal('modifier', 'paiement');
        flash('success', 'Modes de paiement enregistrés.');
    }
    redirect(admin_url('livraison.php'));
}

$zones = q('SELECT * FROM zones_livraison ORDER BY ordre, id')->fetchAll();
$modes = q('SELECT * FROM modes_paiement ORDER BY ordre, id')->fetchAll();
$pageTitle = 'Livraison et paiement';
require __DIR__ . '/inc/layout-top.php';
?>
<form method="post" class="panel mb-4">
  <?= csrf_field() ?><input type="hidden" name="action" value="zones"><input type="hidden" name="zone_id" value="">
  <h2 class="panel-title">Zones de livraison et d'expédition</h2>
  <p class="small text-secondary">Frais laissés vides = « à confirmer sur WhatsApp ». Sinon le montant est ajouté automatiquement au total. Vous pouvez créer plusieurs zones (ex. « Douala centre », « Douala périphérie »).</p>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Nom affiché au client</th><th>Type</th><th>Frais (FCFA)</th><th>Délai</th><th style="width:80px">Ordre</th><th>Active</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($zones as $z): ?>
      <tr>
        <td><input class="form-control" name="z[<?= $z['id'] ?>][nom]" value="<?= h($z['nom']) ?>" aria-label="Nom"></td>
        <td><select class="form-select" name="z[<?= $z['id'] ?>][type]" aria-label="Type"><option value="livraison"<?= selected($z['type'] === 'livraison') ?>>Livraison (Douala)</option><option value="expedition"<?= selected($z['type'] === 'expedition') ?>>Expédition (autres villes)</option></select></td>
        <td><input class="form-control" type="number" min="0" name="z[<?= $z['id'] ?>][frais]" value="<?= h($z['frais']) ?>" placeholder="à confirmer" aria-label="Frais"></td>
        <td><input class="form-control" name="z[<?= $z['id'] ?>][delai]" value="<?= h($z['delai']) ?>" placeholder="ex. 24 h" aria-label="Délai"></td>
        <td><input class="form-control" type="number" name="z[<?= $z['id'] ?>][ordre]" value="<?= (int)$z['ordre'] ?>" aria-label="Ordre"></td>
        <td><input class="form-check-input" type="checkbox" name="z[<?= $z['id'] ?>][actif]" value="1"<?= checked((bool)$z['actif']) ?> aria-label="Active"></td>
        <td><?php if (count($zones) > 1): ?><button class="btn btn-sm btn-outline-danger" name="action" value="supprimer_zone" data-confirm="Supprimer cette zone ?" onclick="this.form.zone_id.value=<?= $z['id'] ?>" aria-label="Supprimer"><?= icon('trash', 16) ?></button><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
      <tr class="table-light">
        <td><input class="form-control" name="new_nom" placeholder="+ Nouvelle zone" aria-label="Nouvelle zone"></td>
        <td><select class="form-select" name="new_type" aria-label="Type"><option value="livraison">Livraison (Douala)</option><option value="expedition">Expédition (autres villes)</option></select></td>
        <td><input class="form-control" type="number" min="0" name="new_frais" placeholder="à confirmer" aria-label="Frais"></td>
        <td><input class="form-control" name="new_delai" aria-label="Délai"></td><td colspan="3"></td>
      </tr>
    </tbody>
  </table></div>
  <label class="form-label" for="texte_livraison">Texte d'information livraison (fiche produit, panier, bandeau)</label>
  <textarea class="form-control mb-3" id="texte_livraison" name="texte_livraison" rows="2"><?= h(setting('texte_livraison', '')) ?></textarea>
  <button class="btn btn-dark">Enregistrer</button>
</form>

<form method="post" class="panel">
  <?= csrf_field() ?><input type="hidden" name="action" value="paiements">
  <h2 class="panel-title">Modes de paiement</h2>
  <p class="small text-secondary">Cochez pour quel mode de réception chaque paiement est proposé. Le client ne voit que les options compatibles avec son choix.</p>
  <div class="table-responsive"><table class="table align-middle mb-3">
    <thead><tr><th>Libellé affiché</th><th class="text-center">Retrait boutique</th><th class="text-center">Livraison Douala</th><th class="text-center">Expédition</th><th style="width:80px">Ordre</th><th>Actif</th></tr></thead>
    <tbody>
    <?php foreach ($modes as $m): ?>
      <tr>
        <td><input class="form-control" name="m[<?= $m['id'] ?>][libelle]" value="<?= h($m['libelle']) ?>" aria-label="Libellé"></td>
        <?php foreach (['retrait', 'livraison', 'expedition'] as $k): ?>
          <td class="text-center"><input class="form-check-input" type="checkbox" name="m[<?= $m['id'] ?>][<?= $k ?>]" value="1"<?= checked((bool)$m['autorise_' . $k]) ?> aria-label="<?= $k ?>"></td>
        <?php endforeach; ?>
        <td><input class="form-control" type="number" name="m[<?= $m['id'] ?>][ordre]" value="<?= (int)$m['ordre'] ?>" aria-label="Ordre"></td>
        <td><input class="form-check-input" type="checkbox" name="m[<?= $m['id'] ?>][actif]" value="1"<?= checked((bool)$m['actif']) ?> aria-label="Actif"></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <button class="btn btn-dark">Enregistrer</button>
</form>
<?php require __DIR__ . '/inc/layout-bottom.php';
