<?php
require __DIR__ . '/inc/boot.php';
require_permission('pages.gerer');

$id = (int)($_GET['id'] ?? 0);
$pg = $id ? q('SELECT * FROM pages WHERE id = ?', [$id])->fetch() : null;
if ($id && !$pg) redirect(admin_url('pages.php'));
if ($pg && $pg['slug'] === 'a-propos') redirect(admin_url('apropos.php'));
$data = $pg ?: ['titre' => '', 'contenu' => '', 'meta_titre' => '', 'meta_description' => '', 'actif' => 1];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $data['titre'] = trim((string)($_POST['titre'] ?? ''));
    $data['contenu'] = trim(str_replace("\r\n", "\n", (string)($_POST['contenu'] ?? '')));
    $data['meta_titre'] = trim((string)($_POST['meta_titre'] ?? ''));
    $data['meta_description'] = trim((string)($_POST['meta_description'] ?? ''));
    $data['actif'] = isset($_POST['actif']) ? 1 : 0;
    if ($data['titre'] === '') $errors[] = 'Le titre est obligatoire.';
    if (!$errors) {
        if ($pg) {
            q('UPDATE pages SET titre=?, contenu=?, meta_titre=?, meta_description=?, actif=? WHERE id=?', [$data['titre'], $data['contenu'] ?: null, $data['meta_titre'] ?: null, $data['meta_description'] ?: null, $data['actif'], $id]);
        } else {
            q('INSERT INTO pages (slug, titre, contenu, meta_titre, meta_description, actif) VALUES (?,?,?,?,?,?)',
              [unique_slug('pages', $data['titre']), $data['titre'], $data['contenu'] ?: null, $data['meta_titre'] ?: null, $data['meta_description'] ?: null, $data['actif']]);
            $id = (int)db()->lastInsertId();
        }
        journal($pg ? 'modifier' : 'creer', 'page', $id, ['titre' => $data['titre']]);
        flash('success', 'Page « ' . $data['titre'] . ' » enregistrée.');
        redirect(admin_url('pages.php'));
    }
}

$pageTitle = $pg ? 'Modifier « ' . $pg['titre'] . ' »' : 'Nouvelle page';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>
<form method="post" class="panel">
  <?= csrf_field() ?>
  <div class="mb-3"><label class="form-label" for="titre">Titre</label><input class="form-control" id="titre" name="titre" value="<?= h($data['titre']) ?>" required></div>
  <div class="row g-3 mb-3">
    <div class="col-lg-8"><label class="form-label" for="contenu">Contenu</label><textarea class="form-control font-monospace" id="contenu" name="contenu" rows="16" style="font-size:14px"><?= h($data['contenu']) ?></textarea></div>
    <div class="col-lg-4"><div class="p-3 rounded-3 small" style="background:#F6F3EE">
      <p class="fw-semibold mb-2">Mise en forme simple</p>
      <p class="mb-1"><code>## Titre</code> → un titre</p>
      <p class="mb-1"><code>### Sous-titre</code></p>
      <p class="mb-1"><code>- élément</code> → une liste à puces</p>
      <p class="mb-1"><code>**texte**</code> → <strong>gras</strong></p>
      <p class="mb-1"><code>[texte](https://…)</code> → un lien</p>
      <p class="mb-0">Une ligne vide sépare deux paragraphes.</p>
    </div></div>
  </div>
  <details class="mb-3"><summary>Référencement Google (facultatif)</summary>
    <input class="form-control my-2" name="meta_titre" maxlength="160" value="<?= h($data['meta_titre']) ?>" placeholder="Titre Google" aria-label="Titre Google">
    <textarea class="form-control" name="meta_description" maxlength="255" rows="2" placeholder="Description Google" aria-label="Description Google"><?= h($data['meta_description']) ?></textarea>
  </details>
  <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="actif" name="actif" value="1"<?= checked((bool)$data['actif']) ?>><label class="form-check-label" for="actif">En ligne</label></div>
  <button class="btn btn-dark px-4">Enregistrer</button> <a class="btn btn-light" href="<?= h(admin_url('pages.php')) ?>">Annuler</a>
</form>
<?php require __DIR__ . '/inc/layout-bottom.php';
