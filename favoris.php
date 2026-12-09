<?php
require __DIR__ . '/includes/front/boot.php';

$ids = favoris_ids();
$items = $ids ? produits_liste(['ids' => $ids], 'ids', 1, 100)['items'] : [];
$pageTitle = 'Mes favoris';
$robots = 'noindex';
require INC_PATH . '/front/header.php';
?>
<div class="container-xl py-4">
  <h1 class="listing-title mb-1">Mes favoris</h1>
  <p class="text-secondary mb-4">Les articles que vous avez aimés (♡), gardés sur cet appareil.</p>
  <?php if (!$items): ?>
    <div class="empty-state">
      <p class="mb-3">Vous n'avez pas encore de favori. Touchez le cœur ♡ sur un article pour le retrouver ici.</p>
      <a class="btn btn-dark rounded-pill px-4" href="<?= h(url('catalogue.php?vue=nouveautes')) ?>">Découvrir les nouveautés</a>
    </div>
  <?php else: product_grid($items); endif; ?>
</div>
<?php require INC_PATH . '/front/footer.php';
