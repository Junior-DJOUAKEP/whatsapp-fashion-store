<?php
require __DIR__ . '/inc/boot.php';
require_permission('produits.gerer');

$id = (int)($_GET['id'] ?? 0);
$p  = $id ? q('SELECT * FROM produits WHERE id = ? AND supprime_le IS NULL', [$id])->fetch() : null;
if ($id && !$p) { flash('warning', 'Article introuvable (peut-être dans la corbeille).'); redirect(admin_url('articles.php')); }

$cats = categories_pour_articles();
if (!$cats) { flash('info', 'Créez d\'abord un univers et une catégorie pour ranger vos articles.'); redirect(admin_url('categorie-edit.php')); }
if ($p && !in_array((int)$p['categorie_id'], array_column($cats, 'id'), true)) {
    $cur = q('SELECT c.id, c.nom, cp.nom AS parent FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id WHERE c.id = ?', [$p['categorie_id']])->fetch();
    if ($cur) $cats[] = ['id' => (int)$cur['id'], 'label' => ($cur['parent'] ? $cur['parent'] . ' › ' : '') . $cur['nom']];
}

$couleursLib = q('SELECT id, nom, code_hex, famille FROM couleurs WHERE actif = 1 ORDER BY FIELD(famille,"noir","blanc","gris","beige","marron","rouge","rose","orange","jaune","vert","bleu","violet","multi"), nom')->fetchAll();
$couleursById = array_column($couleursLib, null, 'id');
$taillesLib = q('SELECT id, libelle, type FROM tailles ORDER BY FIELD(type,"vetement","chaussure","enfant","unique"), ordre')->fetchAll();
$typesTaille = ['vetement' => 'Vêtements', 'chaussure' => 'Pointures', 'enfant' => 'Enfants', 'unique' => 'Autre'];

