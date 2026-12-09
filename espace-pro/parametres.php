<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

$groupes = [
    'general'   => 'Général',
    'contact'   => 'Contact',
    'reseaux'   => 'Réseaux sociaux',
    'bandeau'   => 'Bandeau d\'annonce',
    'accueil'   => 'Accueil',
    'textes'    => 'Textes du site',
    'catalogue' => 'Catalogue',
    'commande'  => 'Commande WhatsApp',
    'appli'     => 'Application téléphone',
    'seo'       => 'Google',
    'securite'  => 'Sécurité',
];
$params = q("SELECT * FROM parametres WHERE groupe IN ('" . implode("','", array_keys($groupes)) . "') ORDER BY FIELD(groupe,'" . implode("','", array_keys($groupes)) . "'), cle")->fetchAll();
$onglet = isset($groupes[$_GET['g'] ?? '']) ? $_GET['g'] : 'general';
$errors = [];
if (post_too_large()) $errors[] = 'Image trop lourde. ' . upload_limits_text();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    csrf_check();
    $onglet = isset($groupes[$_POST['g'] ?? '']) ? $_POST['g'] : 'general';
    $avant = settings();
    foreach ($params as $p) {
        if ($p['groupe'] !== $onglet) continue;
        $k = $p['cle'];
        switch ($p['type']) {
            case 'booleen':
                $v = isset($_POST[$k]) ? '1' : '0';
                break;
            case 'nombre':
                $v = (string)max(0, (int)($_POST[$k] ?? 0));
                break;
            case 'couleur':
                $v = preg_match('/^#[0-9A-Fa-f]{6}$/', (string)($_POST[$k] ?? '')) ? strtoupper($_POST[$k]) : $p['valeur'];
                break;
            case 'image':
                $files = uploaded_files($_FILES[$k] ?? null);
                if (!$files) continue 2;
                $isIco = strtolower(pathinfo($files[0]['name'], PATHINFO_EXTENSION)) === 'ico';
                if ($isIco) {
                    if ($files[0]['size'] > 200000 || !is_uploaded_file($files[0]['tmp_name'])) { $errors[] = 'Favicon invalide.'; continue 2; }
                    $rel = 'uploads/site/favicon-' . bin2hex(random_bytes(4)) . '.ico';
                    move_uploaded_file($files[0]['tmp_name'], ROOT_PATH . '/' . $rel);
                } else {
                    $r = save_image($files[0], 'site', ['big' => $k === 'favicon' ? 256 : 600, 'thumb' => 0, 'keep_png' => true]);
                    if (is_string($r)) { $errors[] = $p['libelle'] . ' : ' . $r; continue 2; }
                    $rel = $r['fichier'];
                }
                if ($p['valeur'] && str_starts_with($p['valeur'], 'uploads/site/') && !str_contains($p['valeur'], 'elegance-logo') && !str_ends_with($p['valeur'], 'favicon.ico')) delete_upload($p['valeur']);
                $v = $rel;
                break;
            default:
                $v = trim((string)($_POST[$k] ?? ''));
                if ($k === 'whatsapp_numero') {
                    $v = preg_replace('/\D/', '', $v);
                    if ($v !== '' && strlen($v) === 9) $v = '237' . $v;
                    if ($v !== '' && (strlen($v) < 11 || strlen($v) > 15)) { $errors[] = 'Numéro WhatsApp invalide : mettez l\'indicatif, ex. 237699000000.'; continue 2; }
                }
                if (str_starts_with($k, 'lien_') && $v !== '' && !preg_match('#^https?://#', $v)) $v = 'https://' . $v;
                if ($k === 'email_contact' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { $errors[] = 'E-mail de contact invalide.'; continue 2; }
        }
        q('UPDATE parametres SET valeur = ? WHERE cle = ?', [$v, $k]);
    }
    settings(true);
    $diff = [];
    foreach (settings() as $k => $v) if (($avant[$k] ?? null) !== $v) $diff[$k] = $v;
    if ($diff) journal('modifier', 'parametres', null, $diff);
    if (!$errors) { flash('success', 'Paramètres « ' . $groupes[$onglet] . ' » enregistrés.'); redirect(admin_url('parametres.php?g=' . $onglet)); }
    $params = q("SELECT * FROM parametres WHERE groupe IN ('" . implode("','", array_keys($groupes)) . "') ORDER BY cle")->fetchAll();
}

