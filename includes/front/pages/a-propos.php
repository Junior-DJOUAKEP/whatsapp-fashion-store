<?php
/** Page « À propos » en sections (contenu géré dans Espace pro › Pages › À propos). */
$s  = fn(string $k, string $d = '') => setting("apropos_$k", $d) ?? $d;
$on = fn(string $sec) => setting("apropos_{$sec}_actif", '1') === '1';
$paras = fn(string $t) => implode('', array_map(fn($p) => '<p>' . nl2br(h(trim($p))) . '</p>', array_filter(preg_split('/\n\s*\n/', trim($t)))));
$valeurs = array_values(array_filter(setting_json('apropos_valeurs'), fn($v) => trim($v['titre'] ?? '') !== ''));
$chiffres = array_values(array_filter(setting_json('apropos_chiffres'), fn($c) => ($c['valeur'] ?? '') !== '' && ($c['libelle'] ?? '') !== ''));
$galerie = q('SELECT * FROM galerie_photos ORDER BY ordre, id')->fetchAll();
$reseaux = array_filter(['lien_instagram' => 'Instagram', 'lien_tiktok' => 'TikTok', 'lien_facebook' => 'Facebook', 'lien_chaine_whatsapp' => 'Chaîne WhatsApp'], fn($k) => (bool)setting($k), ARRAY_FILTER_USE_KEY);
$wa = setting('whatsapp_numero');
?>
<?php if ($on('hero') && $s('hero_image')): ?>
<section class="ap-hero container-xl" data-reveal>
  <div class="ap-hero-media">
    <img src="<?= h(url($s('hero_image'))) ?>" alt="" fetchpriority="high">
    <?php if ($s('hero_titre')): ?><div class="ap-hero-caption"><p><?= h($s('hero_titre')) ?></p></div><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($on('histoire') && trim($s('histoire_texte')) !== ''): ?>
<section class="ap-section container-xl">
  <div class="row g-4 g-lg-5 align-items-center">
    <div class="<?= $s('histoire_image') ? 'col-lg-6' : 'col-lg-9' ?>" data-reveal>
      <h2 class="ap-title"><?= h($s('histoire_titre', 'Notre histoire')) ?></h2>
      <div class="ap-text"><?= $paras($s('histoire_texte')) ?></div>
    </div>
    <?php if ($s('histoire_image')): ?>
      <div class="col-lg-6" data-reveal data-reveal-delay="1"><img src="<?= h(url($s('histoire_image'))) ?>" alt="" class="ap-photo" loading="lazy"></div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($on('citation') && trim($s('citation_texte')) !== ''): ?>
<section class="ap-quote" data-reveal>
  <div class="container-xl">
    <svg width="48" height="48" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="ap-quote-mark"><path d="M7.2 17.5C5 17.5 3.5 15.8 3.5 13.4 3.5 9.6 6.3 6.6 9.8 5.8l.6 1.3C8.4 7.9 7.1 9.5 6.9 11.2c.3-.1.7-.2 1.1-.2 1.8 0 3.1 1.3 3.1 3.1 0 2-1.6 3.4-3.9 3.4zm9.4 0c-2.2 0-3.7-1.7-3.7-4.1 0-3.8 2.8-6.8 6.3-7.6l.6 1.3c-2 .8-3.3 2.4-3.5 4.1.3-.1.7-.2 1.1-.2 1.8 0 3.1 1.3 3.1 3.1 0 2-1.6 3.4-3.9 3.4z"/></svg>
    <blockquote><?= h($s('citation_texte')) ?></blockquote>
    <?php if ($s('citation_auteur')): ?><p class="ap-quote-author">— <?= h($s('citation_auteur')) ?></p><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($on('valeurs') && $valeurs): ?>
<section class="ap-section container-xl">
  <h2 class="ap-title text-center" data-reveal><?= h($s('valeurs_titre', 'Nos valeurs')) ?></h2>
  <div class="ap-values">
    <?php foreach ($valeurs as $i => $v): ?>
      <article class="ap-value" data-reveal data-reveal-delay="<?= $i ?>">
        <span class="ap-value-ico"><?= picto($v['icone'] ?? 'etoile', 28) ?></span>
        <h3><?= h($v['titre']) ?></h3>
        <?php if (!empty($v['texte'])): ?><p><?= h($v['texte']) ?></p><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($on('chiffres') && $chiffres): ?>
<section class="ap-stats" data-reveal>
  <div class="container-xl">
    <div class="ap-stats-grid">
      <?php foreach ($chiffres as $c): ?>
        <div class="ap-stat">
          <p class="ap-stat-num"><span data-count="<?= (int)$c['valeur'] ?>"><?= number_format((int)$c['valeur'], 0, ',', ' ') ?></span><?= h($c['suffixe']) ?></p>
          <p class="ap-stat-label"><?= h($c['libelle']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($on('galerie') && $galerie): ?>
<section class="ap-section container-xl">
  <h2 class="ap-title" data-reveal><?= h($s('galerie_titre', 'En images')) ?></h2>
  <div class="ap-gallery">
    <?php foreach ($galerie as $i => $g): ?>
      <a href="<?= h(url($g['fichier'])) ?>" class="ap-gallery-item<?= $i === 0 && count($galerie) >= 3 ? ' wide' : '' ?>" data-lightbox data-caption="<?= h($g['legende']) ?>" data-reveal data-reveal-delay="<?= $i % 4 ?>">
        <img src="<?= h(url($i === 0 ? $g['fichier'] : $g['miniature'])) ?>" alt="<?= h($g['legende'] ?: 'Photo ' . ($i + 1)) ?>" loading="lazy">
        <?php if ($g['legende']): ?><span><?= h($g['legende']) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($on('reseaux') && $reseaux): ?>
<section class="ap-section container-xl">
  <div class="ap-social" data-reveal>
    <div>
      <h2 class="ap-title mb-2"><?= h($s('reseaux_titre', 'Suivez-nous')) ?></h2>
      <?php if ($s('reseaux_texte')): ?><p class="mb-0"><?= h($s('reseaux_texte')) ?></p><?php endif; ?>
    </div>
    <div class="ap-social-links">
      <?php foreach ($reseaux as $k => $l): ?><a href="<?= h(setting($k)) ?>" target="_blank" rel="noopener" class="ap-social-btn"><?= h($l) ?> →</a><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($on('cta')): ?>
<section class="ap-cta" data-reveal>
  <div class="container-xl text-center">
    <h2><?= h($s('cta_titre', 'Venez nous rendre visite')) ?></h2>
    <?php if ($s('cta_texte')): ?><p><?= h($s('cta_texte')) ?></p><?php endif; ?>
    <div class="d-flex flex-wrap gap-2 justify-content-center">
      <a class="btn btn-or rounded-pill px-4" href="<?= h(url('boutique.php')) ?>"><?= picto('boutique', 18) ?> Notre boutique</a>
      <a class="btn btn-outline-light rounded-pill px-4" href="<?= h(url('catalogue.php')) ?>">Voir le catalogue</a>
      <?php if ($wa): ?><a class="btn btn-wa px-4" href="<?= h(whatsapp_link()) ?>" target="_blank" rel="noopener"><?= picto('whatsapp', 18) ?> WhatsApp</a><?php endif; ?>
    </div>
  </div>
</section>
<?php endif; ?>
