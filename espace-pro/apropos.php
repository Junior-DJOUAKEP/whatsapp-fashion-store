<?php
require __DIR__ . '/inc/boot.php';
require_permission('pages.gerer');

$errors = [];
if (post_too_large()) $errors[] = 'Photos trop lourdes en une seule fois. ' . upload_limits_text();

/** Enregistre un paramètre « apropos » (crée la clé si besoin). */
function ap_set(string $k, ?string $v): void
{
    q('INSERT INTO parametres (cle, valeur, type, groupe, libelle) VALUES (?, ?, "texte", "apropos", ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)', [$k, $v, $k]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    csrf_check();
    foreach (['hero', 'histoire', 'citation', 'valeurs', 'chiffres', 'galerie', 'reseaux', 'cta'] as $sec) ap_set("apropos_{$sec}_actif", isset($_POST["{$sec}_actif"]) ? '1' : '0');
    foreach (['hero_titre', 'hero_texte', 'histoire_titre', 'histoire_texte', 'citation_texte', 'citation_auteur', 'valeurs_titre', 'galerie_titre', 'reseaux_titre', 'reseaux_texte', 'cta_titre', 'cta_texte'] as $k) {
        ap_set("apropos_$k", trim(str_replace("\r\n", "\n", (string)($_POST[$k] ?? ''))));
    }
    $valeurs = [];
    foreach ((array)($_POST['valeurs'] ?? []) as $v) {
        $t = trim((string)($v['titre'] ?? ''));
        if ($t === '') continue;
        $valeurs[] = ['icone' => isset(PICTOS[$v['icone'] ?? '']) ? $v['icone'] : 'etoile', 'titre' => mb_substr($t, 0, 60), 'texte' => mb_substr(trim((string)($v['texte'] ?? '')), 0, 220)];
    }
    ap_set('apropos_valeurs', json_encode($valeurs, JSON_UNESCAPED_UNICODE));
    $chiffres = [];
    foreach ((array)($_POST['chiffres'] ?? []) as $c) {
        $chiffres[] = ['valeur' => preg_replace('/[^\d]/', '', (string)($c['valeur'] ?? '')), 'suffixe' => mb_substr((string)($c['suffixe'] ?? ''), 0, 12), 'libelle' => mb_substr(trim((string)($c['libelle'] ?? '')), 0, 60)];
    }
    ap_set('apropos_chiffres', json_encode($chiffres, JSON_UNESCAPED_UNICODE));

    // photos des sections
    foreach (['hero_image' => 1920, 'histoire_image' => 1200] as $k => $big) {
        $old = setting("apropos_$k");
        $files = uploaded_files($_FILES[$k] ?? null);
        if ($files) {
            $r = save_image($files[0], 'apropos', ['big' => $big, 'thumb' => 0]);
            if (is_string($r)) { $errors[] = $r; continue; }
            ap_set("apropos_$k", $r['fichier']); delete_upload($old);
        } elseif (!empty($_POST["retirer_$k"])) { ap_set("apropos_$k", ''); delete_upload($old); }
    }
    // galerie
    foreach (array_map('intval', (array)($_POST['g_supprimer'] ?? [])) as $gid) {
        $g = q('SELECT * FROM galerie_photos WHERE id = ?', [$gid])->fetch();
        if ($g) { delete_upload($g['fichier']); delete_upload($g['miniature']); q('DELETE FROM galerie_photos WHERE id = ?', [$gid]); }
    }
    foreach ((array)($_POST['g'] ?? []) as $gid => $g) q('UPDATE galerie_photos SET legende = ?, ordre = ? WHERE id = ?', [mb_substr(trim((string)$g['legende']), 0, 150) ?: null, (int)$g['ordre'], (int)$gid]);
    $ordre = (int)q('SELECT COALESCE(MAX(ordre),0) FROM galerie_photos')->fetchColumn();
    foreach (array_slice(uploaded_files($_FILES['galerie'] ?? null), 0, 20) as $file) {
        $r = save_image($file, 'galerie');
        if (is_string($r)) { $errors[] = 'Galerie : ' . $r; continue; }
        q('INSERT INTO galerie_photos (fichier, miniature, ordre) VALUES (?,?,?)', [$r['fichier'], $r['miniature'], ++$ordre]);
    }
    settings(true);
    journal('modifier', 'page', null, ['page' => 'a-propos']);
    if (!$errors) { flash('success', 'Page « À propos » enregistrée.'); redirect(admin_url('apropos.php')); }
}

$s = fn(string $k, string $d = '') => setting("apropos_$k", $d) ?? $d;
$on = fn(string $sec) => setting("apropos_{$sec}_actif", '1') === '1';
$valeurs = setting_json('apropos_valeurs');
while (count($valeurs) < 4) $valeurs[] = ['icone' => 'etoile', 'titre' => '', 'texte' => ''];
$chiffres = setting_json('apropos_chiffres');
while (count($chiffres) < 4) $chiffres[] = ['valeur' => '', 'suffixe' => '', 'libelle' => ''];
$galerie = q('SELECT * FROM galerie_photos ORDER BY ordre, id')->fetchAll();

$bloc = function (string $key, string $titre, string $aide, callable $body) use ($on) { ?>
  <section class="panel mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div><h2 class="panel-title mb-1"><?= h($titre) ?></h2><p class="small text-secondary mb-0"><?= h($aide) ?></p></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="<?= $key ?>_actif" name="<?= $key ?>_actif" value="1"<?= checked($on($key)) ?>><label class="form-check-label" for="<?= $key ?>_actif">Afficher</label></div>
    </div>
    <?php $body(); ?>
  </section>
<?php };

$pageTitle = 'Page « À propos »';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="text-secondary mb-0">La page se compose de sections : remplissez-les et choisissez celles à afficher. Une section vide ne s'affiche pas.</p>
  <a class="btn btn-light" href="<?= h(url('page.php?p=a-propos')) ?>" target="_blank" rel="noopener"><?= icon('eye', 16) ?> Voir la page</a>
</div>
<form method="post" enctype="multipart/form-data" style="max-width:980px">
  <?= csrf_field() ?>

  <?php $bloc('hero', '1. Bandeau d\'ouverture', 'Grande photo avec un titre accrocheur.', function () use ($s) { ?>
    <div class="row g-3">
      <div class="col-md-7">
        <label class="form-label" for="hero_titre">Titre</label><input class="form-control mb-3" id="hero_titre" name="hero_titre" value="<?= h($s('hero_titre')) ?>" maxlength="120">
        <label class="form-label" for="hero_texte">Phrase d'accroche</label><textarea class="form-control" id="hero_texte" name="hero_texte" rows="3"><?= h($s('hero_texte')) ?></textarea>
      </div>
      <div class="col-md-5">
        <label class="form-label">Photo de fond <span class="small text-secondary">(paysage, 1920 px)</span></label>
        <img src="<?= h(img_url($s('hero_image') ?: null)) ?>" alt="" id="pvHero" class="w-100 rounded-3 mb-2" style="aspect-ratio:16/9;object-fit:cover;background:#eee">
        <input class="form-control" type="file" name="hero_image" accept="image/jpeg,image/png,image/webp" data-preview="#pvHero">
        <?php if ($s('hero_image')): ?><div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="rh" name="retirer_hero_image" value="1"><label class="form-check-label small" for="rh">Retirer la photo (fond noir)</label></div><?php endif; ?>
      </div>
    </div>
  <?php }); ?>

  <?php $bloc('histoire', '2. Notre histoire', 'Texte à côté d\'une photo. Une ligne vide = nouveau paragraphe.', function () use ($s) { ?>
    <div class="row g-3">
      <div class="col-md-7">
        <label class="form-label" for="histoire_titre">Titre</label><input class="form-control mb-3" id="histoire_titre" name="histoire_titre" value="<?= h($s('histoire_titre')) ?>" maxlength="120">
        <label class="form-label" for="histoire_texte">Texte</label><textarea class="form-control" id="histoire_texte" name="histoire_texte" rows="9"><?= h($s('histoire_texte')) ?></textarea>
      </div>
      <div class="col-md-5">
        <label class="form-label">Photo</label>
        <img src="<?= h(img_url($s('histoire_image') ?: null)) ?>" alt="" id="pvHist" class="w-100 rounded-3 mb-2" style="aspect-ratio:4/5;object-fit:cover;background:#eee">
        <input class="form-control" type="file" name="histoire_image" accept="image/jpeg,image/png,image/webp" data-preview="#pvHist">
        <?php if ($s('histoire_image')): ?><div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="rhi" name="retirer_histoire_image" value="1"><label class="form-check-label small" for="rhi">Retirer la photo</label></div><?php endif; ?>
      </div>
    </div>
  <?php }); ?>

  <?php $bloc('citation', '3. Citation', 'Une phrase forte, affichée en grand.', function () use ($s) { ?>
    <label class="form-label" for="citation_texte">Citation</label><textarea class="form-control mb-3" id="citation_texte" name="citation_texte" rows="2"><?= h($s('citation_texte')) ?></textarea>
    <label class="form-label" for="citation_auteur">Signature</label><input class="form-control" id="citation_auteur" name="citation_auteur" value="<?= h($s('citation_auteur')) ?>" maxlength="80">
  <?php }); ?>

  <?php $bloc('valeurs', '4. Nos valeurs', 'Jusqu\'à 4 cartes avec un pictogramme. Laissez le titre vide pour retirer une carte.', function () use ($s, $valeurs) { ?>
    <label class="form-label" for="valeurs_titre">Titre de la section</label><input class="form-control mb-3" id="valeurs_titre" name="valeurs_titre" value="<?= h($s('valeurs_titre')) ?>" maxlength="120">
    <div class="row g-3">
      <?php foreach (array_slice($valeurs, 0, 4) as $i => $v): ?>
        <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
          <div class="d-flex gap-2 mb-2">
            <span class="picto-preview" data-picto-preview="<?= $i ?>"><?= picto($v['icone'] ?? 'etoile', 22) ?></span>
            <select class="form-select" name="valeurs[<?= $i ?>][icone]" aria-label="Pictogramme" data-picto-select="<?= $i ?>">
              <?php foreach (PICTOS as $k => [$lbl]): ?><option value="<?= $k ?>"<?= selected(($v['icone'] ?? '') === $k) ?>><?= h($lbl) ?></option><?php endforeach; ?>
            </select>
          </div>
          <input class="form-control mb-2" name="valeurs[<?= $i ?>][titre]" value="<?= h($v['titre'] ?? '') ?>" placeholder="Titre" maxlength="60" aria-label="Titre de la carte <?= $i + 1 ?>">
          <textarea class="form-control" name="valeurs[<?= $i ?>][texte]" rows="2" placeholder="Texte court" maxlength="220" aria-label="Texte de la carte <?= $i + 1 ?>"><?= h($v['texte'] ?? '') ?></textarea>
        </div></div>
      <?php endforeach; ?>
    </div>
    <template id="pictos"><?php foreach (PICTOS as $k => $_): ?><span data-k="<?= $k ?>"><?= picto($k, 22) ?></span><?php endforeach; ?></template>
  <?php }); ?>

  <?php $bloc('chiffres', '5. Quelques chiffres', 'Uniquement des chiffres réels. Une ligne sans nombre ne s\'affiche pas.', function () use ($chiffres) { ?>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th style="width:130px">Nombre</th><th style="width:130px">Après le nombre</th><th>Libellé</th></tr></thead>
      <tbody>
      <?php foreach (array_slice($chiffres, 0, 4) as $i => $c): ?>
        <tr>
          <td><input class="form-control" name="chiffres[<?= $i ?>][valeur]" value="<?= h($c['valeur']) ?>" inputmode="numeric" placeholder="ex. 2000" aria-label="Nombre"></td>
          <td><input class="form-control" name="chiffres[<?= $i ?>][suffixe]" value="<?= h($c['suffixe']) ?>" placeholder="ex. + ou  ans" aria-label="Après le nombre"></td>
          <td><input class="form-control" name="chiffres[<?= $i ?>][libelle]" value="<?= h($c['libelle']) ?>" placeholder="ex. clientes satisfaites" aria-label="Libellé"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php }); ?>

  <?php $bloc('galerie', '6. Galerie', 'Boutique, collections, coulisses… Les photos s\'agrandissent au clic.', function () use ($s, $galerie) { ?>
    <label class="form-label" for="galerie_titre">Titre</label><input class="form-control mb-3" id="galerie_titre" name="galerie_titre" value="<?= h($s('galerie_titre')) ?>" maxlength="120">
    <?php if ($galerie): ?>
      <div class="photo-grid mb-3" style="grid-template-columns:repeat(auto-fill,minmax(130px,1fr))">
        <?php foreach ($galerie as $g): ?>
          <div class="photo-item">
            <img src="<?= h(url($g['miniature'])) ?>" alt="">
            <input class="form-control form-control-sm mt-1" style="width:100%" name="g[<?= $g['id'] ?>][legende]" value="<?= h($g['legende']) ?>" placeholder="Légende" aria-label="Légende">
            <div class="d-flex align-items-center justify-content-between gap-1 mt-1">
              <input type="number" class="form-control form-control-sm" name="g[<?= $g['id'] ?>][ordre]" value="<?= (int)$g['ordre'] ?>" aria-label="Ordre">
              <label class="btn btn-sm btn-outline-danger mb-0" title="Supprimer"><input type="checkbox" class="d-none" name="g_supprimer[]" value="<?= $g['id'] ?>" data-photo-del><?= icon('trash', 14) ?></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <input class="form-control" type="file" name="galerie[]" accept="image/jpeg,image/png,image/webp" multiple aria-label="Ajouter des photos à la galerie">
  <?php }); ?>

  <?php $bloc('reseaux', '7. Suivez-nous', 'Affiche les réseaux renseignés dans Paramètres › Réseaux sociaux.', function () use ($s) { ?>
    <label class="form-label" for="reseaux_titre">Titre</label><input class="form-control mb-3" id="reseaux_titre" name="reseaux_titre" value="<?= h($s('reseaux_titre')) ?>" maxlength="120">
    <label class="form-label" for="reseaux_texte">Texte</label><textarea class="form-control" id="reseaux_texte" name="reseaux_texte" rows="2"><?= h($s('reseaux_texte')) ?></textarea>
  <?php }); ?>

  <?php $bloc('cta', '8. Appel final', 'Boutons « Notre boutique », « Voir le catalogue » et « WhatsApp ».', function () use ($s) { ?>
    <label class="form-label" for="cta_titre">Titre</label><input class="form-control mb-3" id="cta_titre" name="cta_titre" value="<?= h($s('cta_titre')) ?>" maxlength="120">
    <label class="form-label" for="cta_texte">Texte</label><textarea class="form-control" id="cta_texte" name="cta_texte" rows="2"><?= h($s('cta_texte')) ?></textarea>
  <?php }); ?>

  <div class="d-flex gap-2 mb-5"><button class="btn btn-dark btn-lg px-4">Enregistrer</button><a class="btn btn-light btn-lg" href="<?= h(url('page.php?p=a-propos')) ?>" target="_blank" rel="noopener">Voir la page</a></div>
</form>
<script>
document.querySelectorAll('[data-picto-select]').forEach(function (sel) {
  sel.addEventListener('change', function () {
    var src = document.querySelector('#pictos').content.querySelector('[data-k="' + sel.value + '"]');
    var dst = document.querySelector('[data-picto-preview="' + sel.getAttribute('data-picto-select') + '"]');
    if (src && dst) dst.innerHTML = src.innerHTML;
  });
});
</script>
<?php require __DIR__ . '/inc/layout-bottom.php';