// Valeurs du formulaire
$data = $p ?: [
    'nom' => '', 'categorie_id' => int_or_null($_GET['cat'] ?? null), 'reference' => '', 'description' => '', 'details' => '',
    'composition' => '', 'info_taille' => '', 'prix' => '', 'prix_promo' => null, 'promo_debut' => null, 'promo_fin' => null,
    'statut_stock' => 'en_stock', 'gestion_stock' => 0, 'nouveaute_jours' => null, 'statut' => 'publie', 'en_avant' => 0, 'meta_titre' => '', 'meta_description' => '',
];
$selCouleurs = $p ? array_map('intval', q('SELECT couleur_id FROM produit_couleurs WHERE produit_id = ? ORDER BY ordre, id', [$id])->fetchAll(PDO::FETCH_COLUMN)) : [];
$selTailles  = $p ? array_map('intval', q('SELECT taille_id FROM produit_tailles WHERE produit_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN)) : [];
// stock réel existant : ['c{couleur_id}-t{taille_id}' => qte] (0 = sans couleur / sans taille)
$stockInit = [];
if ($p) {
    $pc2c = [];
    foreach (q('SELECT id, couleur_id FROM produit_couleurs WHERE produit_id = ?', [$id])->fetchAll() as $r) $pc2c[(int)$r['id']] = (int)$r['couleur_id'];
    foreach (q('SELECT * FROM produit_stocks WHERE produit_id = ?', [$id])->fetchAll() as $r) {
        $c = (int)$r['couleur_cle'] ? ($pc2c[(int)$r['couleur_cle']] ?? null) : 0;
        if ($c !== null) $stockInit['c' . $c . '-t' . (int)$r['taille_cle']] = (int)$r['quantite'];
    }
}
$errors = [];

if (post_too_large()) $errors[] = 'Les photos envoyées sont trop lourdes en une seule fois. Envoyez-en moins à la fois. ' . upload_limits_text();

// ------------------------------------------------------------------ enregistrement
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    csrf_check();
    $data['nom']          = trim((string)($_POST['nom'] ?? ''));
    $data['categorie_id'] = (int)($_POST['categorie_id'] ?? 0);
    $data['reference']    = mb_strtoupper(trim((string)($_POST['reference'] ?? '')));
    $data['description']  = trim((string)($_POST['description'] ?? ''));
    $data['details']      = trim((string)($_POST['details'] ?? ''));
    $data['composition']  = trim((string)($_POST['composition'] ?? ''));
    $data['info_taille']  = trim((string)($_POST['info_taille'] ?? ''));
    $data['prix']         = int_or_null($_POST['prix'] ?? null);
    $enSolde              = !empty($_POST['en_solde']);
    $data['prix_promo']   = $enSolde ? int_or_null($_POST['prix_promo'] ?? null) : null;
    $data['promo_debut']  = $enSolde ? dt_or_null($_POST['promo_debut'] ?? null) : null;
    $data['promo_fin']    = $enSolde ? dt_or_null($_POST['promo_fin'] ?? null) : null;
    $data['statut_stock'] = in_array($_POST['statut_stock'] ?? '', ['en_stock', 'stock_limite', 'rupture'], true) ? $_POST['statut_stock'] : 'en_stock';
    $data['statut']       = ($_POST['statut'] ?? '') === 'brouillon' ? 'brouillon' : 'publie';
    $data['en_avant']     = !empty($_POST['en_avant']) ? 1 : 0;
    $data['gestion_stock'] = !empty($_POST['gestion_stock']) ? 1 : 0;
    $stockInit = [];
    foreach ((array)($_POST['stock'] ?? []) as $k => $v) if (preg_match('/^c\d+-t\d+$/', (string)$k)) $stockInit[$k] = max(0, min(99999, (int)$v));
    $mode = $_POST['nouveaute_mode'] ?? 'defaut';
    $data['nouveaute_jours'] = $mode === 'jamais' ? 0 : ($mode === 'jours' ? max(1, min(365, (int)($_POST['nouveaute_jours'] ?? 7))) : null);
    $data['meta_titre']       = trim((string)($_POST['meta_titre'] ?? ''));
    $data['meta_description'] = trim((string)($_POST['meta_description'] ?? ''));

    // couleurs dans l'ordre choisi
    $selCouleurs = [];
    foreach (explode(',', (string)($_POST['couleurs_ordre'] ?? '')) as $cid) if (isset($couleursById[(int)$cid])) $selCouleurs[] = (int)$cid;
    foreach ((array)($_POST['couleurs'] ?? []) as $cid) if (isset($couleursById[(int)$cid]) && !in_array((int)$cid, $selCouleurs, true)) $selCouleurs[] = (int)$cid;
    $selCouleurs = array_values(array_unique(array_intersect($selCouleurs, array_map('intval', (array)($_POST['couleurs'] ?? [])))));
    $validTailles = array_map('intval', array_column($taillesLib, 'id'));
    $selTailles = array_values(array_intersect(array_map('intval', (array)($_POST['tailles'] ?? [])), $validTailles));

    if ($data['nom'] === '') $errors[] = 'Le nom de l\'article est obligatoire.';
    if (mb_strlen($data['nom']) > 150) $errors[] = 'Le nom est trop long (150 caractères maximum).';
    if (!in_array($data['categorie_id'], array_column($cats, 'id'), true)) $errors[] = 'Choisissez une catégorie.';
    if (!$data['prix'] || $data['prix'] <= 0) $errors[] = 'Le prix est obligatoire.';
    if ($enSolde) {
        if (!$data['prix_promo']) $errors[] = 'Indiquez le prix soldé (ou décochez « En solde »).';
        elseif ($data['prix'] && $data['prix_promo'] >= $data['prix']) $errors[] = 'Le prix soldé doit être inférieur au prix normal.';
        if ($data['promo_debut'] && $data['promo_fin'] && $data['promo_fin'] <= $data['promo_debut']) $errors[] = 'La fin du solde doit être après son début.';
    }
    if ($data['reference'] !== '' && q('SELECT 1 FROM produits WHERE reference = ?' . ($id ? " AND id <> $id" : ''), [$data['reference']])->fetchColumn()) {
        $errors[] = 'Cette référence est déjà utilisée par un autre article.';
    }

    if (!$errors) {
        $adminId = current_admin()['id'];
        $slug = (!$p || $p['nom'] !== $data['nom']) ? unique_slug('produits', $data['nom'], $id ?: null) : $p['slug'];
        $vals = [$data['categorie_id'], $data['nom'], $slug, $data['reference'] ?: null, $data['description'] ?: null, $data['details'] ?: null,
                 $data['composition'] ?: null, $data['info_taille'] ?: null, $data['prix'], $data['prix_promo'], $data['promo_debut'], $data['promo_fin'],
                 $data['statut_stock'], $data['nouveaute_jours'], $data['statut'], $data['en_avant'], $data['meta_titre'] ?: null, $data['meta_description'] ?: null];

        db()->beginTransaction();
        if ($p) {
            q('UPDATE produits SET categorie_id=?, nom=?, slug=?, reference=?, description=?, details=?, composition=?, info_taille=?, prix=?, prix_promo=?,
               promo_debut=?, promo_fin=?, statut_stock=?, nouveaute_jours=?, statut=?, en_avant=?, meta_titre=?, meta_description=? WHERE id=?', [...$vals, $id]);
        } else {
            q('INSERT INTO produits (categorie_id, nom, slug, reference, description, details, composition, info_taille, prix, prix_promo,
               promo_debut, promo_fin, statut_stock, nouveaute_jours, statut, en_avant, meta_titre, meta_description, cree_par)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$vals, $adminId]);
            $id = (int)db()->lastInsertId();
        }
        if ($data['reference'] === '') q('UPDATE produits SET reference = ? WHERE id = ? AND reference IS NULL', [sprintf('CBK-%06d', $id), $id]);
        if ($data['statut'] === 'publie') q('UPDATE produits SET publie_le = COALESCE(publie_le, NOW()) WHERE id = ?', [$id]);
        if (!empty($_POST['relancer_nouveaute'])) q('UPDATE produits SET publie_le = NOW() WHERE id = ?', [$id]);

        // tailles
        q('DELETE FROM produit_tailles WHERE produit_id = ?', [$id]);
        foreach ($selTailles as $tid) q('INSERT INTO produit_tailles (produit_id, taille_id) VALUES (?, ?)', [$id, $tid]);

        // couleurs : retirer celles décochées (leurs photos avec), ajouter les nouvelles, ranger
        $existants = [];
        foreach (q('SELECT id, couleur_id FROM produit_couleurs WHERE produit_id = ?', [$id])->fetchAll() as $r) $existants[(int)$r['couleur_id']] = (int)$r['id'];
        foreach ($existants as $cid => $pcid) {
            if (!in_array($cid, $selCouleurs, true)) {
                foreach (q('SELECT fichier, miniature FROM produit_images WHERE produit_couleur_id = ?', [$pcid])->fetchAll() as $img) { delete_upload($img['fichier']); delete_upload($img['miniature']); }
                q('DELETE FROM produit_couleurs WHERE id = ?', [$pcid]);
                unset($existants[$cid]);
            }
        }
        foreach ($selCouleurs as $ordre => $cid) {
            if (isset($existants[$cid])) q('UPDATE produit_couleurs SET ordre = ? WHERE id = ?', [$ordre, $existants[$cid]]);
            else { q('INSERT INTO produit_couleurs (produit_id, couleur_id, ordre) VALUES (?,?,?)', [$id, $cid, $ordre]); $existants[$cid] = (int)db()->lastInsertId(); }
        }

        // stock réel par couleur × taille
        $avantStatut = $p['statut_stock'] ?? null;
        q('UPDATE produits SET gestion_stock = ? WHERE id = ?', [$data['gestion_stock'], $id]);
        if ($data['gestion_stock']) {
            q('DELETE FROM produit_stocks WHERE produit_id = ?', [$id]);
            foreach ($selCouleurs ?: [0] as $cid) {
                foreach ($selTailles ?: [0] as $tid) {
                    $qte = $stockInit['c' . $cid . '-t' . $tid] ?? 0;
                    q('INSERT INTO produit_stocks (produit_id, couleur_cle, taille_cle, quantite) VALUES (?,?,?,?)', [$id, $cid ? $existants[$cid] : 0, $tid, $qte]);
                }
            }
            stock_recalculer($id);
        }

        // photos existantes : suppression / ordre
        $aSupprimer = array_map('intval', (array)($_POST['img_supprimer'] ?? []));
        foreach ($aSupprimer as $imgId) {
            $img = q('SELECT fichier, miniature FROM produit_images WHERE id = ? AND produit_id = ?', [$imgId, $id])->fetch();
            if ($img) { delete_upload($img['fichier']); delete_upload($img['miniature']); q('DELETE FROM produit_images WHERE id = ?', [$imgId]); }
        }
        foreach ((array)($_POST['img_ordre'] ?? []) as $imgId => $ordre) {
            q('UPDATE produit_images SET ordre = ? WHERE id = ? AND produit_id = ?', [(int)$ordre, (int)$imgId, $id]);
        }
        db()->commit();

        // nouvelles photos (hors transaction : fichiers sur disque)
        $warnings = [];
        $nbPhotos = 0;
        foreach ((array)($_FILES['photos']['name'] ?? []) as $key => $_) {
            $pcid = null;
            if ($key !== 'commun') {
                $cid = (int)substr((string)$key, 1);
                if (!isset($existants[$cid])) continue;
                $pcid = $existants[$cid];
            }
            $files = uploaded_files([
                'name' => $_FILES['photos']['name'][$key], 'type' => $_FILES['photos']['type'][$key], 'tmp_name' => $_FILES['photos']['tmp_name'][$key],
                'error' => $_FILES['photos']['error'][$key], 'size' => $_FILES['photos']['size'][$key],
            ]);
            $ordre = (int)q('SELECT COALESCE(MAX(ordre), 0) FROM produit_images WHERE produit_id = ? AND ' . ($pcid ? 'produit_couleur_id = ' . $pcid : 'produit_couleur_id IS NULL'), [$id])->fetchColumn();
            foreach (array_slice($files, 0, 12) as $file) {
                $r = save_image($file, 'produits');
                if (is_string($r)) { $warnings[] = $r; continue; }
                q('INSERT INTO produit_images (produit_id, produit_couleur_id, fichier, miniature, ordre) VALUES (?,?,?,?,?)', [$id, $pcid, $r['fichier'], $r['miniature'], ++$ordre]);
                $nbPhotos++;
            }
        }

        journal($p ? 'modifier' : 'creer', 'produit', $id, ['nom' => $data['nom'], 'prix' => $data['prix'], 'prix_promo' => $data['prix_promo'], 'photos_ajoutees' => $nbPhotos]);
        flash('success', 'Article « ' . $data['nom'] . ' » enregistré' . ($nbPhotos ? " ($nbPhotos photo(s) ajoutée(s))" : '') . '.'
            . ($data['statut'] === 'publie' ? ' Il est visible sur le site.' : ' Il est en brouillon (invisible sur le site).'));
        foreach ($warnings as $w) flash('warning', 'Photo non ajoutée : ' . $w);
        $nbAttente = count(array_filter(q('SELECT produit_id, produit_couleur_id, taille_id FROM alertes_stock WHERE produit_id = ? AND prevenu_le IS NULL', [$id])->fetchAll(), 'alerte_disponible'));
        if ($nbAttente) {
            flash('info', $nbAttente . ' client' . ($nbAttente > 1 ? 's attendent' : ' attend') . ' le retour de cet article. Prévenez-' . ($nbAttente > 1 ? 'les' : 'le') . ' depuis « Alertes retour en stock ».');
        }
        if (!q('SELECT 1 FROM produit_images WHERE produit_id = ?', [$id])->fetchColumn()) flash('warning', 'Cet article n\'a encore aucune photo : ajoutez-en pour qu\'il s\'affiche joliment.');
        redirect(admin_url(isset($_POST['continuer']) ? 'article-edit.php?id=' . $id : 'articles.php'));
    }
}

