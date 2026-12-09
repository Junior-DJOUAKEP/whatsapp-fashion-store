<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

$id = (int)($_GET['id'] ?? 0);
$a = $id ? q("SELECT * FROM admins WHERE id = ? AND role = 'employe'", [$id])->fetch() : null;
if ($id && !$a) redirect(admin_url('comptes.php'));
$perms = q('SELECT * FROM permissions ORDER BY groupe, code')->fetchAll();
$data = $a ?: ['nom' => '', 'email' => '', 'actif' => 1];
$droits = $a ? q('SELECT permission FROM admin_permissions WHERE admin_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN) : ['produits.voir', 'produits.gerer', 'commandes.voir'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $data['nom'] = trim((string)($_POST['nom'] ?? ''));
    $data['email'] = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $data['actif'] = isset($_POST['actif']) ? 1 : 0;
    $droits = array_values(array_intersect((array)($_POST['droits'] ?? []), array_column($perms, 'code')));
    // dépendances logiques
    if (array_intersect($droits, ['produits.gerer', 'produits.supprimer']) && !in_array('produits.voir', $droits, true)) $droits[] = 'produits.voir';
    if (in_array('commandes.traiter', $droits, true) && !in_array('commandes.voir', $droits, true)) $droits[] = 'commandes.voir';
    $pass = (string)($_POST['mot_de_passe'] ?? '');

    if ($data['nom'] === '') $errors[] = 'Le nom est obligatoire.';
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail invalide.';
    elseif (q('SELECT 1 FROM admins WHERE email = ? AND id <> ?', [$data['email'], $id])->fetchColumn()) $errors[] = 'Cet e-mail est déjà utilisé.';
    if (!$a || $pass !== '') { if ($e = password_policy($pass, $pass)) $errors[] = $e; }

    if (!$errors) {
        db()->beginTransaction();
        if ($a) {
            q('UPDATE admins SET nom = ?, email = ?, actif = ? WHERE id = ?', [$data['nom'], $data['email'], $data['actif'], $id]);
            if ($pass !== '') q('UPDATE admins SET mot_de_passe = ?, doit_changer_mdp = 1 WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
        } else {
            q("INSERT INTO admins (nom, email, mot_de_passe, role, actif, doit_changer_mdp) VALUES (?,?,?, 'employe', ?, 1)", [$data['nom'], $data['email'], password_hash($pass, PASSWORD_DEFAULT), $data['actif']]);
            $id = (int)db()->lastInsertId();
        }
        q('DELETE FROM admin_permissions WHERE admin_id = ?', [$id]);
        foreach ($droits as $d) q('INSERT INTO admin_permissions (admin_id, permission) VALUES (?, ?)', [$id, $d]);
        db()->commit();
        journal($a ? 'modifier' : 'creer', 'admin', $id, ['nom' => $data['nom'], 'droits' => $droits]);
        flash('success', 'Compte de ' . $data['nom'] . ' enregistré.' . ($pass !== '' ? ' Communiquez-lui son mot de passe : il pourra le changer dans « Mon compte ».' : ''));
        redirect(admin_url('comptes.php'));
    }
}

$pageTitle = $a ? 'Modifier le compte de ' . $a['nom'] : 'Nouveau compte employé';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>
<form method="post" class="row g-4" autocomplete="off">
  <?= csrf_field() ?>
  <div class="col-lg-5">
    <section class="panel">
      <div class="mb-3"><label class="form-label" for="nom">Nom</label><input class="form-control" id="nom" name="nom" value="<?= h($data['nom']) ?>" required></div>
      <div class="mb-3"><label class="form-label" for="email">E-mail de connexion</label><input class="form-control" type="email" id="email" name="email" value="<?= h($data['email']) ?>" required></div>
      <div class="mb-3"><label class="form-label" for="mot_de_passe"><?= $a ? 'Nouveau mot de passe (laisser vide pour ne pas changer)' : 'Mot de passe provisoire' ?></label>
        <input class="form-control" type="text" id="mot_de_passe" name="mot_de_passe" autocomplete="new-password" <?= $a ? '' : 'required' ?> minlength="8">
        <div class="form-text">8 caractères minimum, avec une lettre et un chiffre. C'est un mot de passe <strong>provisoire</strong> : à sa première connexion, l'employé(e) devra choisir le sien.</div></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="actif" name="actif" value="1"<?= checked((bool)$data['actif']) ?>><label class="form-check-label" for="actif">Compte actif</label></div>
    </section>
  </div>
  <div class="col-lg-7">
    <section class="panel">
      <h2 class="panel-title">Droits</h2>
      <?php $groupe = null; foreach ($perms as $p): if ($p['groupe'] !== $groupe): $groupe = $p['groupe']; ?><p class="small text-uppercase text-secondary fw-semibold mt-3 mb-2"><?= h($groupe) ?></p><?php endif; ?>
        <div class="form-check mb-1"><input class="form-check-input" type="checkbox" id="d-<?= h($p['code']) ?>" name="droits[]" value="<?= h($p['code']) ?>"<?= checked(in_array($p['code'], $droits, true)) ?>><label class="form-check-label" for="d-<?= h($p['code']) ?>"><?= h($p['libelle']) ?></label></div>
      <?php endforeach; ?>
      <p class="small text-secondary mt-3 mb-0">Toujours réservé à l'administratrice principale : paramètres, livraison et paiement, couleurs, comptes, journal, sauvegarde et suppression définitive.</p>
    </section>
  </div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-dark px-4">Enregistrer</button><a href="<?= h(admin_url('comptes.php')) ?>" class="btn btn-light">Annuler</a></div>
</form>
<?php require __DIR__ . '/inc/layout-bottom.php';
