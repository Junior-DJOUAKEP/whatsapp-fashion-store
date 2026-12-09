<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

$actions = ['creer' => 'Création', 'modifier' => 'Modification', 'supprimer' => 'Mise à la corbeille / suppression', 'restaurer' => 'Restauration',
            'supprimer_definitivement' => 'Suppression définitive', 'purge_auto' => 'Vidage automatique', 'connexion' => 'Connexion', 'deconnexion' => 'Déconnexion',
            'publier' => 'Publication', 'brouillon' => 'Passage en brouillon', 'solde' => 'Mise en solde', 'retirer_solde' => 'Solde retiré', 'corbeille' => 'Mise à la corbeille',
            'deplacer' => 'Déplacement', 'stock' => 'Stock', 'dupliquer' => 'Duplication', 'avant' => 'Mise en avant', 'pas_avant' => 'Retrait de l\'accueil',
            'nouveaute' => 'Badge relancé', 'modifier_mdp' => 'Mot de passe changé', 'reinitialiser_mdp' => 'Mot de passe réinitialisé', 'sauvegarde' => 'Sauvegarde'];
$entites = ['produit' => 'Article', 'categorie' => 'Catégorie', 'commande' => 'Commande', 'admin' => 'Compte', 'parametres' => 'Paramètres', 'banniere' => 'Bannière',
            'page' => 'Page', 'livraison' => 'Livraison', 'paiement' => 'Paiement', 'couleur' => 'Couleur', 'corbeille' => 'Corbeille', 'base' => 'Base de données', 'boutique' => 'Point de vente', 'menu' => 'Menu du site'];

$f = ['admin' => (int)($_GET['admin'] ?? 0), 'entite' => (string)($_GET['entite'] ?? '')];
$where = ['1=1']; $params = [];
if ($f['admin']) { $where[] = 'j.admin_id = ?'; $params[] = $f['admin']; }
if (isset($entites[$f['entite']])) { $where[] = 'j.entite = ?'; $params[] = $f['entite']; }
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM journal_activite j WHERE $w", $params)->fetchColumn();
$parPage = 50;
$page = max(1, min((int)($_GET['page'] ?? 1), max(1, (int)ceil($total / $parPage))));
$rows = q("SELECT j.*, a.nom FROM journal_activite j LEFT JOIN admins a ON a.id = j.admin_id WHERE $w ORDER BY j.id DESC LIMIT $parPage OFFSET " . (($page - 1) * $parPage), $params)->fetchAll();
$admins = q('SELECT id, nom FROM admins ORDER BY nom')->fetchAll();

$pageTitle = 'Journal d\'activité';
require __DIR__ . '/inc/layout-top.php';
?>
<p class="text-secondary">Qui a fait quoi, et quand. Utile si un prix ou un article a changé sans que vous sachiez pourquoi.</p>
<form class="panel mb-3 row g-2 align-items-end" method="get">
  <div class="col-6 col-md-4"><label class="form-label small" for="admin">Personne</label><select class="form-select" id="admin" name="admin"><option value="">Tout le monde</option><?php foreach ($admins as $a): ?><option value="<?= $a['id'] ?>"<?= selected($f['admin'] === (int)$a['id']) ?>><?= h($a['nom']) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-4"><label class="form-label small" for="entite">Élément</label><select class="form-select" id="entite" name="entite"><option value="">Tous</option><?php foreach ($entites as $k => $l): ?><option value="<?= $k ?>"<?= selected($f['entite'] === $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="col-12 col-md-2 d-grid"><button class="btn btn-dark">Filtrer</button></div>
</form>
<div class="panel p-0"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>Date</th><th>Personne</th><th>Action</th><th class="d-none d-md-table-cell">Détails</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $d = $r['details'] ? json_decode($r['details'], true) : null;
        $txt = '';
        if (is_array($d)) { $parts = []; foreach ($d as $k => $v) { if (is_array($v)) $v = count($v) . ' élément(s)'; $parts[] = $k . ' : ' . (is_scalar($v) || $v === null ? (string)$v : ''); } $txt = implode(' · ', $parts); } ?>
      <tr>
        <td class="text-nowrap small"><?= h(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
        <td class="small"><?= h($r['nom'] ?? ($r['ip'] === 'auto' ? 'Automatique' : '—')) ?></td>
        <td class="small"><strong><?= h($actions[$r['action']] ?? $r['action']) ?></strong> · <?= h($entites[$r['entite']] ?? $r['entite']) ?><?= $r['entite_id'] ? ' #' . (int)$r['entite_id'] : '' ?></td>
        <td class="d-none d-md-table-cell small text-secondary text-truncate" style="max-width:420px" title="<?= h($txt) ?>"><?= h($txt) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div></div>
<div class="mt-3"><?= pagination($page, (int)ceil($total / $parPage), array_filter($f)) ?></div>
<?php require __DIR__ . '/inc/layout-bottom.php';
