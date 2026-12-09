<?php
require __DIR__ . '/includes/front/boot.php';

$boutiques = boutiques_actives();
$jour = (int)date('N');
$pageTitle = count($boutiques) > 1 ? 'Nos boutiques' : 'Notre boutique';
$metaDescription = setting('boutique_intro', '') ?: 'Adresse, plan, itinéraire et horaires de la boutique.';
$canonical = url('boutique.php');
$jsonLd = [];
foreach ($boutiques as $b) {
    $jsonLd[] = array_filter(['@context' => 'https://schema.org', '@type' => 'ClothingStore', 'name' => setting('nom_boutique') . ' — ' . $b['nom'],
        'address' => trim(($b['adresse'] ?? '') . ', ' . ($b['ville'] ?? ''), ', ') ?: null, 'telephone' => $b['telephone'] ?: null,
        'geo' => boutique_a_gps($b) ? ['@type' => 'GeoCoordinates', 'latitude' => (float)$b['latitude'], 'longitude' => (float)$b['longitude']] : null]);
}
if (count($jsonLd) === 1) $jsonLd = $jsonLd[0];
require INC_PATH . '/front/header.php';
?>
<div class="listing-head">
  <div class="container-xl">
    <nav aria-label="Fil d'Ariane"><ol class="crumbs"><li><a href="<?= h(url()) ?>">Accueil</a></li><li><span aria-current="page"><?= h($pageTitle) ?></span></li></ol></nav>
    <h1 class="listing-title"><?= h($pageTitle) ?></h1>
    <?php if ($t = setting('boutique_intro')): ?><p class="listing-intro mb-0"><?= h($t) ?></p><?php endif; ?>
    <?php if (count($boutiques) > 1): ?>
      <div class="chips mt-3"><?php foreach ($boutiques as $b): ?><a class="chip" href="#b<?= $b['id'] ?>"><?= h($b['nom']) ?></a><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
</div>

<div class="container-xl py-4">
<?php if (!$boutiques): ?>
  <div class="empty-state"><p class="mb-0">Les informations de la boutique seront bientôt disponibles.<?= setting('adresse') ? '<br>' . nl2br(h(setting('adresse'))) : '' ?></p></div>
<?php endif; ?>

<?php foreach ($boutiques as $b):
    $st = boutique_statut($b);
    $hor = boutique_horaires($b);
    $photos = boutique_photos((int)$b['id']);
    $wa = $b['whatsapp'] ?: setting('whatsapp_numero');
    $tel = $b['telephone'] ?: setting('telephone');
    $gps = boutique_a_gps($b); ?>
  <section class="store" id="b<?= $b['id'] ?>">
    <div class="row g-4">
      <div class="col-lg-7">
        <?php if ($photos): ?>
          <div class="store-photos<?= count($photos) === 1 ? ' single' : '' ?>">
            <?php foreach ($photos as $i => $ph): ?>
              <a href="<?= h(url($ph['fichier'])) ?>" target="_blank" rel="noopener" class="<?= $i === 0 ? 'big' : '' ?>"><img src="<?= h(url($i === 0 ? $ph['fichier'] : $ph['miniature'])) ?>" alt="<?= h($b['nom']) ?> — photo <?= $i + 1 ?>" loading="lazy"></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($gps): ?>
          <div class="store-map">
            <iframe src="<?= h(carte_url($b)) ?>" title="Plan d'accès — <?= h($b['nom']) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
          </div>
        <?php endif; ?>
      </div>
      <div class="col-lg-5">
        <div class="store-card">
          <h2><?= h($b['nom']) ?></h2>
          <?php if ($st): ?><p class="store-status<?= $st['ouvert'] ? ' on' : '' ?>"><span class="open-dot<?= $st['ouvert'] ? ' on' : '' ?>"></span><?= h($st['texte']) ?></p><?php endif; ?>
          <?php if ($b['adresse'] || $b['ville']): ?><p class="mb-1 fw-medium"><?= h(boutique_adresse($b)) ?></p><?php endif; ?>
          <?php if ($b['repere']): ?><p class="store-repere"><?= h($b['repere']) ?></p><?php endif; ?>
          <?php if ($b['description']): ?><p class="small" style="white-space:pre-line"><?= h($b['description']) ?></p><?php endif; ?>

          <div class="d-grid gap-2 my-3">
            <?php if ($gps): ?>
              <a class="btn btn-dark rounded-pill" href="<?= h(itineraire_url($b)) ?>" target="_blank" rel="noopener">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg> Itinéraire</a>
            <?php endif; ?>
            <div class="d-flex gap-2">
              <?php if ($tel): ?><a class="btn btn-outline-dark rounded-pill flex-fill" href="tel:<?= h(preg_replace('/[^\d+]/', '', $tel)) ?>">Appeler</a><?php endif; ?>
              <?php if ($wa): ?><a class="btn btn-wa flex-fill" href="https://wa.me/<?= h(preg_replace('/\D/', '', $wa)) ?>?text=<?= rawurlencode('Bonjour, je souhaite passer à la boutique ' . $b['nom'] . '.') ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
            </div>
          </div>

          <?php if (array_filter($hor)): ?>
            <h3 class="h6 fw-semibold mt-4 mb-2">Horaires</h3>
            <table class="hours">
              <?php foreach (JOURS as $n => $j): ?>
                <tr class="<?= $n === $jour ? 'today' : '' ?>"><th scope="row"><?= $j ?></th><td><?= h(horaire_texte($hor[$n])) ?></td></tr>
              <?php endforeach; ?>
            </table>
            <?php if ($b['horaires_note']): ?><p class="small text-secondary mt-2 mb-0"><?= h($b['horaires_note']) ?></p><?php endif; ?>
          <?php endif; ?>

          <?php if ($b['retrait']): ?>
            <div class="delivery-box mt-4">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 21V9l8-6 8 6v12h-5v-6H9v6z"/></svg>
              <div><strong>Retrait gratuit des commandes</strong><p class="mb-0 small">Choisissez « Je viens en boutique » dans votre panier, puis passez récupérer et payer vos articles ici.</p></div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>
<?php endforeach; ?>
</div>
<?php require INC_PATH . '/front/footer.php';