$aide = [
    'whatsapp_numero' => 'Le numéro qui reçoit toutes les commandes. Avec l\'indicatif, sans + ni espace : 237699000000.',
    'maintenance' => 'Activé : les visiteurs voient « Nous revenons très vite ». Vous continuez à voir le site normalement.',
    'nouveaute_jours' => 'Pendant combien de jours un nouvel article garde le badge « Nouveau ». Modifiable article par article.',
    'corbeille_jours' => 'Après ce délai, les éléments de la corbeille sont supprimés définitivement.',
    'message_whatsapp_intro' => 'Première ligne du message envoyé par le client.',
    'pwa_actif' => 'Vos clientes peuvent ajouter le site sur l\'écran d\'accueil de leur téléphone, comme une application (Android et iPhone, sans Play Store ni App Store). Fonctionne une fois le site en https.',
    'pwa_nom_court' => 'Exemple : « Élégance ». L\'icône utilise votre logo badge (Paramètres › Général).',
    'stock_seuil_limite' => 'Pour les articles dont vous suivez les quantités. Exemple : 2 → « Plus que 2 pièces » s\'affiche quand il en reste 2 ou moins.',
    'flash_heures' => 'Exemple : 72 → un solde qui se termine dans moins de 3 jours affiche « ⚡ Vente flash » avec un compte à rebours. 0 = jamais.',
    'telephone_obligatoire' => 'Recommandé : chaque commande alimente votre fichier clients (Ventes › Fichier clients).',
    'couleur_principale' => 'Couleur des boutons et accents du site (doré par défaut).',
];
$pageTitle = 'Paramètres';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>
<ul class="nav nav-pills gap-2 mb-3 flex-wrap">
  <?php foreach ($groupes as $g => $l): if (!array_filter($params, fn($p) => $p['groupe'] === $g)) continue; ?>
    <li class="nav-item"><a class="nav-link<?= $onglet === $g ? ' active' : '' ?>" href="?g=<?= $g ?>"><?= h($l) ?></a></li>
  <?php endforeach; ?>
</ul>
<form method="post" enctype="multipart/form-data" class="panel" style="max-width:820px">
  <?= csrf_field() ?><input type="hidden" name="g" value="<?= h($onglet) ?>">
  <?php foreach ($params as $p): if ($p['groupe'] !== $onglet) continue; $k = $p['cle']; $v = $p['valeur']; ?>
    <div class="mb-4">
      <?php if ($p['type'] === 'booleen'): ?>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="<?= h($k) ?>" name="<?= h($k) ?>" value="1"<?= checked($v === '1') ?>><label class="form-check-label fw-semibold" for="<?= h($k) ?>"><?= h($p['libelle']) ?></label></div>
      <?php else: ?>
        <label class="form-label fw-semibold" for="<?= h($k) ?>"><?= h($p['libelle']) ?></label>
        <?php if ($p['type'] === 'texte_long'): ?>
          <textarea class="form-control" id="<?= h($k) ?>" name="<?= h($k) ?>" rows="3"><?= h($v) ?></textarea>
        <?php elseif ($p['type'] === 'nombre'): ?>
          <input class="form-control" style="max-width:160px" type="number" min="0" id="<?= h($k) ?>" name="<?= h($k) ?>" value="<?= h($v) ?>">
        <?php elseif ($p['type'] === 'couleur'): ?>
          <input class="form-control form-control-color" type="color" id="<?= h($k) ?>" name="<?= h($k) ?>" value="<?= h($v ?: '#000000') ?>">
        <?php elseif ($p['type'] === 'image'): ?>
          <div class="d-flex align-items-center gap-3 flex-wrap">
            <img src="<?= h(img_url($v)) ?>" alt="" id="pv-<?= h($k) ?>" style="width:96px;height:96px;object-fit:contain;border-radius:12px;background:<?= str_contains($k, 'sombre') ? '#111' : '#F1ECE4' ?>">
            <input class="form-control" style="max-width:360px" type="file" id="<?= h($k) ?>" name="<?= h($k) ?>" accept="image/png,image/jpeg,image/webp<?= $k === 'favicon' ? ',.ico' : '' ?>" data-preview="#pv-<?= h($k) ?>">
          </div>
        <?php else: ?>
          <input class="form-control" id="<?= h($k) ?>" name="<?= h($k) ?>" value="<?= h($v) ?>"<?= $k === 'whatsapp_numero' ? ' inputmode="tel" placeholder="237699000000"' : '' ?>>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (isset($aide[$k])): ?><div class="form-text"><?= h($aide[$k]) ?></div><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <button class="btn btn-dark px-4">Enregistrer</button>
</form>
<?php require __DIR__ . '/inc/layout-bottom.php';