// photos existantes groupées
$images = ['commun' => []];
$pcMap = [];
if ($id) {
    foreach (q('SELECT id, couleur_id FROM produit_couleurs WHERE produit_id = ?', [$id])->fetchAll() as $r) $pcMap[(int)$r['id']] = (int)$r['couleur_id'];
    foreach (q('SELECT * FROM produit_images WHERE produit_id = ? ORDER BY ordre, id', [$id])->fetchAll() as $img) {
        $k = $img['produit_couleur_id'] ? 'c' . $pcMap[(int)$img['produit_couleur_id']] : 'commun';
        $images[$k][] = $img;
    }
}
$nouvMode = $data['nouveaute_jours'] === null ? 'defaut' : ((int)$data['nouveaute_jours'] === 0 ? 'jamais' : 'jours');
$enSolde = $data['prix_promo'] !== null && $data['prix_promo'] !== '';

$photoZone = function (string $key, string $titre, ?array $couleur, array $imgs) { ?>
  <div class="photo-zone" data-zone="<?= h($key) ?>">
    <div class="d-flex align-items-center gap-2 mb-2">
      <?php if ($couleur): ?><span class="swatch" style="background:<?= h($couleur['code_hex']) ?>"></span><?php endif; ?>
      <strong><?= h($titre) ?></strong>
    </div>
    <?php if ($imgs): ?>
      <div class="photo-grid mb-2">
        <?php foreach ($imgs as $img): ?>
          <div class="photo-item">
            <img src="<?= h(url($img['miniature'])) ?>" alt="">
            <div class="d-flex align-items-center justify-content-between gap-1 mt-1">
              <input type="number" class="form-control form-control-sm" name="img_ordre[<?= $img['id'] ?>]" value="<?= (int)$img['ordre'] ?>" aria-label="Ordre" title="Ordre d'affichage">
              <label class="btn btn-sm btn-outline-danger mb-0" title="Supprimer cette photo"><input type="checkbox" class="d-none" name="img_supprimer[]" value="<?= $img['id'] ?>" data-photo-del><?= icon('trash', 14) ?></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <input class="form-control" type="file" name="photos[<?= h($key) ?>][]" accept="image/jpeg,image/png,image/webp" multiple aria-label="Ajouter des photos : <?= h($titre) ?>">
  </div>
<?php };

