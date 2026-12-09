<?php
require __DIR__ . '/includes/front/boot.php';

$p = produit_detail((string)($_GET['a'] ?? ''));
if (!$p) page_404('Cet article n\'existe pas ou n\'est plus en vente.');

// une vue comptée par visiteur et par article
if (empty($_SESSION['vus'][$p['id']])) {
    q('UPDATE produits SET vues = vues + 1 WHERE id = ?', [$p['id']]);
    $_SESSION['vus'][$p['id']] = 1;
}

$couleurs = $p['couleurs'];
$communes = $p['images_communes'];
$pcidChoisi = (int)($_GET['couleur'] ?? 0);
if (!$pcidChoisi || !in_array($pcidChoisi, array_map('intval', array_column($couleurs, 'pcid')), true)) $pcidChoisi = (int)($couleurs[0]['pcid'] ?? 0);

// galeries : une par couleur (photos de la couleur + photos communes), ou une seule
$galeries = [];
if ($couleurs) foreach ($couleurs as $c) $galeries[$c['pcid']] = array_merge($c['images'], $communes);
else $galeries[0] = $communes;
foreach ($galeries as &$g) if (!$g) $g = [['fichier' => null, 'miniature' => null]];
unset($g);
$premiereImage = $galeries[$pcidChoisi ?: array_key_first($galeries)][0]['fichier'] ?? null;

$rupture = $p['statut_stock'] === 'rupture';
$stocks = $p['stocks'];                     // null = stock non suivi
$alerteActive = setting('alerte_stock_actif', '1') === '1';
// fin de solde proche → compte à rebours (vente flash)
$flashFin = ($p['en_promo'] && $p['promo_fin'] && strtotime($p['promo_fin']) - time() <= setting_int('flash_heures', 72) * 3600) ? strtotime($p['promo_fin']) : null;
$similaires = produits_liste(['categories' => [(int)$p['categorie_id']], 'exclure' => (int)$p['id']], 'nouveautes', 1, 8)['items'];
$favs = favoris_ids();
$isFav = in_array((int)$p['id'], $favs, true);
$details = lignes($p['details']);
$compo = lignes($p['composition']);
$wa = setting('whatsapp_numero');
$urlProduit = produit_url($p);

