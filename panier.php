<?php
require __DIR__ . '/includes/front/boot.php';

// ------------------------------------------------------------------ actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'ajouter') {
        $pid = (int)($_POST['produit_id'] ?? 0);
        $pcid = (int)($_POST['pcid'] ?? 0) ?: null;
        $tid = (int)($_POST['taille_id'] ?? 0) ?: null;
        $qte = max(1, min(20, (int)($_POST['qte'] ?? 1)));
        $err = panier_ajouter($pid, $pcid, $tid, $qte);
        $slug = q('SELECT slug FROM produits WHERE id = ?', [$pid])->fetchColumn();
        $retour = $slug ? produit_url(['slug' => $slug]) . ($pcid ? '&couleur=' . $pcid : '') : url();
        if ($err) { flash('danger', $err); redirect($retour); }
        if (($_POST['go'] ?? '') === 'panier') redirect(url('panier.php'));
        flash('success', 'Article ajouté au panier ✓');
        redirect($retour);
    }
    if ($action === 'maj') {
        foreach ((array)($_POST['qte'] ?? []) as $cle => $q) panier_modifier((string)$cle, (int)$q);
    }
    if ($action === 'supprimer') panier_modifier((string)($_POST['cle'] ?? ''), 0);
    if ($action === 'vider') panier_vider();
    redirect(url('panier.php'));
}

$lignes = panier_lignes();
$sousTotal = array_sum(array_column($lignes, 'total'));
$zones = zones_actives();
$modes = modes_paiement_actifs();
$form = $_SESSION['commande_form'] ?? [];
$erreurs = $_SESSION['commande_erreurs'] ?? [];
unset($_SESSION['commande_erreurs']);
$ptsRetrait = boutiques_actives(true);
$adrRetrait = count($ptsRetrait) === 1 ? boutique_adresse($ptsRetrait[0]) : (count($ptsRetrait) > 1 ? count($ptsRetrait) . ' boutiques au choix' : strtok((string)setting('adresse', ''), "\n"));
$modesReception = [
    'retrait'    => ['Je viens en boutique', 'Retrait gratuit' . ($adrRetrait ? ' · ' . $adrRetrait : '')],
    'livraison'  => ['Livraison à Douala', 'Payante, à domicile ou au bureau'],
    'expedition' => ['Expédition dans une autre ville', 'Payante, via agence de voyage'],
];
foreach (['livraison', 'expedition'] as $t) if (!array_filter($zones, fn($z) => $z['type'] === $t)) unset($modesReception[$t]);