$pageTitle = $p ? 'Modifier l\'article' : 'Nouvel article';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data" id="articleForm" novalidate>
<?= csrf_field() ?>
<div class="row g-4">
  <div class="col-xl-8">
    <!-- Informations -->
    <section class="panel mb-4">
      <h2 class="panel-title">Informations</h2>
      <div class="mb-3">
        <label class="form-label" for="nom">Nom de l'article <span class="text-danger">*</span></label>
        <input class="form-control" id="nom" name="nom" value="<?= h($data['nom']) ?>" maxlength="150" required placeholder="ex. Robe longue drapée en satin">
      </div>
      <div class="row g-3 mb-3">
        <div class="col-md-7">
          <label class="form-label" for="categorie_id">Catégorie <span class="text-danger">*</span></label>
          <select class="form-select" id="categorie_id" name="categorie_id" required>
            <option value="">Choisir…</option>
            <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"<?= selected((int)$data['categorie_id'] === $c['id']) ?>><?= h($c['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label" for="reference">Référence</label>
          <input class="form-control" id="reference" name="reference" value="<?= h($data['reference']) ?>" maxlength="30" placeholder="Automatique si vide">
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="description">Description</label>
        <textarea class="form-control" id="description" name="description" rows="4" placeholder="Présentez l'article : coupe, style, occasion…"><?= h($data['description']) ?></textarea>
      </div>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label" for="details">Détails produit <span class="small text-secondary">(une ligne = une puce)</span></label>
          <textarea class="form-control" id="details" name="details" rows="4" placeholder="Longueur : midi&#10;Col V&#10;Fermeture éclair dos"><?= h($data['details']) ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="composition">Composition et entretien <span class="small text-secondary">(une ligne = une puce)</span></label>
          <textarea class="form-control" id="composition" name="composition" rows="4" placeholder="100 % coton&#10;Lavage à 30 °C"><?= h($data['composition']) ?></textarea>
        </div>
      </div>
    </section>

    <!-- Couleurs et photos -->
    <section class="panel mb-4">
      <h2 class="panel-title">Couleurs disponibles et photos</h2>
      <p class="small text-secondary">Tapez une couleur (ex. « bleu ») puis cochez. Chaque couleur cochée a ses propres photos : sur le site, cliquer la pastille montre les photos de cette couleur.</p>
      <input type="search" class="form-control mb-2" id="colorSearch" placeholder="Rechercher une couleur : bleu, marine, rose…" aria-label="Rechercher une couleur">
      <div class="selected-colors mb-2" id="selectedColors" aria-live="polite"></div>
      <div class="color-library" id="colorLibrary">
        <?php foreach ($couleursLib as $c): ?>
          <label class="color-option" data-name="<?= h(mb_strtolower($c['nom'] . ' ' . $c['famille'])) ?>">
            <input type="checkbox" name="couleurs[]" value="<?= $c['id'] ?>" data-hex="<?= h($c['code_hex']) ?>" data-label="<?= h($c['nom']) ?>"<?= checked(in_array((int)$c['id'], $selCouleurs, true)) ?>>
            <span class="swatch" style="background:<?= h($c['code_hex']) ?>"></span><span><?= h($c['nom']) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <input type="hidden" name="couleurs_ordre" id="couleursOrdre" value="<?= h(implode(',', $selCouleurs)) ?>">
      <p class="small text-secondary mt-2 mb-0">Une couleur manque ? L'administratrice principale peut l'ajouter dans <em>Couleurs</em>.</p>

      <hr class="my-4">
      <div id="photoZones" class="d-grid gap-3">
        <?php $photoZone('commun', 'Photos communes à toutes les couleurs' . ($selCouleurs ? ' (facultatif)' : ''), null, $images['commun']); ?>
        <?php foreach ($selCouleurs as $cid): $photoZone('c' . $cid, 'Photos — ' . $couleursById[$cid]['nom'], $couleursById[$cid], $images['c' . $cid] ?? []); endforeach; ?>
      </div>
      <template id="photoZoneTpl">
        <div class="photo-zone" data-zone="__KEY__">
          <div class="d-flex align-items-center gap-2 mb-2"><span class="swatch" style="background:__HEX__"></span><strong>Photos — __LABEL__</strong></div>
          <input class="form-control" type="file" name="photos[__KEY__][]" accept="image/jpeg,image/png,image/webp" multiple aria-label="Ajouter des photos : __LABEL__">
        </div>
      </template>
      <p class="small text-secondary mt-3 mb-0">JPG, PNG ou WEBP, 12 Mo maximum par photo : elles sont redimensionnées et compressées automatiquement. L'ordre (petit nombre = en premier) se règle sous chaque photo. <?= h(upload_limits_text()) ?></p>
    </section>

    <!-- Tailles -->
    <section class="panel mb-4">
      <h2 class="panel-title">Tailles disponibles</h2>
      <?php foreach ($typesTaille as $type => $lbl):
          $ts = array_filter($taillesLib, fn($t) => $t['type'] === $type); if (!$ts) continue; ?>
        <div class="mb-3">
          <div class="d-flex align-items-center gap-2 mb-2"><strong class="small"><?= $lbl ?></strong>
            <button type="button" class="btn btn-link btn-sm p-0" data-check-group="<?= $type ?>">tout cocher</button></div>
          <div class="d-flex flex-wrap gap-2">
            <?php foreach ($ts as $t): ?>
              <input type="checkbox" class="btn-check" id="t<?= $t['id'] ?>" name="tailles[]" value="<?= $t['id'] ?>" data-group="<?= $type ?>"<?= checked(in_array((int)$t['id'], $selTailles, true)) ?>>
              <label class="btn btn-outline-dark btn-size" for="t<?= $t['id'] ?>"><?= h($t['libelle']) ?></label>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <label class="form-label mt-2" for="info_taille">Information taille (facultatif)</label>
      <input class="form-control" id="info_taille" name="info_taille" value="<?= h($data['info_taille']) ?>" maxlength="255" placeholder="ex. Le mannequin mesure 1,72 m et porte du M · Taille normalement">
    </section>

    <!-- Stock réel -->
    <section class="panel mb-4">
      <h2 class="panel-title">Stock réel <span class="badge text-bg-light fw-normal">facultatif</span></h2>
      <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" role="switch" id="gestion_stock" name="gestion_stock" value="1"<?= checked((bool)$data['gestion_stock']) ?>>
        <label class="form-check-label fw-semibold" for="gestion_stock">Suivre les quantités de cet article</label>
      </div>
      <p class="small text-secondary mb-3">Indiquez combien de pièces vous avez par couleur et par taille. Quand une commande passe à « Confirmée », les quantités baissent toutes seules ; à 0, la taille s'affiche « épuisée » et l'article passe en rupture s'il n'en reste plus du tout. Une commande annulée remet les pièces en stock.</p>
      <div id="stockGrid" class="<?= $data['gestion_stock'] ? '' : 'd-none' ?>"></div>
      <script type="application/json" id="stockInit"><?= json_encode((object)$stockInit) ?></script>
    </section>

    <details class="panel mb-4">
      <summary class="fw-semibold">Référencement Google (facultatif)</summary>
      <div class="mt-3">
        <label class="form-label" for="meta_titre">Titre Google</label>
        <input class="form-control mb-3" id="meta_titre" name="meta_titre" maxlength="160" value="<?= h($data['meta_titre']) ?>" placeholder="Vide = nom de l'article">
        <label class="form-label" for="meta_description">Description Google</label>
        <textarea class="form-control" id="meta_description" name="meta_description" maxlength="255" rows="2" placeholder="Vide = début de la description"><?= h($data['meta_description']) ?></textarea>
      </div>
    </details>
  </div>

  <div class="col-xl-4">
    <div class="sticky-xl-top" style="top:84px">
      <!-- Prix -->
      <section class="panel mb-4">
        <h2 class="panel-title">Prix</h2>
        <label class="form-label" for="prix">Prix normal (FCFA) <span class="text-danger">*</span></label>
        <input class="form-control form-control-lg mb-3" id="prix" name="prix" type="number" min="1" step="1" inputmode="numeric" value="<?= h($data['prix']) ?>" required>
        <div class="form-check form-switch mb-2">
          <input class="form-check-input" type="checkbox" role="switch" id="en_solde" name="en_solde" value="1"<?= checked($enSolde) ?>>
          <label class="form-check-label fw-semibold" for="en_solde">En solde</label>
        </div>
        <div id="soldeFields" class="<?= $enSolde ? '' : 'd-none' ?>">
          <div class="row g-2 mb-2">
            <div class="col-7"><label class="form-label small" for="prix_promo">Prix soldé (FCFA)</label><input class="form-control" id="prix_promo" name="prix_promo" type="number" min="1" inputmode="numeric" value="<?= h($data['prix_promo']) ?>"></div>
            <div class="col-5"><label class="form-label small" for="promo_pct">ou remise %</label><input class="form-control" id="promo_pct" type="number" min="1" max="90" inputmode="numeric"></div>
          </div>
          <p class="small mb-2" id="promoPreview"></p>
          <label class="form-label small" for="promo_debut">Début (facultatif)</label>
          <input class="form-control mb-2" id="promo_debut" name="promo_debut" type="datetime-local" value="<?= h(dt_input($data['promo_debut'])) ?>">
          <label class="form-label small" for="promo_fin">Fin (facultatif : le prix normal revient tout seul)</label>
          <input class="form-control" id="promo_fin" name="promo_fin" type="datetime-local" value="<?= h(dt_input($data['promo_fin'])) ?>">
        </div>
      </section>

      <!-- Publication -->
      <section class="panel mb-4">
        <h2 class="panel-title">Publication</h2>
        <label class="form-label" for="statut">Statut</label>
        <select class="form-select mb-3" id="statut" name="statut">
          <option value="publie"<?= selected($data['statut'] === 'publie') ?>>Publié (visible sur le site)</option>
          <option value="brouillon"<?= selected($data['statut'] === 'brouillon') ?>>Brouillon (invisible)</option>
        </select>
        <label class="form-label" for="statut_stock">Disponibilité</label>
        <p class="small text-secondary mb-1 <?= $data['gestion_stock'] ? '' : 'd-none' ?>" id="stockAutoNote">Calculée automatiquement d'après les quantités (stock réel activé).</p>
        <select class="form-select mb-3" id="statut_stock" name="statut_stock"<?= $data['gestion_stock'] ? ' disabled' : '' ?>>
          <option value="en_stock"<?= selected($data['statut_stock'] === 'en_stock') ?>>En stock</option>
          <option value="stock_limite"<?= selected($data['statut_stock'] === 'stock_limite') ?>>Stock limité (« Plus que quelques pièces »)</option>
          <option value="rupture"<?= selected($data['statut_stock'] === 'rupture') ?>>Rupture (visible mais non commandable)</option>
        </select>
        <div class="form-check form-switch mb-3">
          <input class="form-check-input" type="checkbox" role="switch" id="en_avant" name="en_avant" value="1"<?= checked((bool)$data['en_avant']) ?>>
          <label class="form-check-label" for="en_avant">Mettre en avant sur l'accueil</label>
        </div>
        <fieldset>
          <legend class="form-label fs-6">Badge « Nouveauté »</legend>
          <div class="form-check"><input class="form-check-input" type="radio" name="nouveaute_mode" id="nm1" value="defaut"<?= checked($nouvMode === 'defaut') ?>><label class="form-check-label" for="nm1">Durée par défaut (<?= setting_int('nouveaute_jours', 7) ?> jours)</label></div>
          <div class="form-check d-flex align-items-center gap-2"><input class="form-check-input" type="radio" name="nouveaute_mode" id="nm2" value="jours"<?= checked($nouvMode === 'jours') ?>>
            <label class="form-check-label" for="nm2">Pendant</label>
            <input class="form-control form-control-sm" style="width:80px" type="number" min="1" max="365" name="nouveaute_jours" value="<?= $nouvMode === 'jours' ? (int)$data['nouveaute_jours'] : 14 ?>" aria-label="Nombre de jours"> jours</div>
          <div class="form-check"><input class="form-check-input" type="radio" name="nouveaute_mode" id="nm3" value="jamais"<?= checked($nouvMode === 'jamais') ?>><label class="form-check-label" for="nm3">Jamais</label></div>
          <?php if ($p && $p['publie_le']): ?>
            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="relancer" name="relancer_nouveaute" value="1"><label class="form-check-label small" for="relancer">Relancer le badge à partir d'aujourd'hui (publié le <?= h(date('d/m/Y', strtotime($p['publie_le']))) ?>)</label></div>
          <?php endif; ?>
        </fieldset>
      </section>

      <div class="d-grid gap-2">
        <button class="btn btn-dark btn-lg">Enregistrer</button>
        <button class="btn btn-outline-dark" name="continuer" value="1">Enregistrer et rester sur la page</button>
        <?php if ($p && $p['statut'] === 'publie'): ?><a class="btn btn-light" href="<?= h(produit_url($p)) ?>" target="_blank" rel="noopener">Voir sur le site</a><?php endif; ?>
        <a href="<?= h(admin_url('articles.php')) ?>" class="btn btn-link">Annuler</a>
      </div>
    </div>
  </div>