$pageTitle = $p['meta_titre'] ?: $p['nom'];
$metaDescription = $p['meta_description'] ?: ($p['description'] ? mb_substr($p['description'], 0, 155) : $p['nom'] . ' à ' . format_prix($p['prix_final']) . '. Commandez sur WhatsApp.');
$ogImage = $premiereImage ? url($premiereImage) : null;
$canonical = $urlProduit;
$noFloatingWa = true;
$noBottomNav = true;
$bodyClass = 'page-produit';
$jsonLd = [
    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['nom'], 'sku' => $p['reference'],
    'description' => $p['description'] ?: $p['nom'], 'image' => $ogImage ? [$ogImage] : [], 'category' => trim(($p['univ_nom'] ? $p['univ_nom'] . ' > ' : '') . $p['cat_nom']),
    'offers' => ['@type' => 'Offer', 'priceCurrency' => 'XAF', 'price' => $p['prix_final'], 'url' => $urlProduit,
                 'availability' => $rupture ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock'],
];
require INC_PATH . '/front/header.php';
?>
<div class="container-xl pt-3 pb-5">
  <nav aria-label="Fil d'Ariane"><ol class="crumbs">
    <li><a href="<?= h(url()) ?>">Accueil</a></li>
    <li><a href="<?= h(url('catalogue.php')) ?>">Catalogue</a></li>
    <?php if ($p['univ_nom']): ?><li><a href="<?= h(url('categorie.php?c=' . $p['univ_slug'])) ?>"><?= h(nom_affiche($p['univ_nom'])) ?></a></li><?php endif; ?>
    <li><a href="<?= h(url('categorie.php?c=' . $p['cat_slug'])) ?>"><?= h(nom_affiche($p['cat_nom'])) ?></a></li>
    <li><span aria-current="page"><?= h($p['nom']) ?></span></li>
  </ol></nav>

  <div class="row g-4 g-lg-5">
    <!-- Galerie -->
    <div class="col-lg-7">
      <?php foreach ($galeries as $pcid => $imgs): ?>
        <div class="gallery<?= (int)$pcid === $pcidChoisi || (!$pcidChoisi && $pcid === array_key_first($galeries)) ? '' : ' d-none' ?>" data-gallery="<?= (int)$pcid ?>">
          <?php foreach ($imgs as $i => $img): ?>
            <a class="gallery-item" href="<?= h(img_url($img['fichier'])) ?>" target="_blank" rel="noopener" aria-label="Agrandir la photo <?= $i + 1 ?>">
              <img src="<?= h(img_url($img['fichier'])) ?>" alt="<?= h($p['nom']) ?> — photo <?= $i + 1 ?>" <?= $i > 1 ? 'loading="lazy"' : '' ?>>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <div class="gallery-dots d-lg-none" aria-hidden="true"></div>
    </div>

    <!-- Infos et achat -->
    <div class="col-lg-5">
      <div class="buybox">
        <div class="d-flex align-items-start gap-3">
          <h1 class="product-title flex-grow-1"><?= h($p['nom']) ?></h1>
          <button type="button" class="fav-btn static<?= $isFav ? ' active' : '' ?>" data-fav="<?= (int)$p['id'] ?>" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" aria-label="Ajouter aux favoris">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
          </button>
        </div>
        <div class="d-flex flex-wrap gap-2 mb-2">
          <?php if ($p['nouveau']): ?><span class="badge-new">Nouveau</span><?php endif; ?>
          <?php if ($p['en_promo']): ?><span class="badge-promo">Solde -<?= $p['remise'] ?> %<?= $p['promo_fin'] ? ' jusqu\'au ' . h(date('d/m', strtotime($p['promo_fin']))) : '' ?></span><?php endif; ?>
          <?php if ($p['statut_stock'] === 'stock_limite'): ?><span class="badge-stock"><?= h(setting('stock_limite_texte', 'Plus que quelques pièces')) ?></span><?php endif; ?>
          <?php if ($rupture): ?><span class="badge-rupture">Rupture de stock</span><?php endif; ?>
        </div>
        <?php if ($p['description'] || $details || $compo): ?><a href="#description" class="link-under small">Voir la description</a><?php endif; ?>

        <div class="product-price my-3">
          <?php if ($p['en_promo']): ?><s><?= format_prix((int)$p['prix']) ?></s> <strong><?= format_prix($p['prix_final']) ?></strong> <span class="pct">-<?= $p['remise'] ?> %</span>
          <?php else: ?><strong><?= format_prix($p['prix_final']) ?></strong><?php endif; ?>
        </div>

        <?php if ($flashFin): ?>
          <div class="flash-box mb-3" data-countdown="<?= max(0, $flashFin - time()) ?>">
            <span class="flash-label">⚡ Vente flash — se termine dans</span>
            <span class="flash-time" data-cd-out>…</span>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= h(url('panier.php')) ?>" id="buyForm" novalidate<?php if ($stocks !== null): ?> data-stocks='<?= h(json_encode((object)$stocks)) ?>' data-seuil="<?= setting_int('stock_seuil_limite', 2) ?>"<?php endif; ?>>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="ajouter">
          <input type="hidden" name="produit_id" value="<?= (int)$p['id'] ?>">

          <?php if ($couleurs): ?>
          <fieldset class="opt-block">
            <legend>Couleur : <strong data-color-name><?= h(($couleurs[array_search($pcidChoisi, array_map('intval', array_column($couleurs, 'pcid')))] ?? $couleurs[0])['nom']) ?></strong>
              <span class="text-secondary small">· <?= count($couleurs) ?> couleur<?= count($couleurs) > 1 ? 's' : '' ?></span></legend>
            <div class="color-options">
              <?php foreach ($couleurs as $c): $thumb = $c['images'][0]['miniature'] ?? ($communes[0]['miniature'] ?? null); ?>
                <label class="color-opt" title="<?= h($c['nom']) ?>">
                  <input type="radio" name="pcid" value="<?= (int)$c['pcid'] ?>" data-name="<?= h($c['nom']) ?>"<?= (int)$c['pcid'] === $pcidChoisi ? ' checked' : '' ?>>
                  <?php if ($thumb): ?><img src="<?= h(url($thumb)) ?>" alt=""><?php endif; ?>
                  <span class="dot" style="background:<?= h($c['code_hex']) ?>"></span>
                  <span class="visually-hidden"><?= h($c['nom']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <?php endif; ?>

          <?php if ($p['tailles']): ?>
          <fieldset class="opt-block">
            <legend>Taille <span class="text-danger" aria-hidden="true">*</span></legend>
            <div class="d-flex flex-wrap gap-2">
              <?php foreach ($p['tailles'] as $t): ?>
                <input type="radio" class="btn-check" name="taille_id" id="tl<?= $t['id'] ?>" value="<?= $t['id'] ?>"<?= count($p['tailles']) === 1 ? ' checked' : '' ?> required>
                <label class="btn btn-outline-dark size-chip" for="tl<?= $t['id'] ?>" data-size-label><?= h($t['libelle']) ?></label>
              <?php endforeach; ?>
            </div>
            <p class="invalid-msg" data-size-msg hidden>Choisissez votre taille.</p>
            <p class="stock-hint" data-stock-hint hidden></p>
            <?php if ($p['info_taille']): ?><p class="small text-secondary mt-2 mb-0"><?= h($p['info_taille']) ?></p><?php endif; ?>
          </fieldset>
          <?php endif; ?>

          <div class="d-flex gap-2 align-items-stretch mt-3">
            <div class="qty" data-qty>
              <button type="button" data-step="-1" aria-label="Diminuer la quantité">−</button>
              <input type="number" name="qte" value="1" min="1" max="20" inputmode="numeric" aria-label="Quantité">
              <button type="button" data-step="1" aria-label="Augmenter la quantité">+</button>
            </div>
            <button class="btn btn-dark btn-buy flex-grow-1" <?= $rupture ? 'disabled' : '' ?>><?= $rupture ? 'Indisponible' : 'Ajouter au panier' ?></button>
          </div>
          <?php if ($stocks !== null && !$p['tailles']): ?><p class="stock-hint mt-2" data-stock-hint hidden></p><?php endif; ?>
          <?php if (!$rupture): ?>
            <button class="btn btn-wa w-100 mt-2" name="go" value="panier">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/></svg>
              Commander via WhatsApp</button>
          <?php elseif ($wa && !$alerteActive): ?>
            <a class="btn btn-wa w-100 mt-2" target="_blank" rel="noopener" href="<?= h(whatsapp_link('Bonjour, l\'article « ' . $p['nom'] . ' » (réf. ' . $p['reference'] . ') sera-t-il de nouveau disponible ? ' . $urlProduit)) ?>">Demander la disponibilité sur WhatsApp</a>
          <?php endif; ?>
        </form>

        <?php if ($alerteActive): ?>
        <div class="alerte-box mt-3" data-alerte<?= $rupture ? '' : ' hidden' ?>>
            <p class="fw-semibold mb-1"><span data-alerte-titre><?= $rupture ? 'Article épuisé' : 'Épuisé dans cette taille' ?></span> — prévenez-moi de son retour</p>
            <p class="small text-secondary mb-2">Laissez votre numéro WhatsApp : la boutique vous écrit dès qu'il revient. Rien d'autre.</p>
            <form method="post" action="<?= h(url('alerte-stock.php')) ?>" class="row g-2">
              <?= csrf_field() ?>
              <input type="hidden" name="produit_id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="pcid" value="<?= (int)$pcidChoisi ?>" data-alerte-pcid>
              <input type="hidden" name="taille_id" value="0" data-alerte-taille>
              <input type="text" name="site_web" value="" class="d-none" tabindex="-1" autocomplete="off" aria-hidden="true">
              <div class="col-sm-5"><input class="form-control" name="nom" maxlength="100" placeholder="Votre prénom" autocomplete="given-name" aria-label="Votre prénom"></div>
              <div class="col-sm-7"><input class="form-control" name="telephone" maxlength="30" inputmode="tel" placeholder="Numéro WhatsApp" required autocomplete="tel" aria-label="Numéro WhatsApp"></div>
              <div class="col-12"><button class="btn btn-dark w-100">Me prévenir sur WhatsApp</button></div>
            </form>
        </div>
        <?php endif; ?>

        <div class="delivery-box mt-4">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/></svg>
          <div><strong>Livraison à Douala · Expédition au Cameroun</strong>
            <p class="mb-0 small"><?= h(setting('texte_livraison', 'Livraison et expédition payantes.')) ?> Retrait gratuit en boutique. <a class="link-under" href="<?= h(url('page.php?p=livraison')) ?>">Tarifs et paiement</a></p></div>
        </div>
        <a class="small link-under d-inline-block mt-3" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($p['nom'] . ' — ' . format_prix($p['prix_final']) . ' ' . $urlProduit) ?>">Partager cet article sur WhatsApp</a>
      </div>
    </div>
  </div>

  <?php if ($p['description'] || $details || $compo || $p['reference']): ?>
  <section class="product-desc" id="description">
    <h2>Description détaillée</h2>
    <div class="row g-4">
      <div class="col-lg-7">
        <p class="fw-semibold mb-1"><?= h($p['nom']) ?></p>
        <p class="small mb-3">Référence <strong><?= h($p['reference']) ?></strong></p>
        <?php if ($p['description']): ?><p style="white-space:pre-line"><?= h($p['description']) ?></p><?php endif; ?>
        <?php if ($details): ?><h3>Détails produit</h3><ul><?php foreach ($details as $l): ?><li><?= h($l) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($compo): ?><h3>Composition et entretien</h3><ul><?php foreach ($compo as $l): ?><li><?= h($l) ?></li><?php endforeach; ?></ul><?php endif; ?>
      </div>
      <?php $img2 = $galeries[array_key_first($galeries)][1]['fichier'] ?? null; if ($img2): ?>
        <div class="col-lg-5"><img src="<?= h(url($img2)) ?>" alt="" class="w-100 rounded-4" loading="lazy"></div>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($similaires): ?>
  <section class="home-section px-0">
    <div class="section-head"><h2>Articles similaires</h2><a class="see-all" href="<?= h(url('categorie.php?c=' . $p['cat_slug'])) ?>">Voir tout</a></div>
    <?php product_grid($similaires, 'pgrid pgrid-scroll'); ?>
  </section>
  <?php endif; ?>
</div>

<!-- Barre fixe (téléphone) -->
<?php if (!$rupture): ?>
<div class="sticky-buy d-lg-none">
  <?php if ($premiereImage): ?><img src="<?= h(url($premiereImage)) ?>" alt=""><?php endif; ?>
  <div class="sticky-price"><?php if ($p['en_promo']): ?><s><?= format_prix((int)$p['prix']) ?></s><?php endif; ?><strong><?= format_prix($p['prix_final']) ?></strong></div>
  <button class="btn btn-dark rounded-pill px-4" type="submit" form="buyForm">Ajouter au panier</button>
</div>
<?php endif; ?>
<?php require INC_PATH . '/front/footer.php';
