<?php
require __DIR__ . '/inc/boot.php';
require_permission('bannieres.gerer');

$id = (int)($_GET['id'] ?? 0);
$b = $id ? q('SELECT * FROM bannieres WHERE id = ?', [$id])->fetch() : null;
if ($id && !$b) redirect(admin_url('bannieres.php'));
$data = $b ?: ['titre' => '', 'sous_titre' => '', 'bouton_texte' => 'Découvrir', 'lien' => '', 'image' => null, 'image_mobile' => null, 'date_debut' => null, 'date_fin' => null, 'compte_rebours' => 0, 'actif' => 1];
$errors = [];
if (post_too_large()) $errors[] = 'Image trop lourde. ' . upload_limits_text();

// destinations proposées pour le bouton
$liens = [['', 'Aucun lien'], [url('catalogue.php?vue=nouveautes'), 'Nouveautés'], [url('catalogue.php?vue=promos'), 'Promos / soldes']];
foreach (nav_tree() as $u) {
    $liens[] = [categorie_url($u), $u['nom']];
    foreach ($u['enfants'] as $e) $liens[] = [categorie_url($e), $u['nom'] . ' › ' . $e['nom']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    csrf_check();
    foreach (['titre', 'sous_titre', 'bouton_texte'] as $k) $data[$k] = trim((string)($_POST[$k] ?? ''));
    $data['lien'] = trim((string)($_POST['lien_perso'] ?? '')) ?: trim((string)($_POST['lien'] ?? ''));
    $data['date_debut'] = dt_or_null($_POST['date_debut'] ?? null);
    $data['date_fin']   = dt_or_null($_POST['date_fin'] ?? null);
    $data['actif'] = isset($_POST['actif']) ? 1 : 0;
    $data['compte_rebours'] = isset($_POST['compte_rebours']) ? 1 : 0;
    if ($data['compte_rebours'] && !$data['date_fin']) $errors[] = 'Pour afficher le compte à rebours, indiquez la date de fin (« Jusqu\'au »).';
    if ($data['lien'] !== '' && !preg_match('#^(https?://|/)#', $data['lien'])) $errors[] = 'Le lien doit commencer par https:// ou /';

    $new = [];
    foreach (['image' => ['big' => 1920, 'thumb' => 0], 'image_mobile' => ['big' => 900, 'thumb' => 0]] as $k => $opt) {
        $files = uploaded_files($_FILES[$k] ?? null);
        if ($files && !$errors) { $r = save_image($files[0], 'bannieres', $opt); if (is_string($r)) $errors[] = $r; else $new[$k] = $r['fichier']; }
    }
    if (!$errors && empty($new['image']) && !$data['image']) $errors[] = 'L\'image principale est obligatoire.';

    if (!$errors) {
        foreach ($new as $k => $path) { delete_upload($data[$k]); $data[$k] = $path; }
        if (!empty($_POST['retirer_mobile']) && empty($new['image_mobile'])) { delete_upload($data['image_mobile']); $data['image_mobile'] = null; }
        $vals = [$data['titre'] ?: null, $data['sous_titre'] ?: null, $data['bouton_texte'] ?: null, $data['lien'] ?: null, $data['image'], $data['image_mobile'], $data['date_debut'], $data['date_fin'], $data['compte_rebours'], $data['actif']];
        if ($b) q('UPDATE bannieres SET titre=?, sous_titre=?, bouton_texte=?, lien=?, image=?, image_mobile=?, date_debut=?, date_fin=?, compte_rebours=?, actif=? WHERE id=?', [...$vals, $id]);
        else { $ordre = (int)q('SELECT COALESCE(MAX(ordre),0)+10 FROM bannieres')->fetchColumn(); q('INSERT INTO bannieres (titre, sous_titre, bouton_texte, lien, image, image_mobile, date_debut, date_fin, compte_rebours, actif, ordre) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [...$vals, $ordre]); $id = (int)db()->lastInsertId(); }
        journal($b ? 'modifier' : 'creer', 'banniere', $id, ['titre' => $data['titre']]);
        flash('success', 'Bannière enregistrée.');
        redirect(admin_url('bannieres.php'));
    } else foreach ($new as $path) delete_upload($path);
}

$lienConnu = in_array($data['lien'] ?? '', array_column($liens, 0), true);
$pageTitle = $b ? 'Modifier la bannière' : 'Nouvelle bannière';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="row g-4">
  <?= csrf_field() ?>
  <div class="col-lg-7">
    <section class="panel">
      <div class="mb-3"><label class="form-label" for="titre">Titre (facultatif)</label><input class="form-control" id="titre" name="titre" maxlength="150" value="<?= h($data['titre']) ?>" placeholder="ex. Nouvelle collection de fêtes"></div>
      <div class="mb-3"><label class="form-label" for="sous_titre">Sous-titre (facultatif)</label><input class="form-control" id="sous_titre" name="sous_titre" maxlength="255" value="<?= h($data['sous_titre']) ?>" placeholder="ex. Jusqu'à -30 % sur les robes"></div>
      <div class="row g-3 mb-3">
        <div class="col-md-5"><label class="form-label" for="bouton_texte">Texte du bouton</label><input class="form-control" id="bouton_texte" name="bouton_texte" maxlength="50" value="<?= h($data['bouton_texte']) ?>"></div>
        <div class="col-md-7"><label class="form-label" for="lien">Le bouton mène vers</label>
          <select class="form-select" id="lien" name="lien">
            <?php foreach ($liens as [$u, $l]): ?><option value="<?= h($u) ?>"<?= selected($data['lien'] === $u) ?>><?= h($l) ?></option><?php endforeach; ?>
          </select></div>
      </div>
      <div class="mb-3"><label class="form-label" for="lien_perso">…ou une autre adresse (facultatif)</label><input class="form-control" id="lien_perso" name="lien_perso" value="<?= h($lienConnu ? '' : $data['lien']) ?>" placeholder="https://…"></div>
      <div class="row g-3 mb-3">
        <div class="col-md-6"><label class="form-label" for="date_debut">Afficher à partir du</label><input class="form-control" type="datetime-local" id="date_debut" name="date_debut" value="<?= h(dt_input($data['date_debut'])) ?>"></div>
        <div class="col-md-6"><label class="form-label" for="date_fin">Jusqu'au (facultatif)</label><input class="form-control" type="datetime-local" id="date_fin" name="date_fin" value="<?= h(dt_input($data['date_fin'])) ?>"></div>
      </div>
      <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="compte_rebours" name="compte_rebours" value="1"<?= checked(!empty($data['compte_rebours'])) ?>><label class="form-check-label" for="compte_rebours"><strong>Vente flash</strong> : afficher un compte à rebours jusqu'à la date de fin</label></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="actif" name="actif" value="1"<?= checked((bool)$data['actif']) ?>><label class="form-check-label" for="actif">Active</label></div>
    </section>
  </div>
  <div class="col-lg-5">
    <section class="panel mb-4">
      <h2 class="panel-title">Image ordinateur <span class="text-danger">*</span></h2>
      <img src="<?= h(img_url($data['image'])) ?>" id="pv1" alt="" class="w-100 rounded-3 mb-2" style="aspect-ratio:16/6;object-fit:cover;background:#eee">
      <input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview="#pv1">
      <div class="form-text">Format large conseillé : 1920 × 720 px.</div>
    </section>
    <section class="panel">
      <h2 class="panel-title">Image téléphone (facultatif)</h2>
      <img src="<?= h(img_url($data['image_mobile'])) ?>" id="pv2" alt="" class="rounded-3 mb-2" style="width:160px;aspect-ratio:4/5;object-fit:cover;background:#eee">
      <input class="form-control" type="file" name="image_mobile" accept="image/jpeg,image/png,image/webp" data-preview="#pv2">
      <div class="form-text">Format vertical conseillé : 900 × 1125 px. Sinon l'image ordinateur est recadrée.</div>
      <?php if ($data['image_mobile']): ?><div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="rm" name="retirer_mobile" value="1"><label class="form-check-label" for="rm">Retirer l'image téléphone</label></div><?php endif; ?>
    </section>
  </div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-dark px-4">Enregistrer</button><a href="<?= h(admin_url('bannieres.php')) ?>" class="btn btn-light">Annuler</a></div>
</form>
<?php require __DIR__ . '/inc/layout-bottom.php';
