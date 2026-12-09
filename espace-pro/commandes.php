<?php
require __DIR__ . '/inc/boot.php';
require_permission('commandes.voir');

$statuts = STATUTS_COMMANDE;
$modes   = ['retrait' => 'Retrait en boutique', 'livraison' => 'Livraison Douala', 'expedition' => 'Expédition'];

$f = ['statut' => (string)($_GET['statut'] ?? ''), 'q' => trim((string)($_GET['q'] ?? '')), 'mode' => (string)($_GET['mode'] ?? '')];
$where = ['1=1']; $params = [];
if (isset($statuts[$f['statut']])) { $where[] = 'c.statut = ?'; $params[] = $f['statut']; }
if (isset($modes[$f['mode']]))     { $where[] = 'c.mode_reception = ?'; $params[] = $f['mode']; }
if ($f['q'] !== '') {
    $chiffres = preg_replace('/\D/', '', $f['q']);
    $where[] = '(c.reference LIKE ? OR c.client_nom LIKE ? OR c.client_telephone LIKE ?' . ($chiffres !== '' ? ' OR c.client_tel_norm LIKE ?' : '') . ')';
    array_push($params, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%");
    if ($chiffres !== '') $params[] = '%' . $chiffres . '%';
}
$w = implode(' AND ', $where);

$total = (int)q("SELECT COUNT(*) FROM commandes c WHERE $w", $params)->fetchColumn();
$parPage = 30;
$page = max(1, min((int)($_GET['page'] ?? 1), max(1, (int)ceil($total / $parPage))));
$rows = q("SELECT c.*, m.libelle AS paiement, (SELECT SUM(quantite) FROM commande_lignes l WHERE l.commande_id = c.id) AS nb_articles
           FROM commandes c JOIN modes_paiement m ON m.id = c.mode_paiement_id
           WHERE $w ORDER BY c.id DESC LIMIT $parPage OFFSET " . (($page - 1) * $parPage), $params)->fetchAll();
$compteurs = array_column(q('SELECT statut, COUNT(*) n FROM commandes GROUP BY statut')->fetchAll(), 'n', 'statut');

$pageTitle = 'Demandes de commande';
require __DIR__ . '/inc/layout-top.php';
?>
<p class="text-secondary">Chaque fois qu'un client clique « Envoyer ma commande sur WhatsApp », sa demande est enregistrée ici, même si le message WhatsApp n'est finalement pas envoyé.</p>

<ul class="nav nav-pills gap-2 mb-3 flex-wrap">
  <li class="nav-item"><a class="nav-link<?= $f['statut'] === '' ? ' active' : '' ?>" href="?">Toutes</a></li>
  <?php foreach ($statuts as $k => [$l]): ?>
    <li class="nav-item"><a class="nav-link<?= $f['statut'] === $k ? ' active' : '' ?>" href="?statut=<?= $k ?>"><?= $l ?> <span class="badge text-bg-light"><?= (int)($compteurs[$k] ?? 0) ?></span></a></li>
  <?php endforeach; ?>
</ul>

<form class="panel mb-3 row g-2 align-items-end" method="get">
  <input type="hidden" name="statut" value="<?= h($f['statut']) ?>">
  <div class="col-12 col-md-6"><label class="form-label small" for="q">Rechercher</label><input class="form-control" id="q" name="q" value="<?= h($f['q']) ?>" placeholder="Référence, nom ou téléphone"></div>
  <div class="col-8 col-md-4"><label class="form-label small" for="mode">Réception</label>
    <select class="form-select" id="mode" name="mode"><option value="">Toutes</option>
      <?php foreach ($modes as $k => $l): ?><option value="<?= $k ?>"<?= selected($f['mode'] === $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="col-4 col-md-2 d-grid"><button class="btn btn-dark">OK</button></div>
</form>

<?php if (!$rows): ?>
  <div class="panel text-center py-5 text-secondary">Aucune demande de commande.</div>
<?php else: ?>
  <div class="panel p-0"><div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Référence</th><th>Client</th><th class="d-none d-lg-table-cell">Réception / paiement</th><th class="text-end">Total</th><th>Statut</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c): [$sl, $sc] = $statuts[$c['statut']]; ?>
        <tr>
          <td><a class="fw-semibold" href="<?= h(admin_url('commande.php?id=' . $c['id'])) ?>"><?= h($c['reference']) ?></a>
            <div class="small text-secondary"><?= h(date('d/m/Y H:i', strtotime($c['created_at']))) ?> · <?= (int)$c['nb_articles'] ?> art.</div></td>
          <td><?= h($c['client_nom'] ?: '—') ?><div class="small text-secondary"><?= h($c['client_telephone'] ?: '') ?></div></td>
          <td class="d-none d-lg-table-cell small"><?= h($modes[$c['mode_reception']]) ?><?= $c['ville'] ? ' — ' . h($c['ville']) : '' ?><br><span class="text-secondary"><?= h($c['paiement']) ?></span></td>
          <td class="text-end text-nowrap fw-semibold"><?= format_prix((int)$c['total']) ?><?= $c['frais_livraison'] === null && $c['mode_reception'] !== 'retrait' ? '<div class="small text-secondary fw-normal">+ frais à confirmer</div>' : '' ?></td>
          <td><span class="badge text-bg-<?= $sc ?>"><?= $sl ?></span></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('commande.php?id=' . $c['id'])) ?>">Ouvrir</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div></div>
  <div class="mt-3"><?= pagination($page, (int)ceil($total / $parPage), array_filter($f)) ?></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
