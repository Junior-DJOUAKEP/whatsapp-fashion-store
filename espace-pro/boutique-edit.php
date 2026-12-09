<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

$id = (int)($_GET['id'] ?? 0);
$b = $id ? q('SELECT * FROM boutiques WHERE id = ?', [$id])->fetch() : null;
if ($id && !$b) redirect(admin_url('boutiques.php'));
$data = $b ?: ['nom' => '', 'adresse' => '', 'repere' => '', 'ville' => 'Douala', 'telephone' => '', 'whatsapp' => '', 'latitude' => null, 'longitude' => null,
               'horaires' => '{"1":{"o":"09:00","f":"19:00"},"2":{"o":"09:00","f":"19:00"},"3":{"o":"09:00","f":"19:00"},"4":{"o":"09:00","f":"19:00"},"5":{"o":"09:00","f":"19:00"},"6":{"o":"09:00","f":"19:00"},"7":null}',
               'horaires_note' => '', 'description' => '', 'retrait' => 1, 'actif' => 1];
$errors = [];
if (post_too_large()) $errors[] = 'Photos trop lourdes en une seule fois. ' . upload_limits_text();

/** Extrait latitude/longitude d'un lien Google Maps (formats @lat,lng / q=lat,lng / !3dlat!4dlng). */
function coords_from_link(string $s): ?array
{
    $s = urldecode($s);
    foreach (['/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', '/@(-?\d+\.\d+),\s*(-?\d+\.\d+)/', '/[?&](?:q|query|ll|destination)=(-?\d+\.\d+),\s*(-?\d+\.\d+)/', '/^\s*(-?\d+\.\d+)\s*[,; ]\s*(-?\d+\.\d+)\s*$/'] as $re) {
        if (preg_match($re, $s, $m)) return [(float)$m[1], (float)$m[2]];
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    csrf_check();
    foreach (['nom', 'adresse', 'repere', 'ville', 'telephone', 'horaires_note', 'description'] as $k) $data[$k] = trim((string)($_POST[$k] ?? ''));
    $data['whatsapp'] = preg_replace('/\D/', '', (string)($_POST['whatsapp'] ?? ''));
    if ($data['whatsapp'] !== '' && strlen($data['whatsapp']) === 9) $data['whatsapp'] = '237' . $data['whatsapp'];
    $data['retrait'] = isset($_POST['retrait']) ? 1 : 0;
    $data['actif'] = isset($_POST['actif']) ? 1 : 0;

    // GPS : lien collé prioritaire, sinon champs latitude / longitude
    $lat = trim(str_replace(',', '.', (string)($_POST['latitude'] ?? '')));
    $lng = trim(str_replace(',', '.', (string)($_POST['longitude'] ?? '')));
    if (trim((string)($_POST['lien_maps'] ?? '')) !== '') {
        $c = coords_from_link((string)$_POST['lien_maps']);
        if ($c) [$lat, $lng] = $c;
        else $errors[] = 'Impossible de lire les coordonnées dans ce lien. Utilisez « Ma position actuelle » ou saisissez latitude et longitude (les liens courts maps.app.goo.gl ne contiennent pas les coordonnées : ouvrez-les d\'abord puis copiez l\'adresse complète).';
    }
    if ($lat === '' && $lng === '') { $data['latitude'] = $data['longitude'] = null; }
    elseif (!is_numeric($lat) || !is_numeric($lng) || abs((float)$lat) > 90 || abs((float)$lng) > 180) { $errors[] = 'Coordonnées GPS invalides (ex. latitude 4.0511, longitude 9.7679).'; }
    else { $data['latitude'] = round((float)$lat, 7); $data['longitude'] = round((float)$lng, 7); }

    $h = [];
    foreach (JOURS as $n => $j) {
        $o = (string)($_POST['h'][$n]['o'] ?? ''); $f = (string)($_POST['h'][$n]['f'] ?? '');
        $ferme = !empty($_POST['h'][$n]['ferme']);
        if (!$ferme && preg_match('/^\d{2}:\d{2}$/', $o) && preg_match('/^\d{2}:\d{2}$/', $f)) {
            if ($f <= $o) $errors[] = JOURS[$n] . ' : l\'heure de fermeture doit être après l\'ouverture.';
            $h[$n] = ['o' => $o, 'f' => $f];
        } else $h[$n] = null;
    }
    $data['horaires'] = json_encode($h);
    if ($data['nom'] === '') $errors[] = 'Le nom est obligatoire (ex. « Boutique Akwa »).';

    if (!$errors) {
        $vals = [$data['nom'], $data['adresse'] ?: null, $data['repere'] ?: null, $data['ville'] ?: null, $data['telephone'] ?: null, $data['whatsapp'] ?: null,
                 $data['latitude'], $data['longitude'], $data['horaires'], $data['horaires_note'] ?: null, $data['description'] ?: null, $data['retrait'], $data['actif']];
        if ($b) q('UPDATE boutiques SET nom=?, adresse=?, repere=?, ville=?, telephone=?, whatsapp=?, latitude=?, longitude=?, horaires=?, horaires_note=?, description=?, retrait=?, actif=? WHERE id=?', [...$vals, $id]);
        else {
            $ordre = (int)q('SELECT COALESCE(MAX(ordre),0)+10 FROM boutiques')->fetchColumn();
            q('INSERT INTO boutiques (nom, adresse, repere, ville, telephone, whatsapp, latitude, longitude, horaires, horaires_note, description, retrait, actif, ordre) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$vals, $ordre]);
            $id = (int)db()->lastInsertId();
        }
        foreach (array_map('intval', (array)($_POST['photo_supprimer'] ?? [])) as $pid) {
            $ph = q('SELECT * FROM boutique_photos WHERE id = ? AND boutique_id = ?', [$pid, $id])->fetch();
            if ($ph) { delete_upload($ph['fichier']); delete_upload($ph['miniature']); q('DELETE FROM boutique_photos WHERE id = ?', [$pid]); }
        }
        foreach ((array)($_POST['photo_ordre'] ?? []) as $pid => $o) q('UPDATE boutique_photos SET ordre = ? WHERE id = ? AND boutique_id = ?', [(int)$o, (int)$pid, $id]);
        $ordre = (int)q('SELECT COALESCE(MAX(ordre),0) FROM boutique_photos WHERE boutique_id = ?', [$id])->fetchColumn();
        $warn = [];
        foreach (array_slice(uploaded_files($_FILES['photos'] ?? null), 0, 12) as $file) {
            $r = save_image($file, 'boutiques');
            if (is_string($r)) { $warn[] = $r; continue; }
            q('INSERT INTO boutique_photos (boutique_id, fichier, miniature, ordre) VALUES (?,?,?,?)', [$id, $r['fichier'], $r['miniature'], ++$ordre]);
        }
        journal($b ? 'modifier' : 'creer', 'boutique', $id, ['nom' => $data['nom']]);
        flash('success', 'Point de vente « ' . $data['nom'] . ' » enregistré.');
        foreach ($warn as $w) flash('warning', 'Photo non ajoutée : ' . $w);
        redirect(admin_url(isset($_POST['rester']) ? 'boutique-edit.php?id=' . $id : 'boutiques.php'));
    }
}

$hor = boutique_horaires(['horaires' => $data['horaires']]);
$photos = $id ? boutique_photos($id) : [];
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true) || str_starts_with($_SERVER['HTTP_HOST'] ?? '', 'localhost:') || str_starts_with($_SERVER['HTTP_HOST'] ?? '', '127.0.0.1:');

$pageTitle = $b ? 'Modifier « ' . $b['nom'] . ' »' : 'Nouveau point de vente';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="row g-4">
  <?= csrf_field() ?>
  <div class="col-xl-7">
    <section class="panel mb-4">
      <h2 class="panel-title">Informations</h2>
      <div class="row g-3">
        <div class="col-md-7"><label class="form-label" for="nom">Nom du point de vente <span class="text-danger">*</span></label><input class="form-control" id="nom" name="nom" value="<?= h($data['nom']) ?>" required maxlength="100" placeholder="ex. Boutique Akwa"></div>
        <div class="col-md-5"><label class="form-label" for="ville">Ville</label><input class="form-control" id="ville" name="ville" value="<?= h($data['ville']) ?>" maxlength="100"></div>
        <div class="col-12"><label class="form-label" for="adresse">Adresse / quartier</label><input class="form-control" id="adresse" name="adresse" value="<?= h($data['adresse']) ?>" maxlength="255" placeholder="ex. Akwa, boulevard de la Liberté"></div>
        <div class="col-12"><label class="form-label" for="repere">Repère pour nous trouver</label><input class="form-control" id="repere" name="repere" value="<?= h($data['repere']) ?>" maxlength="255" placeholder="ex. Face à la pharmacie du Centre, 1er étage de l'immeuble bleu"></div>
        <div class="col-md-6"><label class="form-label" for="telephone">Téléphone de la boutique</label><input class="form-control" id="telephone" name="telephone" value="<?= h($data['telephone']) ?>" maxlength="30" inputmode="tel" placeholder="+237 6XX XX XX XX"></div>
        <div class="col-md-6"><label class="form-label" for="whatsapp">WhatsApp de la boutique (facultatif)</label><input class="form-control" id="whatsapp" name="whatsapp" value="<?= h($data['whatsapp']) ?>" maxlength="20" inputmode="tel" placeholder="Vide = numéro WhatsApp général"></div>
        <div class="col-12"><label class="form-label" for="description">Petit texte de présentation (facultatif)</label><textarea class="form-control" id="description" name="description" rows="3" placeholder="ex. Notre boutique principale : essayage sur place, conseils personnalisés…"><?= h($data['description']) ?></textarea></div>
      </div>
    </section>

    <section class="panel mb-4">
      <h2 class="panel-title">Horaires d'ouverture</h2>
      <p class="small text-secondary">Le site affiche automatiquement « Ouvert » ou « Fermé » selon l'heure de Douala.</p>
      <div class="table-responsive"><table class="table align-middle mb-2">
        <thead><tr><th>Jour</th><th>Ouverture</th><th>Fermeture</th><th class="text-center">Fermé</th></tr></thead>
        <tbody>
        <?php foreach (JOURS as $n => $j): $d = $hor[$n]; ?>
          <tr data-jour>
            <td class="fw-semibold"><?= $j ?></td>
            <td><input class="form-control" type="time" name="h[<?= $n ?>][o]" value="<?= h($d['o'] ?? '09:00') ?>" aria-label="Ouverture <?= $j ?>"<?= $d ? '' : ' disabled' ?>></td>
            <td><input class="form-control" type="time" name="h[<?= $n ?>][f]" value="<?= h($d['f'] ?? '19:00') ?>" aria-label="Fermeture <?= $j ?>"<?= $d ? '' : ' disabled' ?>></td>
            <td class="text-center"><input class="form-check-input" type="checkbox" name="h[<?= $n ?>][ferme]" value="1"<?= checked(!$d) ?> data-ferme aria-label="<?= $j ?> fermé"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <button type="button" class="btn btn-sm btn-light" data-copy-lundi>Appliquer les horaires du lundi à tous les jours ouverts</button>
      <div class="mt-3"><label class="form-label" for="horaires_note">Remarque (facultatif)</label><input class="form-control" id="horaires_note" name="horaires_note" value="<?= h($data['horaires_note']) ?>" maxlength="255" placeholder="ex. Fermé les jours fériés"></div>
    </section>

    <section class="panel mb-4">
      <h2 class="panel-title">Photos de la boutique</h2>
      <p class="small text-secondary">Vitrine, intérieur, enseigne : elles rassurent et donnent envie de venir.</p>
      <?php if ($photos): ?>
        <div class="photo-grid mb-3">
          <?php foreach ($photos as $ph): ?>
            <div class="photo-item">
              <img src="<?= h(url($ph['miniature'])) ?>" alt="">
              <div class="d-flex align-items-center justify-content-between gap-1 mt-1">
                <input type="number" class="form-control form-control-sm" name="photo_ordre[<?= $ph['id'] ?>]" value="<?= (int)$ph['ordre'] ?>" aria-label="Ordre">
                <label class="btn btn-sm btn-outline-danger mb-0" title="Supprimer"><input type="checkbox" class="d-none" name="photo_supprimer[]" value="<?= $ph['id'] ?>" data-photo-del><?= icon('trash', 14) ?></label>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <input class="form-control" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple aria-label="Ajouter des photos">
    </section>
  </div>

  <div class="col-xl-5">
    <section class="panel mb-4">
      <h2 class="panel-title">Localisation GPS</h2>
      <p class="small text-secondary">Sert à afficher la carte et le bouton « Itinéraire ». Pas besoin d'être référencé sur Google Maps.</p>
      <button type="button" class="btn btn-dark w-100 mb-2" id="btnGeo" <?= $https ? '' : 'disabled' ?>>📍 Utiliser ma position actuelle</button>
      <p class="small text-secondary mb-3"><?= $https ? 'À faire sur le téléphone, <strong>en étant dans la boutique</strong>. Autorisez la localisation quand le navigateur le demande.' : 'Disponible une fois le site en https:// (ou en local sur localhost).' ?></p>
      <p class="small text-danger mb-2" id="geoMsg" hidden></p>
      <div class="row g-2 mb-3">
        <div class="col-6"><label class="form-label small" for="latitude">Latitude</label><input class="form-control" id="latitude" name="latitude" value="<?= h($data['latitude']) ?>" inputmode="decimal" placeholder="4.0511"></div>
        <div class="col-6"><label class="form-label small" for="longitude">Longitude</label><input class="form-control" id="longitude" name="longitude" value="<?= h($data['longitude']) ?>" inputmode="decimal" placeholder="9.7679"></div>
      </div>
      <label class="form-label small" for="lien_maps">…ou collez un lien Google Maps (facultatif)</label>
      <input class="form-control mb-3" id="lien_maps" name="lien_maps" placeholder="https://www.google.com/maps/…@4.05,9.76…">
      <div class="map-preview" id="mapPreview">
        <?php if (boutique_a_gps($data)): ?><iframe src="<?= h(carte_url($data)) ?>" title="Aperçu de la position" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
        <?php else: ?><p class="small text-secondary m-0 p-4 text-center">L'aperçu de la carte s'affichera ici.</p><?php endif; ?>
      </div>
      <p class="small text-secondary mt-2 mb-0">Vérifiez que le repère rouge est bien sur la boutique. Sinon, ajustez les chiffres.</p>
    </section>

    <section class="panel mb-4">
      <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="retrait" name="retrait" value="1"<?= checked((bool)$data['retrait']) ?>><label class="form-check-label" for="retrait">Les clients peuvent retirer leurs commandes ici</label></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="actif" name="actif" value="1"<?= checked((bool)$data['actif']) ?>><label class="form-check-label" for="actif">Afficher sur le site</label></div>
    </section>
    <div class="d-grid gap-2">
      <button class="btn btn-dark btn-lg">Enregistrer</button>
      <button class="btn btn-outline-dark" name="rester" value="1">Enregistrer et rester sur la page</button>
      <a class="btn btn-link" href="<?= h(admin_url('boutiques.php')) ?>">Annuler</a>
    </div>
  </div>
</form>
<script>
(function () {
  var lat = document.getElementById('latitude'), lng = document.getElementById('longitude'), box = document.getElementById('mapPreview'), msg = document.getElementById('geoMsg'), link = document.getElementById('lien_maps');
  var preview = function () {
    var a = parseFloat(String(lat.value).replace(',', '.')), b = parseFloat(String(lng.value).replace(',', '.'));
    if (isNaN(a) || isNaN(b)) return;
    box.innerHTML = '<iframe src="https://maps.google.com/maps?q=' + a + ',' + b + '&z=17&hl=fr&output=embed" title="Aperçu de la position" loading="lazy"></iframe>';
  };
  lat.addEventListener('change', preview); lng.addEventListener('change', preview);
  link.addEventListener('input', function () {
    var s = decodeURIComponent(link.value), m = s.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/) || s.match(/@(-?\d+\.\d+),\s*(-?\d+\.\d+)/) || s.match(/[?&](?:q|query|ll|destination)=(-?\d+\.\d+),\s*(-?\d+\.\d+)/) || s.match(/^\s*(-?\d+\.\d+)\s*[,; ]\s*(-?\d+\.\d+)\s*$/);
    if (m) { lat.value = m[1]; lng.value = m[2]; preview(); msg.hidden = true; }
    else if (s.indexOf('goo.gl') !== -1) { msg.hidden = false; msg.textContent = 'Lien court : ouvrez-le d\'abord dans le navigateur puis copiez l\'adresse complète, ou utilisez « Ma position actuelle ».'; }
  });
  var btn = document.getElementById('btnGeo');
  if (btn) btn.addEventListener('click', function () {
    if (!navigator.geolocation) { msg.hidden = false; msg.textContent = 'Ce navigateur ne permet pas la localisation.'; return; }
    btn.disabled = true; btn.textContent = 'Recherche de la position…';
    navigator.geolocation.getCurrentPosition(function (p) {
      lat.value = p.coords.latitude.toFixed(7); lng.value = p.coords.longitude.toFixed(7); preview();
      btn.disabled = false; btn.textContent = '📍 Position trouvée (précision ~' + Math.round(p.coords.accuracy) + ' m) — recommencer';
      msg.hidden = true;
    }, function (e) {
      btn.disabled = false; btn.textContent = '📍 Utiliser ma position actuelle';
      msg.hidden = false; msg.textContent = e.code === 1 ? 'Localisation refusée : autorisez-la dans les réglages du navigateur.' : 'Position introuvable : activez le GPS du téléphone et réessayez à l\'extérieur ou près d\'une fenêtre.';
    }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
  });
  document.querySelectorAll('[data-ferme]').forEach(function (c) {
    c.addEventListener('change', function () { c.closest('tr').querySelectorAll('input[type=time]').forEach(function (t) { t.disabled = c.checked; }); });
  });
  var copy = document.querySelector('[data-copy-lundi]');
  copy.addEventListener('click', function () {
    var rows = document.querySelectorAll('[data-jour]'), o = rows[0].querySelectorAll('input[type=time]');
    rows.forEach(function (r) { var t = r.querySelectorAll('input[type=time]'); if (!t[0].disabled) { t[0].value = o[0].value; t[1].value = o[1].value; } });
  });
})();
</script>
<?php require __DIR__ . '/inc/layout-bottom.php';
