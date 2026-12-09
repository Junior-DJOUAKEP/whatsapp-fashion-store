<?php
require __DIR__ . '/inc/boot.php';
require_permission('commandes.voir');

$id = (int)($_GET['id'] ?? 0);
$c = q('SELECT c.*, m.libelle AS paiement, z.nom AS zone_nom, bq.nom AS boutique_nom, a.nom AS traitee_par_nom
        FROM commandes c JOIN modes_paiement m ON m.id = c.mode_paiement_id
        LEFT JOIN zones_livraison z ON z.id = c.zone_id LEFT JOIN boutiques bq ON bq.id = c.boutique_id LEFT JOIN admins a ON a.id = c.traitee_par WHERE c.id = ?', [$id])->fetch();
if (!$c) { flash('warning', 'Commande introuvable.'); redirect(admin_url('commandes.php')); }

$statuts = STATUTS_COMMANDE;
$modes   = ['retrait' => 'Retrait en boutique', 'livraison' => 'Livraison à Douala', 'expedition' => 'Expédition'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!can('commandes.traiter')) forbidden();
    $statut = (string)($_POST['statut'] ?? $c['statut']);
    if (!isset($statuts[$statut])) $statut = $c['statut'];
    $frais = int_or_null($_POST['frais_livraison'] ?? null);
    $note = trim((string)($_POST['note_admin'] ?? ''));
    if (isset($_POST['rapide'])) {             // boutons « Confirmer », « Payée »… : seul le statut change
        $frais = $c['frais_livraison'] === null ? null : (int)$c['frais_livraison'];
        $note = (string)$c['note_admin'];
    }
    $sousTotal = (int)$c['sous_total'];
    db()->beginTransaction();
    q('UPDATE commandes SET note_admin = ?, frais_livraison = ?, total = ?, traitee_par = ? WHERE id = ?',
      [$note ?: null, $c['mode_reception'] === 'retrait' ? null : $frais, $sousTotal + ($c['mode_reception'] === 'retrait' ? 0 : (int)$frais), current_admin()['id'], $id]);
    if ($statut !== $c['statut']) commande_changer_statut($c, $statut);
    db()->commit();
    journal('modifier', 'commande', $id, ['statut' => $statut, 'frais' => $frais]);
    $msgStock = '';
    if ($statut !== $c['statut']) {
        $deduit = in_array($statut, STATUTS_STOCK_DEDUIT, true) && !$c['stock_deduit'];
        $remis = !in_array($statut, STATUTS_STOCK_DEDUIT, true) && $c['stock_deduit'];
        $suivi = (int)q('SELECT COUNT(*) FROM commande_lignes l JOIN produits p ON p.id = l.produit_id WHERE l.commande_id = ? AND p.gestion_stock = 1', [$id])->fetchColumn();
        if ($suivi && $deduit) $msgStock = ' Le stock a été mis à jour.';
        if ($suivi && $remis) $msgStock = ' Les pièces ont été remises en stock.';
    }
    flash('success', 'Commande ' . $c['reference'] . ' : ' . $statuts[$statut][0] . '.' . $msgStock);
    redirect(admin_url('commande.php?id=' . $id));
}

$lignes = q('SELECT l.*, p.slug, p.supprime_le FROM commande_lignes l LEFT JOIN produits p ON p.id = l.produit_id WHERE l.commande_id = ? ORDER BY l.id', [$id])->fetchAll();
$tel = preg_replace('/\D/', '', (string)$c['client_telephone']);
if ($tel && strlen($tel) === 9) $tel = '237' . $tel;
[$sl, $sc] = $statuts[$c['statut']];