</div>
</form>
<script>
(function () {
  var form = document.getElementById('articleForm'), grid = document.getElementById('stockGrid'), sw = document.getElementById('gestion_stock');
  var init = {}; try { init = JSON.parse(document.getElementById('stockInit').textContent) || {}; } catch (e) {}
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
  var lire = function () { Array.prototype.forEach.call(grid.querySelectorAll('input[data-k]'), function (i) { init[i.getAttribute('data-k')] = i.value; }); };
  var dessiner = function () {
    lire();
    var cols = Array.prototype.filter.call(form.querySelectorAll('input[name="couleurs[]"]'), function (c) { return c.checked; })
      .map(function (c) { return { id: c.value, nom: c.getAttribute('data-label'), hex: c.getAttribute('data-hex') }; });
    var ordre = (document.getElementById('couleursOrdre').value || '').split(',');
    cols.sort(function (a, b) { return ordre.indexOf(a.id) - ordre.indexOf(b.id); });
    var tails = Array.prototype.filter.call(form.querySelectorAll('input[name="tailles[]"]'), function (t) { return t.checked; })
      .map(function (t) { return { id: t.value, nom: form.querySelector('label[for="' + t.id + '"]').textContent }; });
    if (!cols.length) cols = [{ id: '0', nom: '', hex: '' }];
    if (!tails.length) tails = [{ id: '0', nom: 'Quantité' }];
    var h = '<div class="table-responsive"><table class="table table-sm align-middle stock-table mb-1"><thead><tr><th></th>';
    tails.forEach(function (t) { h += '<th class="text-center">' + esc(t.nom) + '</th>'; });
    h += '<th class="text-end">Total</th></tr></thead><tbody>';
    cols.forEach(function (c) {
      h += '<tr><th class="text-nowrap">' + (c.hex ? '<span class="swatch me-1" style="background:' + esc(c.hex) + '"></span>' : '') + esc(c.nom || 'Stock') + '</th>';
      tails.forEach(function (t) {
        var k = 'c' + c.id + '-t' + t.id, v = init[k] !== undefined ? init[k] : 0;
        h += '<td><input class="form-control form-control-sm text-center" type="number" min="0" inputmode="numeric" name="stock[' + k + ']" data-k="' + k + '" value="' + esc(String(v)) + '"></td>';
      });
      h += '<td class="text-end fw-semibold" data-row-total></td></tr>';
    });
    grid.innerHTML = h + '</tbody></table></div><p class="small text-secondary mb-0">Total : <strong data-total></strong> pièce(s)</p>';
    totaux();
  };
  var totaux = function () {
    var all = 0;
    Array.prototype.forEach.call(grid.querySelectorAll('tbody tr'), function (tr) {
      var t = 0; Array.prototype.forEach.call(tr.querySelectorAll('input'), function (i) { t += Math.max(0, +i.value || 0); });
      tr.querySelector('[data-row-total]').textContent = t; all += t;
    });
    var e = grid.querySelector('[data-total]'); if (e) e.textContent = all;
  };
  grid.addEventListener('input', totaux);
  form.addEventListener('change', function (e) {
    if (e.target.name === 'couleurs[]' || e.target.name === 'tailles[]') setTimeout(dessiner, 0);
  });
  document.querySelectorAll('[data-check-group]').forEach(function (b) { b.addEventListener('click', function () { setTimeout(dessiner, 0); }); });
  sw.addEventListener('change', function () {
    grid.classList.toggle('d-none', !sw.checked);
    document.getElementById('statut_stock').disabled = sw.checked;
    document.getElementById('stockAutoNote').classList.toggle('d-none', !sw.checked);
    if (sw.checked) dessiner();
  });
  dessiner();
})();
</script>
<?php require __DIR__ . '/inc/layout-bottom.php';
