<?php
/** « Prévenez-moi du retour en stock » : enregistre le numéro WhatsApp du client. */
require __DIR__ . '/includes/front/boot.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url());
csrf_check();

$pid  = (int)($_POST['produit_id'] ?? 0);
$pcid = (int)($_POST['pcid'] ?? 0) ?: null;
$tid  = (int)($_POST['taille_id'] ?? 0) ?: null;
$slug = q('SELECT slug FROM produits WHERE id = ? AND supprime_le IS NULL', [$pid])->fetchColumn();
if (!$slug || setting('alerte_stock_actif', '1') !== '1') redirect(url());
$retour = produit_url(['slug' => $slug]) . ($pcid ? '&couleur=' . $pcid : '');

// piège à robots + limite : 5 demandes par visiteur et par heure
if (trim((string)($_POST['site_web'] ?? '')) !== '') redirect($retour);
$_SESSION['alertes_t'] = array_values(array_filter($_SESSION['alertes_t'] ?? [], fn($t) => $t > time() - 3600));
if (count($_SESSION['alertes_t']) >= 5) { flash('warning', 'Trop de demandes. Réessayez dans un moment.'); redirect($retour); }

$tel = tel_normaliser((string)($_POST['telephone'] ?? ''));
if ($tel === '') { flash('danger', 'Numéro WhatsApp invalide (ex. 6XX XX XX XX).'); redirect($retour); }
$nom = mb_substr(trim((string)($_POST['nom'] ?? '')), 0, 100);

$couleur = $pcid ? q('SELECT co.nom FROM produit_couleurs pc JOIN couleurs co ON co.id = pc.couleur_id WHERE pc.id = ? AND pc.produit_id = ?', [$pcid, $pid])->fetchColumn() : false;
$taille  = $tid ? q('SELECT t.libelle FROM produit_tailles pt JOIN tailles t ON t.id = pt.taille_id WHERE pt.taille_id = ? AND pt.produit_id = ?', [$tid, $pid])->fetchColumn() : false;
if (!$couleur) $pcid = null;
if (!$taille) $tid = null;

// pas de doublon tant que le client n'a pas été prévenu
$deja = q('SELECT id FROM alertes_stock WHERE produit_id = ? AND telephone = ? AND prevenu_le IS NULL AND COALESCE(produit_couleur_id,0) = ? AND COALESCE(taille_id,0) = ?',
          [$pid, $tel, (int)$pcid, (int)$tid])->fetchColumn();
if (!$deja) {
    q('INSERT INTO alertes_stock (produit_id, produit_couleur_id, taille_id, couleur, taille, nom, telephone) VALUES (?,?,?,?,?,?,?)',
      [$pid, $pcid, $tid, $couleur ?: null, $taille ?: null, $nom ?: null, $tel]);
}
$_SESSION['alertes_t'][] = time();
flash('success', 'C\'est noté ! Nous vous écrirons sur WhatsApp dès son retour.');
redirect($retour);
