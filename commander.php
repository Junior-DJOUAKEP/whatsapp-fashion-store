<?php
require __DIR__ . '/includes/front/boot.php';

// ------------------------------------------------------------------ confirmation (après redirection)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $c = $_SESSION['derniere_commande'] ?? null;
    if (!$c || empty($c['msg'])) redirect(url('panier.php'));
    $pageTitle = 'Commande prête';
    $noFloatingWa = true;
    $robots = 'noindex';
    $waMobile = whatsapp_link($c['msg']);
    $waWeb    = whatsapp_link($c['msg'], null, 'web');
    $waApp    = whatsapp_link($c['msg'], null, 'app');
    require INC_PATH . '/front/header.php'; ?>
    <div class="container-xl py-4 py-lg-5">
      <div class="confirm-box text-center">
        <div class="confirm-ico" aria-hidden="true">✓</div>
        <h1 class="h3">Votre commande <?= h($c['ref']) ?> est prête</h1>
        <p class="text-secondary mb-4">Dernière étape : envoyez-la-nous sur WhatsApp. Le message est déjà écrit, <strong>appuyez simplement sur « Envoyer »</strong> dans WhatsApp.</p>

        <!-- Téléphone : WhatsApp s'ouvre tout seul -->
        <div class="wa-mobile">
          <a class="btn btn-wa btn-lg w-100" href="<?= h($waMobile) ?>" id="openWa">Ouvrir WhatsApp et envoyer</a>
        </div>
        <!-- Ordinateur : le choix (l'application Windows ne reprend pas toujours le message) -->
        <div class="wa-desktop">
          <a class="btn btn-wa btn-lg w-100" href="<?= h($waWeb) ?>" target="_blank" rel="noopener">Envoyer avec WhatsApp Web</a>
          <a class="btn btn-outline-dark w-100 mt-2" href="<?= h($waApp) ?>">J'ai l'application WhatsApp sur cet ordinateur</a>
        </div>

        <details class="wa-fallback mt-4 text-start">
          <summary>WhatsApp s'ouvre sans le message ?</summary>
          <p class="small text-secondary mt-2 mb-2">Copiez votre commande, puis collez-la dans la discussion avec <strong><?= h(tel_affiche(whatsapp_numero())) ?></strong>.</p>
          <textarea class="form-control small" rows="8" readonly id="waMsg"><?= h($c['msg']) ?></textarea>
          <div class="d-flex flex-wrap gap-2 mt-2">
            <button type="button" class="btn btn-dark btn-sm" data-copy="#waMsg">Copier ma commande</button>
            <a class="btn btn-outline-dark btn-sm" href="<?= h(whatsapp_link('')) ?>" target="_blank" rel="noopener">Ouvrir la discussion</a>
          </div>
        </details>

        <p class="small text-secondary mt-4 mb-0"><?= setting('telephone') ? 'Un souci ? Appelez-nous au ' . h(setting('telephone')) . '.' : '' ?></p>
        <a class="d-inline-block mt-3" href="<?= h(url()) ?>">Continuer mes achats</a>
      </div>
    </div>
    <script>
    (function () {
      var mobile = /Android|iPhone|iPad|iPod|Mobile|Opera Mini|IEMobile/i.test(navigator.userAgent) || (navigator.maxTouchPoints > 1 && /Macintosh/.test(navigator.userAgent));
      document.documentElement.classList.add(mobile ? 'is-mobile' : 'is-desktop');
      var k = 'wa_ouvert_<?= h($c['ref']) ?>';
      var deja = false; try { deja = !!sessionStorage.getItem(k); sessionStorage.setItem(k, '1'); } catch (e) {}
      if (mobile && !deja) {
        setTimeout(function () { window.location.href = document.getElementById('openWa').href; }, 900);
      }
    })();
    </script>
    <?php require INC_PATH . '/front/footer.php';
    exit;
}

// ------------------------------------------------------------------ validation
csrf_check();
$lignes = panier_lignes();
if (!$lignes) { flash('warning', 'Votre panier est vide.'); redirect(url('panier.php')); }

$f = [
    'mode_reception'  => (string)($_POST['mode_reception'] ?? ''),
    'boutique_id'     => (int)($_POST['boutique_id'] ?? 0),
    'zone_livraison'  => (int)($_POST['zone_livraison'] ?? 0),
    'zone_expedition' => (int)($_POST['zone_expedition'] ?? 0),
    'quartier'        => mb_substr(trim((string)($_POST['quartier'] ?? '')), 0, 255),
    'ville'           => mb_substr(trim((string)($_POST['ville'] ?? '')), 0, 100),
    'paiement'        => (int)($_POST['paiement'] ?? 0),
    'nom'             => mb_substr(trim((string)($_POST['nom'] ?? '')), 0, 100),
    'telephone'       => mb_substr(trim((string)($_POST['telephone'] ?? '')), 0, 30),
];
$_SESSION['commande_form'] = $f;
$err = [];

