<?php
/** Étapes illustrées de « Comment commander » (générées à partir des réglages réels du site). */
$modes = array_column(modes_paiement_actifs(), 'libelle');
$aLivraison = (bool)array_filter(zones_actives(), fn($z) => $z['type'] === 'livraison');
$aExpedition = (bool)array_filter(zones_actives(), fn($z) => $z['type'] === 'expedition');
$recep = array_filter(['venir en boutique', $aLivraison ? 'être livré(e) à Douala' : null, $aExpedition ? 'être expédié(e) dans une autre ville' : null]);
$etapes = [
    ['cintre',   'Choisissez vos articles', 'Parcourez le catalogue, choisissez la couleur et la taille, puis touchez « Ajouter au panier ». Ajoutez autant d\'articles que vous voulez.'],
    ['boutique', 'Indiquez comment les recevoir', 'Dans le panier, choisissez : ' . implode(', ', $recep) . '.'],
    ['carte',    'Choisissez le paiement', $modes ? 'Selon votre choix : ' . implode(', ', $modes) . '.' : 'Choisissez le moyen de paiement qui vous convient.'],
    ['whatsapp', 'Envoyez sur WhatsApp', 'WhatsApp s\'ouvre avec votre commande déjà écrite. Appuyez sur « Envoyer » : nous vous répondons pour confirmer.'],
];
?>
<section class="container-xl ap-section pt-4">
  <ol class="steps-grid">
    <?php foreach ($etapes as $i => [$ico, $t, $txt]): ?>
      <li class="step-card" data-reveal data-reveal-delay="<?= $i ?>">
        <span class="step-num"><?= $i + 1 ?></span>
        <span class="step-ico"><?= picto($ico, 30) ?></span>
        <h2><?= h($t) ?></h2>
        <p><?= h($txt) ?></p>
      </li>
    <?php endforeach; ?>
  </ol>
  <div class="d-flex flex-wrap gap-2 justify-content-center mt-4" data-reveal>
    <a class="btn btn-dark rounded-pill px-4" href="<?= h(url('catalogue.php')) ?>">Voir le catalogue</a>
    <?php if (setting('whatsapp_numero')): ?><a class="btn btn-wa px-4" href="<?= h(whatsapp_link('Bonjour, j\'ai une question sur une commande.')) ?>" target="_blank" rel="noopener">Une question ? WhatsApp</a><?php endif; ?>
  </div>
</section>
