<?php
/** Alertes « Prévenez-moi du retour en stock ». */
require __DIR__ . '/inc/boot.php';
require_permission('produits.gerer');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $a = q('SELECT a.*, p.nom AS produit_nom, p.slug FROM alertes_stock a JOIN produits p ON p.id = a.produit_id WHERE a.id = ?', [$id])->fetch();
    if ($a && $action === 'prevenir') {
        q('UPDATE alertes_stock SET prevenu_le = NOW() WHERE id = ?', [$id]);
        journal('prevenir', 'alerte_stock', $id, ['produit' => $a['produit_nom'], 'telephone' => $a['telephone']]);
        $variante = implode(', ', array_filter([$a['couleur'], $a['taille'] ? 'taille ' . $a['taille'] : null]));
        $msg = 'Bonjour' . ($a['nom'] ? ' ' . $a['nom'] : '') . ' ! Bonne nouvelle : l\'article « ' . $a['produit_nom'] . ' »' . ($variante ? ' (' . $variante . ')' : '')
             . ' est de nouveau disponible chez ' . setting('nom_boutique', '') . '. ' . produit_url(['slug' => $a['slug']])
             . ($a['produit_couleur_id'] ? '&couleur=' . $a['produit_couleur_id'] : '');
        redirect(whatsapp_link($msg, $a['telephone']));
    }
    if ($a && $action === 'fait')       { q('UPDATE alertes_stock SET prevenu_le = NOW() WHERE id = ?', [$id]); flash('success', 'Marquée comme prévenue.'); }
    if ($a && $action === 'remettre')   { q('UPDATE alertes_stock SET prevenu_le = NULL WHERE id = ?', [$id]); flash('success', 'Remise dans « À prévenir ».'); }
    if ($a && $action === 'supprimer')  { q('DELETE FROM alertes_stock WHERE id = ?', [$id]); flash('success', 'Demande supprimée.'); }
    redirect(admin_url('alertes-stock.php' . (($_POST['vue'] ?? '') === 'historique' ? '?vue=historique' : '')));
}

$vue = ($_GET['vue'] ?? '') === 'historique' ? 'historique' : 'attente';
q('DELETE FROM alertes_stock WHERE prevenu_le < NOW() - INTERVAL 180 DAY');
$rows = q('SELECT a.*, p.nom AS produit_nom, p.slug, p.statut_stock, p.gestion_stock, p.supprime_le,
                  (SELECT miniature FROM produit_images i WHERE i.produit_id = p.id ORDER BY (i.produit_couleur_id <=> a.produit_couleur_id) DESC, i.ordre, i.id LIMIT 1) AS image
           FROM alertes_stock a JOIN produits p ON p.id = a.produit_id
           WHERE p.supprime_le IS NULL AND a.prevenu_le IS ' . ($vue === 'attente' ? 'NULL' : 'NOT NULL') . '
           ORDER BY ' . ($vue === 'attente' ? 'p.nom, a.created_at' : 'a.prevenu_le DESC') . ' LIMIT 500')->fetchAll();

// disponible maintenant ? (taille / couleur précise si le stock réel est suivi)
foreach ($rows as &$r) $r['dispo'] = alerte_disponible($r);
unset($r);
$nbDispo = count(array_filter($rows, fn($r) => $r['dispo']));
$nbAttente = (int)q('SELECT COUNT(*) FROM alertes_stock a JOIN produits p ON p.id = a.produit_id WHERE a.prevenu_le IS NULL AND p.supprime_le IS NULL')->fetchColumn();

$pageTitle = 'Alertes retour en stock';
require __DIR__ . '/inc/layout-top.php';
?>
<p class="text-secondary">Sur un article épuisé, vos clients peuvent laisser leur numéro WhatsApp. Quand l'article revient, cliquez <strong>Prévenir</strong> : WhatsApp s'ouvre avec le message déjà écrit.</p>
<?php if (setting('alerte_stock_actif', '1') !== '1'): ?><div class="alert alert-warning">Le bouton « Prévenez-moi » est désactivé sur le site (Paramètres › Catalogue).</div><?php endif; ?>

<ul class="nav nav-pills gap-2 mb-3">
  <li class="nav-item"><a class="nav-link<?= $vue === 'attente' ? ' active' : '' ?>" href="?">À prévenir <span class="badge text-bg-light"><?= $nbAttente ?></span></a></li>
  <li class="nav-item"><a class="nav-link<?= $vue === 'historique' ? ' active' : '' ?>" href="?vue=historique">Déjà prévenus</a></li>
</ul>

<?php if ($vue === 'attente' && $nbDispo): ?><div class="alert alert-success"><?= $nbDispo ?> client(s) attendent un article <strong>de nouveau disponible</strong> : prévenez-les !</div><?php endif; ?>

<?php if (!$rows): ?>
  <div class="panel text-center py-5 text-secondary"><?= $vue === 'attente' ? 'Aucune demande en attente.' : 'Aucun client prévenu ces 6 derniers mois.' ?></div>
<?php else: ?>
  <div class="panel p-0"><div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Article</th><th>Client</th><th class="d-none d-md-table-cell">Date</th><th>État</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><div class="d-flex align-items-center gap-2">
              <img src="<?= h(img_url($r['image'])) ?>" alt="" width="44" height="54" style="object-fit:cover;border-radius:6px">
              <div><a class="fw-semibold" href="<?= h(admin_url('article-edit.php?id=' . $r['produit_id'])) ?>"><?= h($r['produit_nom']) ?></a>
                <div class="small text-secondary"><?= h(implode(' · ', array_filter([$r['couleur'], $r['taille'] ? 'Taille ' . $r['taille'] : null])) ?: 'Toutes variantes') ?></div></div></div></td>
          <td><?= h($r['nom'] ?: '—') ?><div class="small text-secondary"><?= h(tel_affiche($r['telephone'])) ?></div></td>
          <td class="d-none d-md-table-cell small"><?= h(date('d/m/Y', strtotime($vue === 'attente' ? $r['created_at'] : $r['prevenu_le']))) ?></td>
          <td><?php if ($vue === 'historique'): ?><span class="badge text-bg-secondary">Prévenu</span>
              <?php elseif ($r['dispo']): ?><span class="badge text-bg-success">De retour</span>
              <?php else: ?><span class="badge text-bg-light">Toujours épuisé</span><?php endif; ?></td>
          <td class="text-end text-nowrap">
            <?php if ($vue === 'attente'): ?>
              <form method="post" class="d-inline" target="_blank" data-reload>
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="prevenir">
                <button class="btn btn-sm <?= $r['dispo'] ? 'btn-success' : 'btn-outline-success' ?>"><?= icon('whatsapp', 14) ?> Prévenir</button>
              </form>
              <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button class="btn btn-sm btn-light" name="action" value="fait" title="Marquer comme prévenu sans ouvrir WhatsApp">✓</button>
                <button class="btn btn-sm btn-light text-danger" name="action" value="supprimer" title="Supprimer" data-confirm="Supprimer cette demande ?"><?= icon('trash', 14) ?></button></form>
            <?php else: ?>
              <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="vue" value="historique">
                <button class="btn btn-sm btn-light" name="action" value="remettre">Remettre à prévenir</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div></div>
<?php endif; ?>
<?php $extraScripts = "<script>document.querySelectorAll('form[data-reload]').forEach(function(f){f.addEventListener('submit',function(){setTimeout(function(){location.reload();},1500);});});</script>";
require __DIR__ . '/inc/layout-bottom.php';