if (!in_array($f['mode_reception'], ['retrait', 'livraison', 'expedition'], true)) $err[] = 'Choisissez comment recevoir votre commande.';
$zone = null;
if ($f['mode_reception'] === 'livraison' || $f['mode_reception'] === 'expedition') {
    $zid = $f['mode_reception'] === 'livraison' ? $f['zone_livraison'] : $f['zone_expedition'];
    $zone = q('SELECT * FROM zones_livraison WHERE id = ? AND type = ? AND actif = 1', [$zid, $f['mode_reception']])->fetch();
    if (!$zone) $err[] = 'Zone de livraison invalide.';
    if ($f['mode_reception'] === 'livraison' && $f['quartier'] === '') $err[] = 'Indiquez votre quartier ou adresse de livraison.';
    if ($f['mode_reception'] === 'expedition' && $f['ville'] === '') $err[] = 'Indiquez la ville de destination.';
}
$boutique = null;
if ($f['mode_reception'] === 'retrait') {
    $pts = boutiques_actives(true);
    if ($pts) {
        foreach ($pts as $bq) if ((int)$bq['id'] === $f['boutique_id']) $boutique = $bq;
        if (!$boutique && count($pts) === 1) $boutique = $pts[0];
        if (!$boutique) $err[] = 'Choisissez la boutique où retirer votre commande.';
    }
}
$mode = q('SELECT * FROM modes_paiement WHERE id = ? AND actif = 1', [$f['paiement']])->fetch();
if (!$mode) $err[] = 'Choisissez un mode de paiement.';
elseif ($f['mode_reception'] && empty($mode['autorise_' . $f['mode_reception']])) $err[] = 'Ce mode de paiement n\'est pas possible avec ce mode de réception.';
if ($f['nom'] === '') $err[] = 'Indiquez votre nom.';
$telNorm = tel_normaliser($f['telephone']);
if ($f['telephone'] !== '' && $telNorm === '') $err[] = 'Numéro WhatsApp invalide (ex. 6XX XX XX XX).';
elseif ($f['telephone'] === '' && setting('telephone_obligatoire', '1') === '1') $err[] = 'Indiquez votre numéro WhatsApp : la boutique vous recontacte dessus.';
if (!setting('whatsapp_numero')) $err[] = 'La commande WhatsApp n\'est pas encore configurée par la boutique.';

if ($err) { $_SESSION['commande_erreurs'] = $err; redirect(url('panier.php') . '#checkout'); }

// ------------------------------------------------------------------ enregistrement
$sousTotal = array_sum(array_column($lignes, 'total'));
$frais = $zone && $zone['frais'] !== null ? (int)$zone['frais'] : null;
$total = $sousTotal + (int)$frais;

db()->beginTransaction();
q('INSERT INTO commandes (reference, client_nom, client_telephone, client_tel_norm, mode_reception, zone_id, boutique_id, ville, quartier_adresse, mode_paiement_id, sous_total, frais_livraison, total)
   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
  ['TMP-' . bin2hex(random_bytes(6)), $f['nom'], $f['telephone'] ?: null, $telNorm ?: null, $f['mode_reception'], $zone['id'] ?? null, $boutique['id'] ?? null,
   $f['mode_reception'] === 'expedition' ? $f['ville'] : null, $f['mode_reception'] === 'livraison' ? $f['quartier'] : null,
   $mode['id'], $sousTotal, $f['mode_reception'] === 'retrait' ? null : $frais, $total]);
$cid = (int)db()->lastInsertId();
$ref = 'CBK-' . date('dm') . '-' . str_pad((string)$cid, 4, '0', STR_PAD_LEFT);
q('UPDATE commandes SET reference = ? WHERE id = ?', [$ref, $cid]);
foreach ($lignes as $l) {
    q('INSERT INTO commande_lignes (commande_id, produit_id, produit_couleur_id, taille_id, nom_produit, couleur, taille, quantite, prix_unitaire) VALUES (?,?,?,?,?,?,?,?,?)',
      [$cid, $l['produit_id'], $l['pcid'], $l['tid'], $l['nom'], $l['couleur'], $l['taille'], $l['qte'], $l['prix']]);
    q('UPDATE produits SET clics_whatsapp = clics_whatsapp + 1 WHERE id = ?', [$l['produit_id']]);
}
db()->commit();

// ------------------------------------------------------------------ message WhatsApp
$msg = [setting('message_whatsapp_intro', 'Bonjour, je souhaite commander :'), '', '*Commande ' . $ref . '*', ''];
foreach ($lignes as $i => $l) {
    $opts = array_filter([$l['couleur'] ? 'Couleur : ' . $l['couleur'] : null, $l['taille'] ? 'Taille : ' . $l['taille'] : null]);
    $msg[] = ($i + 1) . '. ' . $l['nom'] . ($opts ? ' (' . implode(', ', $opts) . ')' : '');
    $msg[] = '   ' . $l['qte'] . ' × ' . format_prix($l['prix']) . ' = ' . format_prix($l['total']);
    $msg[] = '   ' . produit_url($l);
}
$msg[] = '';
$msg[] = 'Sous-total : ' . format_prix($sousTotal);
if ($f['mode_reception'] === 'retrait') {
    $msg[] = 'Réception : je viens en boutique' . ($boutique ? ' (' . $boutique['nom'] . ')' : '');
} elseif ($f['mode_reception'] === 'livraison') {
    $msg[] = 'Réception : livraison à Douala — ' . $f['quartier'] . ($zone['nom'] !== 'Douala' ? ' (' . $zone['nom'] . ')' : '');
    $msg[] = 'Frais de livraison : ' . ($frais === null ? 'à confirmer' : format_prix($frais));
} else {
    $msg[] = 'Réception : expédition vers ' . $f['ville'];
    $msg[] = 'Frais d\'expédition : ' . ($frais === null ? 'à confirmer' : format_prix($frais));
}
$msg[] = 'Paiement : ' . $mode['libelle'];
$msg[] = '*Total : ' . format_prix($total) . ($frais === null && $f['mode_reception'] !== 'retrait' ? ' + frais' : '') . '*';
$msg[] = '';
$msg[] = 'Nom : ' . $f['nom'];
if ($f['telephone']) $msg[] = 'WhatsApp : ' . ($telNorm ? tel_affiche($telNorm) : $f['telephone']);

panier_vider();
unset($_SESSION['commande_form']);
$_SESSION['derniere_commande'] = ['ref' => $ref, 'msg' => implode("\n", $msg)];
redirect(url('commander.php'));
