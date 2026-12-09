<?php
require __DIR__ . '/inc/boot.php';
$admin = require_login();
run_daily_tasks();

$nouveauteJours = setting_int('nouveaute_jours', 7);
$s = q("SELECT
    SUM(statut = 'publie')                                                           AS publies,
    SUM(statut = 'brouillon')                                                        AS brouillons,
    SUM(statut = 'publie' AND publie_le >= NOW() - INTERVAL COALESCE(nouveaute_jours, ?) DAY) AS nouveautes,
    SUM(prix_promo IS NOT NULL AND (promo_debut IS NULL OR promo_debut <= NOW()) AND (promo_fin IS NULL OR promo_fin >= NOW())) AS soldes,
    SUM(statut_stock = 'rupture')                                                    AS ruptures
  FROM produits WHERE supprime_le IS NULL", [$nouveauteJours])->fetch();
$corbeille  = (int)q('SELECT (SELECT COUNT(*) FROM produits WHERE supprime_le IS NOT NULL) + (SELECT COUNT(*) FROM categories WHERE supprime_le IS NOT NULL)')->fetchColumn();
$cmdNew     = (int)q("SELECT COUNT(*) FROM commandes WHERE statut = 'nouvelle'")->fetchColumn();
$cmdMois    = q("SELECT COUNT(*) n, COALESCE(SUM(total),0) t FROM commandes WHERE statut <> 'annulee' AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')")->fetch();
$dernieres  = can('commandes.voir') ? q('SELECT reference, client_nom, mode_reception, total, statut, created_at FROM commandes ORDER BY id DESC LIMIT 6')->fetchAll() : [];
$caIn = "'" . implode("','", STATUTS_CA) . "'";
$caMois     = (int)q("SELECT COALESCE(SUM(total),0) FROM commandes WHERE statut IN ($caIn) AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')")->fetchColumn();
$caPrec     = (int)q("SELECT COALESCE(SUM(total),0) FROM commandes WHERE statut IN ($caIn) AND created_at >= DATE_FORMAT(NOW() - INTERVAL 1 MONTH, '%Y-%m-01') AND created_at < DATE_FORMAT(NOW(), '%Y-%m-01')")->fetchColumn();
$caMoisList = [];
for ($i = 5; $i >= 0; $i--) $caMoisList[date('Y-m', strtotime("first day of -$i month"))] = 0;
foreach (q("SELECT DATE_FORMAT(created_at, '%Y-%m') m, SUM(total) t FROM commandes WHERE statut IN ($caIn) AND created_at >= DATE_FORMAT(NOW() - INTERVAL 5 MONTH, '%Y-%m-01') GROUP BY m") as $r) {
    if (isset($caMoisList[$r['m']])) $caMoisList[$r['m']] = (int)$r['t'];
}
$topVentes  = can('statistiques.voir') ? q("SELECT l.nom_produit, SUM(l.quantite) qte, SUM(l.quantite * l.prix_unitaire) montant FROM commande_lignes l JOIN commandes c ON c.id = l.commande_id
                 WHERE c.statut IN ('confirmee','payee','livree') AND c.created_at >= NOW() - INTERVAL 30 DAY GROUP BY l.produit_id, l.nom_produit ORDER BY qte DESC, montant DESC LIMIT 5")->fetchAll() : [];
$alertesAttente = (int)q('SELECT COUNT(*) FROM alertes_stock a JOIN produits p ON p.id = a.produit_id WHERE a.prevenu_le IS NULL AND p.supprime_le IS NULL')->fetchColumn();
$alertesDispo   = alertes_a_prevenir();
$topVues    = can('statistiques.voir') ? q("SELECT nom, vues, clics_whatsapp FROM produits WHERE supprime_le IS NULL AND statut = 'publie' ORDER BY vues DESC LIMIT 5")->fetchAll() : [];

// Points à régler
$alertes = [];
if (is_super_admin()) {
    if (!setting('whatsapp_numero')) $alertes[] = ['danger', 'Le numéro WhatsApp de la boutique n\'est pas renseigné : les clients ne peuvent pas commander.', 'Paramètres › Contact'];
    if (is_file(ROOT_PATH . '/install.php')) $alertes[] = ['warning', 'Le fichier install.php est encore sur le serveur. Supprimez-le dans le Gestionnaire de fichiers de cPanel.', null];
    if (!q('SELECT COUNT(*) FROM zones_livraison WHERE actif = 1 AND frais IS NOT NULL')->fetchColumn())
        $alertes[] = ['info', 'Les frais de livraison et d\'expédition ne sont pas encore fixés : ils s\'affichent « à confirmer sur WhatsApp ».', 'Livraison et paiement'];
    $sansGps = (int)q('SELECT COUNT(*) FROM boutiques WHERE actif = 1 AND (latitude IS NULL OR longitude IS NULL)')->fetchColumn();
    if ($sansGps) $alertes[] = ['info', 'Position GPS manquante pour ' . $sansGps . ' point(s) de vente : la carte et le bouton « Itinéraire » ne s\'affichent pas encore.', 'Points de vente'];
    if (setting('maintenance') === '1') $alertes[] = ['warning', 'Le mode maintenance est activé : les visiteurs voient « Bientôt de retour ».', 'Paramètres'];
}
if ($alertesDispo && can('produits.gerer'))
    $alertes[] = ['success', $alertesDispo . ' client(s) attendent un article qui est de nouveau disponible : prévenez-les en un clic.', 'Alertes retour en stock'];
if (!(int)q('SELECT COUNT(*) FROM categories WHERE supprime_le IS NULL')->fetchColumn() && can('categories.gerer'))
    $alertes[] = ['info', 'Commencez par créer vos univers (Femme, Homme, Enfant…) et leurs catégories, puis ajoutez vos articles.', 'Catégories'];

$statuts = STATUTS_COMMANDE;
$modes   = ['retrait' => 'Retrait boutique', 'livraison' => 'Livraison Douala', 'expedition' => 'Expédition'];

$pageTitle = 'Tableau de bord';
require __DIR__ . '/inc/layout-top.php';
?>
<p class="text-secondary mb-4">Bonjour <?= h($admin['nom']) ?></p>

<?php foreach ($alertes as [$type, $msg, $where]): ?>
  <div class="alert alert-<?= $type ?> d-flex gap-2 align-items-start">
    <span class="mt-1"><?= icon('alert', 16) ?></span>
    <div><?= h($msg) ?><?php if ($where): ?> <span class="small text-body-secondary">(<?= h($where) ?>)</span><?php endif; ?></div>
  </div>
<?php endforeach; ?>

<div class="row g-3 mb-4">
  <?php
  $cards = [
      ['Articles en ligne', (int)$s['publies'], ((int)$s['brouillons']) . ' brouillon(s)', 'produits.voir'],
      ['Nouveautés',        (int)$s['nouveautes'], 'badge actif (' . $nouveauteJours . ' j par défaut)', 'produits.voir'],
      ['En solde',          (int)$s['soldes'], 'promotions en cours', 'produits.voir'],
      ['En rupture',        (int)$s['ruptures'], 'à réapprovisionner', 'produits.voir'],
      ['Commandes à traiter', $cmdNew, 'statut « Nouvelle »', 'commandes.voir'],
      ['Demandes ce mois-ci', (int)$cmdMois['n'], format_prix((int)$cmdMois['t']) . ' demandés', 'commandes.voir'],
      ['Chiffre d\'affaires du mois', null, 'payé ou livré · mois dernier : ' . format_prix($caPrec), 'statistiques.voir', format_prix($caMois)],
      ['Alertes retour en stock', $alertesAttente, $alertesDispo ? $alertesDispo . ' à prévenir maintenant' : 'clients en attente', 'produits.gerer'],
      ['Corbeille',         $corbeille, 'vidée auto. après ' . setting_int('corbeille_jours', 30) . ' j', 'corbeille.restaurer'],
  ];
  foreach ($cards as $card): [$label, $val, $sub, $perm] = $card; $txt = $card[4] ?? null;
      if (!can($perm)) continue; ?>
    <div class="col-6 col-md-4 col-xl-3">
      <div class="stat-card">
        <p class="stat-label"><?= h($label) ?></p>
        <p class="stat-value<?= $txt ? ' stat-value-sm' : '' ?>"><?= $txt !== null ? h($txt) : number_format($val, 0, ',', ' ') ?></p>
        <p class="stat-sub"><?= h($sub) ?></p>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-4">
  <?php if (can('commandes.voir')): ?>
  <div class="col-xl-7">
    <section class="panel h-100">
      <h2 class="panel-title">Dernières demandes de commande</h2>
      <?php if (!$dernieres): ?>
        <p class="text-secondary mb-0">Aucune demande pour l'instant. Elles apparaîtront ici dès qu'un client cliquera sur « Commander via WhatsApp ».</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead><tr><th>Réf.</th><th>Client</th><th class="d-none d-md-table-cell">Réception</th><th class="text-end">Total</th><th>Statut</th></tr></thead>
            <tbody>
            <?php foreach ($dernieres as $c): [$lbl, $cls] = $statuts[$c['statut']]; ?>
              <tr>
                <td class="fw-semibold"><?= h($c['reference']) ?><div class="small text-secondary"><?= h(date('d/m H:i', strtotime($c['created_at']))) ?></div></td>
                <td><?= h($c['client_nom'] ?: '—') ?></td>
                <td class="d-none d-md-table-cell"><?= h($modes[$c['mode_reception']]) ?></td>
                <td class="text-end text-nowrap"><?= format_prix((int)$c['total']) ?></td>
                <td><span class="badge text-bg-<?= $cls ?>"><?= $lbl ?></span></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>
  <?php endif; ?>

  <?php if (can('statistiques.voir')): $maxCa = max(1, max($caMoisList)); $moisFr = ['01'=>'janv.','02'=>'févr.','03'=>'mars','04'=>'avr.','05'=>'mai','06'=>'juin','07'=>'juil.','08'=>'août','09'=>'sept.','10'=>'oct.','11'=>'nov.','12'=>'déc.']; ?>
  <div class="col-xl-5">
    <section class="panel h-100">
      <h2 class="panel-title">Meilleures ventes (30 jours)</h2>
      <?php if (!$topVentes): ?>
        <p class="text-secondary mb-0">Les articles les plus vendus s'afficheront ici dès vos premières commandes confirmées.</p>
      <?php else: ?>
        <ol class="mb-0 ps-3">
          <?php foreach ($topVentes as $v): ?>
            <li class="py-2 border-bottom"><div class="d-flex justify-content-between gap-3"><span class="text-truncate"><?= h($v['nom_produit']) ?></span>
              <span class="text-nowrap small"><strong><?= (int)$v['qte'] ?></strong> vendu(s) · <?= format_prix((int)$v['montant']) ?></span></div></li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-xl-7">
    <section class="panel h-100">
      <h2 class="panel-title">Chiffre d'affaires — 6 derniers mois</h2>
      <div class="ca-bars" role="img" aria-label="Chiffre d'affaires des 6 derniers mois">
        <?php foreach ($caMoisList as $m => $t): ?>
          <div class="ca-bar"><span class="ca-val"><?= $t ? number_format($t / 1000, 0, ',', ' ') . ' k' : '0' ?></span><span class="ca-fill" style="height:<?= max(2, round($t / $maxCa * 100)) ?>%"></span><span class="ca-lbl"><?= $moisFr[substr($m, 5)] ?></span></div>
        <?php endforeach; ?>
      </div>
      <p class="small text-secondary mb-0 mt-2">Commandes « Payée » ou « Livrée », en milliers de FCFA.</p>
    </section>
  </div>
  <div class="col-xl-5">
    <section class="panel h-100">
      <h2 class="panel-title">Articles les plus vus</h2>
      <?php if (!$topVues): ?>
        <p class="text-secondary mb-0">Pas encore de statistiques : ajoutez des articles pour suivre leurs vues et leurs clics WhatsApp.</p>
      <?php else: ?>
        <ul class="list-unstyled mb-0">
          <?php foreach ($topVues as $p): ?>
            <li class="d-flex justify-content-between gap-3 py-2 border-bottom">
              <span class="text-truncate"><?= h($p['nom']) ?></span>
              <span class="text-nowrap small text-secondary"><?= icon('eye', 14) ?> <?= (int)$p['vues'] ?> · <?= icon('whatsapp', 14) ?> <?= (int)$p['clics_whatsapp'] ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/layout-bottom.php';