$pageTitle = 'Commande ' . $c['reference'];
require __DIR__ . '/inc/layout-top.php';
?>
<a href="<?= h(admin_url('commandes.php')) ?>" class="small d-inline-block mb-3">← Toutes les demandes</a>
<div class="row g-4">
  <div class="col-lg-8">
    <section class="panel mb-4">
      <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <h2 class="panel-title mb-0">Articles demandés</h2>
        <span class="badge text-bg-<?= $sc ?> fs-6"><?= $sl ?></span>
      </div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Article</th><th class="text-center">Qté</th><th class="text-end">Prix</th><th class="text-end">Total</th></tr></thead>
          <tbody>
          <?php foreach ($lignes as $l): ?>
            <tr>
              <td><span class="fw-semibold"><?= h($l['nom_produit']) ?></span>
                <div class="small text-secondary"><?= h(implode(' · ', array_filter([$l['couleur'] ? 'Couleur : ' . $l['couleur'] : null, $l['taille'] ? 'Taille : ' . $l['taille'] : null]))) ?></div>
                <?php if ($l['slug'] && !$l['supprime_le']): ?><a class="small" href="<?= h(produit_url(['slug' => $l['slug']])) ?>" target="_blank" rel="noopener">voir l'article</a><?php endif; ?></td>
              <td class="text-center"><?= (int)$l['quantite'] ?></td>
              <td class="text-end text-nowrap"><?= format_prix((int)$l['prix_unitaire']) ?></td>
              <td class="text-end text-nowrap"><?= format_prix((int)$l['prix_unitaire'] * (int)$l['quantite']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr><td colspan="3" class="text-end">Sous-total</td><td class="text-end text-nowrap"><?= format_prix((int)$c['sous_total']) ?></td></tr>
            <?php if ($c['mode_reception'] !== 'retrait'): ?>
              <tr><td colspan="3" class="text-end">Frais de <?= $c['mode_reception'] === 'expedition' ? 'expédition' : 'livraison' ?></td><td class="text-end text-nowrap"><?= $c['frais_livraison'] === null ? 'à confirmer' : format_prix((int)$c['frais_livraison']) ?></td></tr>
            <?php endif; ?>
            <tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end text-nowrap"><?= format_prix((int)$c['total']) ?></td></tr>
          </tfoot>
        </table>
      </div>
    </section>

    <?php if (can('commandes.traiter')):
        $suivant = ['nouvelle' => ['confirmee', 'Confirmer la commande'], 'confirmee' => ['payee', 'Marquer comme payée'], 'payee' => ['livree', 'Marquer comme livrée / retirée']][$c['statut']] ?? null; ?>
    <?php if ($suivant || !in_array($c['statut'], ['annulee', 'livree'], true)): ?>
    <section class="panel mb-4">
      <h2 class="panel-title">Étape suivante</h2>
      <div class="order-steps mb-3">
        <?php foreach (['nouvelle', 'confirmee', 'payee', 'livree'] as $i => $st): $idx = array_search($c['statut'], ['nouvelle', 'confirmee', 'payee', 'livree'], true); ?>
          <span class="order-step<?= $idx !== false && $i <= $idx ? ' done' : '' ?>"><?= $statuts[$st][0] ?></span>
        <?php endforeach; ?>
      </div>
      <form method="post" class="d-flex flex-wrap gap-2">
        <?= csrf_field() ?><input type="hidden" name="rapide" value="1">
        <?php if ($suivant): ?><button class="btn btn-dark" name="statut" value="<?= $suivant[0] ?>"><?= $suivant[1] ?></button><?php endif; ?>
        <?php if ($c['statut'] === 'nouvelle'): ?><button class="btn btn-outline-dark" name="statut" value="payee">Confirmée et déjà payée</button><?php endif; ?>
        <button class="btn btn-outline-danger ms-auto" name="statut" value="annulee" data-confirm="Annuler cette commande ?<?= $c['stock_deduit'] ? ' Les pièces seront remises en stock.' : '' ?>">Annuler la commande</button>
      </form>
      <p class="small text-secondary mt-2 mb-0">« Confirmée » retire les pièces du stock (articles suivis). « Payée » et « Livrée » comptent dans le chiffre d'affaires.</p>
    </section>
    <?php endif; ?>
    <section class="panel">
      <h2 class="panel-title">Traitement</h2>
      <form method="post" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-6">
          <label class="form-label" for="statut">Statut</label>
          <select class="form-select" id="statut" name="statut">
            <?php foreach ($statuts as $k => [$l]): ?><option value="<?= $k ?>"<?= selected($c['statut'] === $k) ?>><?= $l ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php if ($c['mode_reception'] !== 'retrait'): ?>
        <div class="col-md-6">
          <label class="form-label" for="frais_livraison">Frais de <?= $c['mode_reception'] === 'expedition' ? 'expédition' : 'livraison' ?> convenus (FCFA)</label>
          <input class="form-control" id="frais_livraison" name="frais_livraison" type="number" min="0" value="<?= h($c['frais_livraison']) ?>" placeholder="à confirmer">
        </div>
        <?php endif; ?>
        <div class="col-12">
          <label class="form-label" for="note_admin">Note interne (invisible pour le client)</label>
          <textarea class="form-control" id="note_admin" name="note_admin" rows="3" placeholder="ex. Payé par MoMo le 12/12, livreur : Paul"><?= h($c['note_admin']) ?></textarea>
        </div>
        <div class="col-12"><button class="btn btn-dark">Enregistrer</button></div>
      </form>
    </section>
    <?php endif; ?>
  </div>

  <div class="col-lg-4">
    <section class="panel mb-4">
      <h2 class="panel-title">Client</h2>
      <dl class="mb-0 small">
        <dt>Nom</dt><dd><?= h($c['client_nom'] ?: '—') ?></dd>
        <dt>Téléphone</dt><dd><?= h($c['client_telephone'] ?: '—') ?></dd>
        <dt>Réception</dt><dd><?= h($modes[$c['mode_reception']]) ?><?= $c['boutique_nom'] ? ' — ' . h($c['boutique_nom']) : '' ?><?= $c['ville'] ? ' — ' . h($c['ville']) : '' ?><?= $c['quartier_adresse'] ? '<br>' . h($c['quartier_adresse']) : '' ?></dd>
        <dt>Paiement choisi</dt><dd><?= h($c['paiement']) ?></dd>
        <dt>Date</dt><dd><?= h(date('d/m/Y à H:i', strtotime($c['created_at']))) ?></dd>
        <?php if ($c['traitee_par_nom']): ?><dt>Dernière mise à jour</dt><dd><?= h($c['traitee_par_nom']) ?><?= $c['updated_at'] ? ', le ' . h(date('d/m/Y H:i', strtotime($c['updated_at']))) : '' ?></dd><?php endif; ?>
      </dl>
    </section>
    <?php if ($tel): ?>
      <a class="btn btn-success w-100 mb-2" target="_blank" rel="noopener"
         href="https://wa.me/<?= h($tel) ?>?text=<?= rawurlencode('Bonjour ' . ($c['client_nom'] ?: '') . ', merci pour votre commande ' . $c['reference'] . ' chez ' . setting('nom_boutique', '') . '. ') ?>">
        <?= icon('whatsapp', 16) ?> Répondre au client sur WhatsApp</a>
      <a class="btn btn-outline-dark w-100" href="tel:+<?= h($tel) ?>">Appeler</a>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php';
