<?php
require __DIR__ . '/inc/boot.php';
require_permission('categories.gerer');

$id  = (int)($_GET['id'] ?? 0);
$cat = $id ? q('SELECT * FROM categories WHERE id = ? AND supprime_le IS NULL', [$id])->fetch() : null;
if ($id && !$cat) { flash('warning', 'Catégorie introuvable.'); redirect(admin_url('categories.php')); }

$nbEnfants = $cat ? (int)q('SELECT COUNT(*) FROM categories WHERE parent_id = ? AND supprime_le IS NULL', [$id])->fetchColumn() : 0;
$univers   = q('SELECT id, nom FROM categories WHERE parent_id IS NULL AND supprime_le IS NULL' . ($id ? ' AND id <> ' . $id : '') . ' ORDER BY ordre, nom')->fetchAll();

$data = $cat ?: ['nom' => '', 'parent_id' => int_or_null($_GET['parent'] ?? null), 'description' => '', 'image' => null,
                 'visible' => 1, 'meta_titre' => '', 'meta_description' => ''];
$errors = [];

if (post_too_large()) $errors[] = 'Le fichier envoyé est trop lourd. ' . upload_limits_text();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    csrf_check();
    $data['nom']              = trim((string)($_POST['nom'] ?? ''));
    $data['parent_id']        = $nbEnfants ? null : int_or_null($_POST['parent_id'] ?? null);
    $data['description']      = trim((string)($_POST['description'] ?? ''));
    $data['visible']          = isset($_POST['visible']) ? 1 : 0;
    $data['meta_titre']       = trim((string)($_POST['meta_titre'] ?? ''));
    $data['meta_description'] = trim((string)($_POST['meta_description'] ?? ''));

    if ($data['nom'] === '') $errors[] = 'Le nom est obligatoire.';
    if (mb_strlen($data['nom']) > 100) $errors[] = 'Le nom est trop long (100 caractères maximum).';
    if ($data['parent_id'] && !in_array($data['parent_id'], array_map('intval', array_column($univers, 'id')), true)) $errors[] = 'Univers parent invalide.';

    $newImage = null;
    $files = uploaded_files($_FILES['image'] ?? null);
    if (!$errors && $files) {
        $r = save_image($files[0], 'categories', ['big' => 600, 'thumb' => 0]);
        if (is_string($r)) $errors[] = $r; else $newImage = $r['fichier'];
    }

    if (!$errors) {
        $oldImage = $data['image'];
        if ($newImage) $data['image'] = $newImage;
        elseif (!empty($_POST['supprimer_image'])) $data['image'] = null;

        $slug = (!$cat || $cat['nom'] !== $data['nom'] || ($cat['parent_id'] ?? null) != $data['parent_id'])
            ? unique_slug('categories', ($data['parent_id'] ? q('SELECT nom FROM categories WHERE id = ?', [$data['parent_id']])->fetchColumn() . ' ' : '') . $data['nom'], $id ?: null)
            : $cat['slug'];

        if ($cat) {
            q('UPDATE categories SET parent_id=?, nom=?, slug=?, image=?, description=?, visible=?, meta_titre=?, meta_description=? WHERE id=?',
              [$data['parent_id'], $data['nom'], $slug, $data['image'], $data['description'] ?: null, $data['visible'], $data['meta_titre'] ?: null, $data['meta_description'] ?: null, $id]);
            journal('modifier', 'categorie', $id, ['nom' => $data['nom']]);
            flash('success', 'Catégorie « ' . $data['nom'] . ' » enregistrée.');
        } else {
            $ordre = (int)q('SELECT COALESCE(MAX(ordre), 0) + 10 FROM categories WHERE ' . ($data['parent_id'] ? 'parent_id = ' . (int)$data['parent_id'] : 'parent_id IS NULL'))->fetchColumn();
            q('INSERT INTO categories (parent_id, nom, slug, image, description, ordre, visible, meta_titre, meta_description) VALUES (?,?,?,?,?,?,?,?,?)',
              [$data['parent_id'], $data['nom'], $slug, $data['image'], $data['description'] ?: null, $ordre, $data['visible'], $data['meta_titre'] ?: null, $data['meta_description'] ?: null]);
            $id = (int)db()->lastInsertId();
            journal('creer', 'categorie', $id, ['nom' => $data['nom']]);
            flash('success', ($data['parent_id'] ? 'Catégorie' : 'Univers') . ' « ' . $data['nom'] . ' » créé(e). Elle apparaît déjà dans le menu du site.');
        }
        if ($oldImage && $oldImage !== $data['image']) delete_upload($oldImage);
        redirect(admin_url('categories.php'));
    } elseif ($newImage) {
        delete_upload($newImage);
    }
}

