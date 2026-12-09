<?php
/** Carte article (liste, accueil, favoris, articles similaires). */
function product_card(array $p, array $favs = []): void
{
    $url = produit_url($p);
    $isFav = in_array((int)$p['id'], $favs, true);
    $couleurs = $p['couleurs'] ?? [];
    static $flashH = null; $flashH ??= setting_int('flash_heures', 72);
    $flash = !empty($p['en_promo']) && !empty($p['promo_fin']) && strtotime($p['promo_fin']) - time() <= $flashH * 3600 ? strtotime($p['promo_fin']) : null;
    ?>
    <article class="pcard">
      <div class="pcard-media">
        <a href="<?= h($url) ?>" tabindex="-1" aria-hidden="true">
          <img src="<?= h(img_url($p['image'])) ?>" alt="" loading="lazy" data-card-img data-default="<?= h(img_url($p['image'])) ?>">
        </a>
        <button type="button" class="fav-btn<?= $isFav ? ' active' : '' ?>" data-fav="<?= (int)$p['id'] ?>" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" aria-label="Ajouter « <?= h($p['nom']) ?> » aux favoris">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
        </button>
        <div class="pcard-badges">
          <?php if ($p['statut_stock'] === 'rupture'): ?><span class="badge-rupture">Rupture</span>
          <?php elseif (!empty($p['nouveau'])): ?><span class="badge-new">Nouveau</span><?php endif; ?>
          <?php if ($flash): ?><span class="badge-promo">⚡ Flash</span><?php elseif (!empty($p['en_promo'])): ?><span class="badge-promo">Solde</span><?php endif; ?>
        </div>
      </div>
      <div class="pcard-body">
        <h3 class="pcard-title"><a href="<?= h($url) ?>"><?= h($p['nom']) ?></a></h3>
        <div class="pcard-price">
          <?php if (!empty($p['en_promo'])): ?>
            <s><?= format_prix((int)$p['prix']) ?></s>
            <div><strong><?= format_prix((int)$p['prix_promo']) ?></strong> <span class="pct">-<?= (int)$p['remise'] ?> %</span></div>
          <?php else: ?>
            <div><strong><?= format_prix((int)$p['prix']) ?></strong></div>
          <?php endif; ?>
        </div>
        <?php if ($flash): ?><div class="pcard-flash" data-countdown="<?= max(0, $flash - time()) ?>" data-cd-short>⏱ <span data-cd-out>…</span></div><?php endif; ?>
        <?php if ($couleurs): ?>
          <div class="pcard-colors" aria-label="<?= count($couleurs) ?> couleur(s) disponible(s)">
            <?php foreach (array_slice($couleurs, 0, 4) as $i => $c): ?>
              <button type="button" class="dot<?= $i === 0 ? ' active' : '' ?>" style="background:<?= h($c['code_hex']) ?>" title="<?= h($c['nom']) ?>" aria-label="<?= h($c['nom']) ?>" <?= $c['img'] ? 'data-img="' . h(url($c['img'])) . '"' : '' ?>></button>
            <?php endforeach; ?>
            <?php if (count($couleurs) > 4): ?><a href="<?= h($url) ?>" class="more">+<?= count($couleurs) - 4 ?></a><?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </article>
    <?php
}

/** Grille d'articles. */
function product_grid(array $items, string $class = 'pgrid'): void
{
    $favs = favoris_ids();
    echo '<div class="' . h($class) . '">';
    foreach ($items as $p) product_card($p, $favs);
    echo '</div>';
}

/** Page 404 complète. */
function page_404(string $message = 'Cette page n\'existe pas ou n\'est plus disponible.'): never
{
    http_response_code(404);
    $pageTitle = 'Page introuvable';
    require ROOT_PATH . '/includes/front/header.php';
    echo '<div class="container-xl py-5 text-center"><h1 class="h3 mb-3">Oups…</h1><p class="text-secondary">' . h($message) . '</p>'
       . '<a class="btn btn-dark rounded-pill px-4" href="' . h(url()) . '">Retour à l\'accueil</a></div>';
    require ROOT_PATH . '/includes/front/footer.php';
    exit;
}
