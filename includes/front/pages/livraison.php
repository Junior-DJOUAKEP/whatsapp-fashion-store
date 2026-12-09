<?php
/** Blocs automatiques de « Livraison et paiement » : zones, tarifs, paiements, retrait. */
$zones = zones_actives();
$zl = array_values(array_filter($zones, fn($z) => $z['type'] === 'livraison'));
$ze = array_values(array_filter($zones, fn($z) => $z['type'] === 'expedition'));
$modes = modes_paiement_actifs();
$pts = boutiques_actives(true);
$pay = fn(string $m) => array_values(array_filter($modes, fn($x) => (int)$x['autorise_' . $m] === 1));
$prix = fn(array $z) => $z['frais'] === null ? 'à confirmer' : format_prix((int)$z['frais']);
$cartes = [];
if ($zl) $cartes[] = ['camion', 'Livraison à Douala', 'À domicile ou au bureau.', $zl, $pay('livraison')];
if ($ze) $cartes[] = ['cadeau', 'Expédition au Cameroun', 'Via agence de voyage, vers toutes les villes.', $ze, $pay('expedition')];
$cartes[] = ['boutique', 'Retrait en boutique', 'Gratuit : venez essayer et payer sur place.', null, $pay('retrait')];
?>
<section class="container-xl ap-section pt-4">
  <div class="ship-grid">
    <?php foreach ($cartes as $i => [$ico, $t, $sub, $zs, $ps]): ?>
      <article class="ship-card" data-reveal data-reveal-delay="<?= $i ?>">
        <span class="step-ico"><?= picto($ico, 30) ?></span>
        <h2><?= h($t) ?></h2>
        <p class="text-secondary small"><?= h($sub) ?></p>
        <ul class="ship-list">
          <?php if ($zs): foreach ($zs as $z): ?>
            <li><span><?= h($z['nom']) ?><?= $z['delai'] ? '<small>' . h($z['delai']) . '</small>' : '' ?></span><strong><?= h($prix($z)) ?></strong></li>
          <?php endforeach; else: ?>
            <?php foreach ($pts ?: [null] as $b): ?>
              <li><span><?= $b ? h($b['nom']) . '<small>' . h(boutique_adresse($b)) . '</small>' : 'En boutique' ?></span><strong>Gratuit</strong></li>
            <?php endforeach; ?>
          <?php endif; ?>
        </ul>
        <?php if ($ps): ?>
          <p class="ship-pay-title">Paiement</p>
          <div class="ship-pay"><?php foreach ($ps as $m): ?><span><?= h($m['libelle']) ?></span><?php endforeach; ?></div>
        <?php endif; ?>
        <?php if (!$zs && $pts): ?><a class="link-under small d-inline-block mt-3" href="<?= h(url('boutique.php')) ?>">Plan, itinéraire et horaires →</a><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <p class="small text-secondary text-center mt-3" data-reveal>Les frais indiqués « à confirmer » vous sont précisés sur WhatsApp avant l'envoi.</p>
</section>