$isRoot = !$data['parent_id'];
$pageTitle = $cat ? 'Modifier « ' . $cat['nom'] . ' »' : ($data['parent_id'] ? 'Nouvelle catégorie' : 'Nouvel univers');
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data" class="row g-4">
  <?= csrf_field() ?>
  <div class="col-lg-8">
    <section class="panel">
      <div class="mb-3">
        <label class="form-label" for="nom">Nom <span class="text-danger">*</span></label>
        <input class="form-control" id="nom" name="nom" value="<?= h($data['nom']) ?>" maxlength="100" required placeholder="ex. Femme, Robes, Baskets…">
      </div>
      <div class="mb-3">
        <label class="form-label" for="parent_id">Niveau dans le catalogue</label>
        <select class="form-select" id="parent_id" name="parent_id" <?= $nbEnfants ? 'disabled' : '' ?>>
          <option value="">Univers — niveau 1 (ex. Femme, Homme, Enfant, Chaussures)</option>
          <?php foreach ($univers as $u): ?>
            <option value="<?= $u['id'] ?>"<?= selected((int)$data['parent_id'] === (int)$u['id']) ?>>Sous-catégorie de « <?= h(nom_affiche($u['nom'])) ?> » — niveau 2</option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">
          <?php if ($nbEnfants): ?>Cet univers contient des sous-catégories : il reste au niveau 1.
          <?php elseif (!$univers): ?>Créez d'abord vos univers (Femme, Homme…). Ensuite, vous pourrez y ranger des sous-catégories (Robes, Jupes…), ou utiliser le bouton « + Sous-catégorie » de la liste.
          <?php else: ?>Niveau 1 = grand rayon du catalogue. Niveau 2 = rayon à l'intérieur d'un univers (ex. Robes dans Femme).<?php endif; ?>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="description">Texte de présentation (facultatif)</label>
        <textarea class="form-control" id="description" name="description" rows="3" placeholder="Affiché en haut de la page de la catégorie."><?= h($data['description']) ?></textarea>
      </div>
      <div class="form-check form-switch">
        <input class="form-check-input" type="checkbox" role="switch" id="visible" name="visible" value="1"<?= checked((bool)$data['visible']) ?>>
        <label class="form-check-label" for="visible">Visible sur le site</label>
      </div>
    </section>

    <details class="panel mt-4">
      <summary class="fw-semibold">Référencement Google (facultatif)</summary>
      <div class="mt-3">
        <label class="form-label" for="meta_titre">Titre Google</label>
        <input class="form-control mb-3" id="meta_titre" name="meta_titre" maxlength="160" value="<?= h($data['meta_titre']) ?>" placeholder="Laisser vide : rempli automatiquement">
        <label class="form-label" for="meta_description">Description Google</label>
        <textarea class="form-control" id="meta_description" name="meta_description" maxlength="255" rows="2"><?= h($data['meta_description']) ?></textarea>
      </div>
    </details>
  </div>

  <div class="col-lg-4">
    <section class="panel">
      <h2 class="panel-title">Image (vignette du menu)</h2>
      <img src="<?= h(img_url($data['image'])) ?>" alt="" class="img-preview mb-3" id="imgPreview">
      <input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview="#imgPreview">
      <div class="form-text">Photo carrée de préférence. Elle s'affiche à côté du nom dans le menu mobile.</div>
      <?php if ($data['image']): ?>
        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="supprimer_image" name="supprimer_image" value="1"><label class="form-check-label" for="supprimer_image">Retirer l'image</label></div>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-12 d-flex gap-2">
    <button class="btn btn-dark px-4">Enregistrer</button>
    <a href="<?= h(admin_url('categories.php')) ?>" class="btn btn-light">Annuler</a>
  </div>
</form>
<?php require __DIR__ . '/inc/layout-bottom.php';
