<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $a = q("SELECT * FROM admins WHERE id = ? AND role = 'employe'", [$id])->fetch();
    if ($a) {
        if (($_POST['action'] ?? '') === 'actif') {
            q('UPDATE admins SET actif = 1 - actif WHERE id = ?', [$id]);
            journal('modifier', 'admin', $id, ['actif' => $a['actif'] ? 0 : 1]);
            flash('success', $a['nom'] . ($a['actif'] ? ' est désactivé(e) : déconnexion immédiate.' : ' est réactivé(e).'));
        } elseif (($_POST['action'] ?? '') === 'reinitialiser') {
            $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            do {
                $tmp = '';
                for ($i = 0; $i < 10; $i++) $tmp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            } while (!preg_match('/[A-Za-z]/', $tmp) || !preg_match('/\d/', $tmp));
            q('UPDATE admins SET mot_de_passe = ?, doit_changer_mdp = 1 WHERE id = ?', [password_hash($tmp, PASSWORD_DEFAULT), $id]);
            journal('reinitialiser_mdp', 'admin', $id, ['nom' => $a['nom']]);
            $_SESSION['mdp_provisoire'] = ['nom' => $a['nom'], 'email' => $a['email'], 'mdp' => $tmp];
        } elseif (($_POST['action'] ?? '') === 'supprimer') {
            q('DELETE FROM admins WHERE id = ?', [$id]);
            journal('supprimer', 'admin', $id, ['nom' => $a['nom'], 'email' => $a['email']]);
            flash('success', 'Compte de ' . $a['nom'] . ' supprimé.');
        }
    }
    redirect(admin_url('comptes.php'));
}

$rows = q("SELECT a.*, (SELECT COUNT(*) FROM admin_permissions p WHERE p.admin_id = a.id) AS nb_droits FROM admins a ORDER BY a.role = 'super_admin' DESC, a.nom")->fetchAll();
$provisoire = $_SESSION['mdp_provisoire'] ?? null;
unset($_SESSION['mdp_provisoire']);
$pageTitle = 'Comptes employés';
require __DIR__ . '/inc/layout-top.php';
?>
<?php if ($provisoire): ?>
  <div class="alert alert-success">
    <p class="mb-2">Mot de passe de <strong><?= h($provisoire['nom']) ?></strong> réinitialisé. Communiquez-lui ces informations (elles ne seront plus affichées) :</p>
    <p class="mb-2 font-monospace fs-5">E-mail : <?= h($provisoire['email']) ?><br>Mot de passe provisoire : <strong><?= h($provisoire['mdp']) ?></strong></p>
    <p class="small mb-0">À sa prochaine connexion, il/elle devra choisir son propre mot de passe.</p>
  </div>
<?php endif; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="text-secondary mb-0">Donnez à chaque employé(e) son propre accès, avec uniquement les droits utiles à son travail.</p>
  <a href="<?= h(admin_url('compte-edit.php')) ?>" class="btn btn-dark"><?= icon('plus', 16) ?> Nouveau compte employé</a>
</div>
<div class="panel p-0"><div class="table-responsive">
  <table class="table align-middle mb-0">
    <thead><tr><th>Nom</th><th class="d-none d-md-table-cell">E-mail</th><th>Rôle</th><th class="d-none d-lg-table-cell">Dernière connexion</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
      <tr class="<?= $a['actif'] ? '' : 'opacity-50' ?>">
        <td class="fw-semibold"><?= h($a['nom']) ?><?= !empty($a['doit_changer_mdp']) ? ' <span class="badge text-bg-warning fw-normal">mot de passe provisoire</span>' : '' ?><div class="small text-secondary d-md-none"><?= h($a['email']) ?></div></td>
        <td class="d-none d-md-table-cell"><?= h($a['email']) ?></td>
        <td><?= $a['role'] === 'super_admin' ? '<span class="badge badge-or">Administratrice principale</span>' : '<span class="badge text-bg-light border">Employé(e) · ' . (int)$a['nb_droits'] . ' droit(s)</span>' ?>
          <?= $a['actif'] ? '' : '<span class="badge text-bg-secondary">Désactivé</span>' ?></td>
        <td class="d-none d-lg-table-cell small"><?= $a['derniere_connexion'] ? h(date('d/m/Y H:i', strtotime($a['derniere_connexion']))) : 'jamais' ?></td>
        <td class="text-end">
          <?php if ($a['role'] === 'employe'): ?>
          <div class="d-inline-flex gap-1">
            <a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('compte-edit.php?id=' . $a['id'])) ?>"><?= icon('edit', 16) ?> Modifier</a>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>"><button name="action" value="actif" class="btn btn-sm btn-light"><?= $a['actif'] ? 'Désactiver' : 'Réactiver' ?></button></form>
            <form method="post" data-confirm="Réinitialiser le mot de passe de <?= h($a['nom']) ?> ? Un mot de passe provisoire va être créé."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>"><button name="action" value="reinitialiser" class="btn btn-sm btn-outline-dark">Réinitialiser le mot de passe</button></form>
            <form method="post" data-confirm="Supprimer le compte de <?= h($a['nom']) ?> ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>"><button name="action" value="supprimer" class="btn btn-sm btn-outline-danger" aria-label="Supprimer"><?= icon('trash', 16) ?></button></form>
          </div>
          <?php else: ?>
            <a class="btn btn-sm btn-light" href="<?= h(admin_url('mon-compte.php')) ?>">Mon compte</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div></div>
<?php require __DIR__ . '/inc/layout-bottom.php';