$pageTitle = 'Mon panier';
$bodyClass = 'page-panier';
$robots = 'noindex';
$noFloatingWa = true;
require INC_PATH . '/front/header.php';
?>
<div class="container-xl py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-4">
  <h1 class="listing-title mb-0">Mon panier <?php if ($lignes): ?><span class="text-secondary fs-6 fw-normal">(<?= panier_nombre() ?> article<?= panier_nombre() > 1 ? 's' : '' ?>)</span><?php endif; ?></h1>
  <a class="link-under small" href="<?= h(url('page.php?p=comment-commander')) ?>">Comment ça marche ?</a>
  </div>

  <?php if (!$lignes): ?>
    <div class="empty-state">
      <p class="mb-3">Votre panier est vide.</p>
      <a class="btn btn-dark rounded-pill px-4" href="<?= h(url('catalogue.php?vue=nouveautes')) ?>">Découvrir nos articles</a>
    </div>
  <?php else: ?>
  <div class="row g-4">
    <div class="col-lg-7">
      <form method="post" class="cart-lines">
        <?= csrf_field() ?>
        <?php foreach ($lignes as $l): ?>
          <div class="cart-line">
            <a href="<?= h(produit_url($l)) ?>"><img src="<?= h(img_url($l['image'])) ?>" alt=""></a>
            <div class="flex-grow-1 min-w-0">
              <a href="<?= h(produit_url($l)) ?>" class="cart-name"><?= h($l['nom']) ?></a>
              <p class="small text-secondary mb-2"><?= h(implode(' · ', array_filter([$l['couleur'] ? 'Couleur : ' . $l['couleur'] : null, $l['taille'] ? 'Taille : ' . $l['taille'] : null]))) ?></p>
              <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="qty qty-sm" data-qty data-autosubmit>
                  <button type="button" data-step="-1" aria-label="Diminuer">−</button>
                  <input type="number" name="qte[<?= h($l['cle']) ?>]" value="<?= $l['qte'] ?>" min="0" max="<?= $l['dispo'] !== null ? min(20, (int)$l['dispo']) : 20 ?>" inputmode="numeric" aria-label="Quantité">
                  <button type="button" data-step="1" aria-label="Augmenter">+</button>
                </div>
                <button class="btn btn-link btn-sm text-secondary p-0" name="action" value="supprimer" onclick="this.form.cle.value='<?= h($l['cle']) ?>'">Retirer</button>
              </div>
            </div>
            <div class="text-end text-nowrap">
              <?php if ($l['prix_barre']): ?><s class="small text-secondary d-block"><?= format_prix($l['prix_barre'] * $l['qte']) ?></s><?php endif; ?>
              <strong class="<?= $l['prix_barre'] ? 'text-promo' : '' ?>"><?= format_prix($l['total']) ?></strong>
              <?php if ($l['qte'] > 1): ?><span class="small text-secondary d-block"><?= format_prix($l['prix']) ?> / pièce</span><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <input type="hidden" name="cle" value="">
        <div class="d-flex justify-content-between mt-3">
          <button class="btn btn-outline-dark btn-sm rounded-pill" name="action" value="maj">Mettre à jour</button>
          <button class="btn btn-link btn-sm text-secondary" name="action" value="vider" data-confirm="Vider le panier ?">Vider le panier</button>
        </div>
      </form>
    </div>

    <div class="col-lg-5">
      <form method="post" action="<?= h(url('commander.php')) ?>" class="checkout" id="checkout" novalidate
            data-soustotal="<?= $sousTotal ?>"
            data-zones='<?= h(json_encode(array_map(fn($z) => ['id' => (int)$z['id'], 'type' => $z['type'], 'nom' => $z['nom'], 'frais' => $z['frais'] === null ? null : (int)$z['frais'], 'delai' => $z['delai']], $zones), JSON_UNESCAPED_UNICODE)) ?>'>
        <?= csrf_field() ?>
        <?php foreach ($erreurs as $e): ?><div class="alert alert-danger py-2"><?= h($e) ?></div><?php endforeach; ?>

        <h2 class="checkout-title">1. Comment recevoir votre commande ?</h2>
        <div class="choice-list">
          <?php foreach ($modesReception as $k => [$l, $sub]): ?>
            <label class="choice"><input type="radio" name="mode_reception" value="<?= $k ?>" required<?= ($form['mode_reception'] ?? '') === $k ? ' checked' : '' ?>>
              <span><strong><?= h($l) ?></strong><small><?= h($sub) ?></small></span></label>
          <?php endforeach; ?>
        </div>

        <div class="cond" data-show-for="retrait">
          <?php if (count($ptsRetrait) > 1): ?>
            <label class="form-label mt-3" for="boutique_id">Dans quelle boutique ?</label>
            <select class="form-select" id="boutique_id" name="boutique_id">
              <?php foreach ($ptsRetrait as $bq): ?><option value="<?= $bq['id'] ?>"<?= (int)($form['boutique_id'] ?? 0) === (int)$bq['id'] ? ' selected' : '' ?>><?= h($bq['nom']) ?><?= $bq['adresse'] ? ' — ' . h($bq['adresse']) : '' ?></option><?php endforeach; ?>
            </select>
          <?php elseif ($ptsRetrait): ?><input type="hidden" name="boutique_id" value="<?= $ptsRetrait[0]['id'] ?>"><?php endif; ?>
          <?php if ($ptsRetrait): ?><p class="small text-secondary mt-2 mb-0"><a href="<?= h(url('boutique.php')) ?>" target="_blank" rel="noopener" class="link-under">Voir le plan et les horaires</a></p><?php endif; ?>
        </div>
        <div class="cond" data-show-for="livraison">
          <?php $zl = array_values(array_filter($zones, fn($z) => $z['type'] === 'livraison')); if (count($zl) > 1): ?>
            <label class="form-label mt-3" for="zone_l">Zone de livraison</label>
            <select class="form-select" id="zone_l" name="zone_livraison"><?php foreach ($zl as $z): ?><option value="<?= $z['id'] ?>"<?= (int)($form['zone_livraison'] ?? 0) === (int)$z['id'] ? ' selected' : '' ?>><?= h($z['nom']) ?> — <?= $z['frais'] === null ? 'frais à confirmer' : format_prix((int)$z['frais']) ?></option><?php endforeach; ?></select>
          <?php elseif ($zl): ?><input type="hidden" name="zone_livraison" value="<?= $zl[0]['id'] ?>"><?php endif; ?>
          <label class="form-label mt-3" for="quartier">Quartier / adresse de livraison <span class="text-danger">*</span></label>
          <input class="form-control" id="quartier" name="quartier" maxlength="255" value="<?= h($form['quartier'] ?? '') ?>" placeholder="ex. Bonapriso, rue des Écoles, près de…">
        </div>
        <div class="cond" data-show-for="expedition">
          <?php $ze = array_values(array_filter($zones, fn($z) => $z['type'] === 'expedition')); if (count($ze) > 1): ?>
            <label class="form-label mt-3" for="zone_e">Destination</label>
            <select class="form-select" id="zone_e" name="zone_expedition"><?php foreach ($ze as $z): ?><option value="<?= $z['id'] ?>"<?= (int)($form['zone_expedition'] ?? 0) === (int)$z['id'] ? ' selected' : '' ?>><?= h($z['nom']) ?> — <?= $z['frais'] === null ? 'frais à confirmer' : format_prix((int)$z['frais']) ?></option><?php endforeach; ?></select>
          <?php elseif ($ze): ?><input type="hidden" name="zone_expedition" value="<?= $ze[0]['id'] ?>"><?php endif; ?>
          <label class="form-label mt-3" for="ville">Ville de destination <span class="text-danger">*</span></label>
          <input class="form-control" id="ville" name="ville" maxlength="100" value="<?= h($form['ville'] ?? '') ?>" placeholder="ex. Yaoundé, Bafoussam…">
        </div>

        <h2 class="checkout-title">2. Paiement</h2>
        <p class="small text-secondary cond-hint" data-pay-hint>Choisissez d'abord comment recevoir votre commande.</p>
        <div class="choice-list" data-pay-list>
          <?php foreach ($modes as $m): ?>
            <label class="choice" data-retrait="<?= (int)$m['autorise_retrait'] ?>" data-livraison="<?= (int)$m['autorise_livraison'] ?>" data-expedition="<?= (int)$m['autorise_expedition'] ?>">
              <input type="radio" name="paiement" value="<?= $m['id'] ?>"<?= (int)($form['paiement'] ?? 0) === (int)$m['id'] ? ' checked' : '' ?>>
              <span><strong><?= h($m['libelle']) ?></strong></span></label>
          <?php endforeach; ?>
        </div>

        <h2 class="checkout-title">3. Vos coordonnées</h2>
        <div class="row g-2">
          <div class="col-sm-6"><label class="form-label" for="nom">Nom <span class="text-danger">*</span></label><input class="form-control" id="nom" name="nom" maxlength="100" autocomplete="name" required value="<?= h($form['nom'] ?? '') ?>"></div>
          <?php $telOblig = setting('telephone_obligatoire', '1') === '1'; ?>
          <div class="col-sm-6"><label class="form-label" for="tel">Votre numéro WhatsApp<?= $telOblig ? ' <span class="text-danger">*</span>' : '' ?></label><input class="form-control" id="tel" name="telephone" maxlength="30" inputmode="tel" autocomplete="tel" value="<?= h($form['telephone'] ?? '') ?>" placeholder="6XX XX XX XX"<?= $telOblig ? ' required' : '' ?>></div>
        </div>

        <div class="summary">
          <div class="d-flex justify-content-between"><span>Sous-total</span><span><?= format_prix($sousTotal) ?></span></div>
          <div class="d-flex justify-content-between" data-frais-row hidden><span data-frais-label>Livraison</span><span data-frais>—</span></div>
          <div class="d-flex justify-content-between total"><span>Total</span><span data-total><?= format_prix($sousTotal) ?></span></div>
          <p class="small text-secondary mb-0" data-frais-note hidden>Les frais seront confirmés par la boutique sur WhatsApp.</p>
        </div>
        <button class="btn btn-wa btn-lg w-100" <?= setting('whatsapp_numero') ? '' : 'disabled' ?>>
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/></svg>
          Envoyer ma commande sur WhatsApp</button>
        <?php if (!setting('whatsapp_numero')): ?><p class="small text-danger mt-2">La commande en ligne n'est pas encore disponible : le numéro WhatsApp de la boutique n'est pas configuré.</p><?php endif; ?>
        <p class="small text-secondary text-center mt-2 mb-0">WhatsApp s'ouvre avec votre commande déjà écrite : il ne vous reste qu'à appuyer sur « Envoyer ».</p>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php require INC_PATH . '/front/footer.php';
