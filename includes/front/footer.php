<?php
$shop = setting('nom_boutique', 'Boutique');
$wa = setting('whatsapp_numero');
$pagesFooter = q('SELECT slug, titre FROM pages WHERE actif = 1 ORDER BY id')->fetchAll();
?>
</main>

<section class="reassurance" aria-label="Nos engagements">
  <div class="container-xl">
    <div class="row g-4 text-center text-md-start">
      <?php
      $icos = [
        '<path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/>',
        '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18"/>',
        '<path d="M4 21V9l8-6 8 6v12h-5v-6H9v6z"/>',
      ];
      foreach ($icos as $i => $ico): $t = setting('reassurance_' . ($i + 1) . '_titre'); if (!$t) continue; ?>
      <div class="col-6 col-md-3 d-flex flex-column flex-md-row align-items-center gap-2 gap-md-3">
        <span class="reassure-ico"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $ico ?></svg></span>
        <div><strong><?= h($t) ?></strong><span><?= h(setting('reassurance_' . ($i + 1) . '_texte', '')) ?></span></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<footer class="site-footer">
  <div class="container-xl">
    <div class="row g-4">
      <div class="col-12 col-lg-3">
        <img src="<?= h(url(setting('logo_sombre', ''))) ?>" alt="<?= h($shop) ?>" width="96" height="96" class="mb-3" loading="lazy">
        <?php if ($t = setting('footer_texte', setting('texte_livraison'))): ?><p class="small footer-muted"><?= h($t) ?></p><?php endif; ?>
      </div>
      <div class="col-6 col-lg-3">
        <p class="footer-title">La boutique</p>
        <ul class="footer-links">
          <?php foreach (nav_tree() as $u): ?><li><a href="<?= h(categorie_url($u)) ?>"><?= h(nom_affiche($u['nom'])) ?></a></li><?php endforeach; ?>
          <li><a href="<?= h(url('catalogue.php?vue=nouveautes')) ?>">Nouveautés</a></li>
          <li><a href="<?= h(url('catalogue.php?vue=promos')) ?>">Promos</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-3">
        <p class="footer-title">Aide</p>
        <ul class="footer-links">
          <?php foreach ($pagesFooter as $pg): ?><li><a href="<?= h(url('page.php?p=' . $pg['slug'])) ?>"><?= h($pg['titre']) ?></a></li><?php endforeach; ?>
          <li><a href="<?= h(url('panier.php')) ?>">Mon panier</a></li>
          <li><a href="<?= h(url('favoris.php')) ?>">Mes favoris</a></li>
        </ul>
      </div>
      <div class="col-12 col-lg-3">
        <p class="footer-title">Nous trouver</p>
        <?php $bq = boutiques_actives()[0] ?? null; ?>
        <ul class="footer-links">
          <?php if ($bq): $stq = boutique_statut($bq); ?>
            <li class="footer-muted"><?= h(boutique_adresse($bq)) ?><?= $bq['repere'] ? '<br>' . h($bq['repere']) : '' ?></li>
            <?php if ($stq): ?><li><span class="open-dot<?= $stq['ouvert'] ? ' on' : '' ?>"></span><?= h($stq['texte']) ?></li><?php endif; ?>
            <li><a href="<?= h(url('boutique.php')) ?>"><?= count(boutiques_actives()) > 1 ? 'Nos boutiques' : 'Plan et horaires' ?> →</a></li>
            <?php if ($bq['telephone']): ?><li><a href="tel:<?= h(preg_replace('/[^\d+]/', '', $bq['telephone'])) ?>"><?= h($bq['telephone']) ?></a></li><?php endif; ?>
          <?php else: ?>
            <?php if ($a = setting('adresse')): ?><li class="footer-muted" style="white-space:pre-line"><?= h($a) ?></li><?php endif; ?>
            <?php if ($hr = setting('horaires')): ?><li class="footer-muted" style="white-space:pre-line"><?= h($hr) ?></li><?php endif; ?>
          <?php endif; ?>
          <?php if ((!$bq || !$bq['telephone']) && ($t = setting('telephone'))): ?><li><a href="tel:<?= h(preg_replace('/[^\d+]/', '', $t)) ?>"><?= h($t) ?></a></li><?php endif; ?>
          <?php if ($e = setting('email_contact')): ?><li><a href="mailto:<?= h($e) ?>"><?= h($e) ?></a></li><?php endif; ?>
          <?php if ($wa): ?><li><a href="<?= h(whatsapp_link()) ?>" target="_blank" rel="noopener">WhatsApp</a></li><?php endif; ?>
        </ul>
        <div class="d-flex gap-2 mt-2">
          <?php foreach (['lien_facebook' => 'Facebook', 'lien_instagram' => 'Instagram', 'lien_tiktok' => 'TikTok', 'lien_chaine_whatsapp' => 'Chaîne WhatsApp'] as $k => $l):
              if ($u = setting($k)): ?><a class="social-pill" href="<?= h($u) ?>" target="_blank" rel="noopener"><?= $l ?></a><?php endif; endforeach; ?>
        </div>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© <?= date('Y') ?> <?= h($shop) ?> · <a href="<?= h(admin_url()) ?>">Espace pro</a></span>
      <span class="dev-credit">Site développé par <strong><?= h(DEV_NOM) ?></strong>
        <a href="https://wa.me/<?= DEV_WHATSAPP ?>?text=<?= rawurlencode('Bonjour, je vous contacte depuis le site ' . $shop . '.') ?>" target="_blank" rel="noopener" aria-label="Contacter le développeur sur WhatsApp">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/></svg> <?= DEV_WHATSAPP_AFFICHE ?></a>
      </span>
    </div>
  </div>
</footer>

<?php if ($wa && empty($noFloatingWa)): ?>
  <a href="<?= h(whatsapp_link('Bonjour, j\'ai une question.')) ?>" class="wa-float d-none d-lg-flex" target="_blank" rel="noopener" aria-label="Nous écrire sur WhatsApp">
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/><path d="M9 10c0 3 2 5 5 5l1-1.3-2-1-.8.8c-.9-.4-1.7-1.2-2.1-2.1l.8-.8-1-2L9 10z"/></svg>
  </a>
<?php endif; ?>


<?php if (empty($noBottomNav)): $sc = basename($_SERVER['SCRIPT_NAME']); $nbP = panier_nombre(); $nbF = count(favoris_ids()); ?>
<nav class="bottom-nav d-lg-none" aria-label="Navigation rapide">
  <a href="<?= h(url()) ?>" class="<?= $sc === 'index.php' ? 'on' : '' ?>"<?= $sc === 'index.php' ? ' aria-current="page"' : '' ?>>
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 11 12 4l8 7v9h-5v-6H9v6H4z"/></svg><span>Accueil</span></a>
  <a href="<?= h(url('catalogue.php')) ?>" class="<?= in_array($sc, ['catalogue.php', 'categorie.php'], true) ? 'on' : '' ?>">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg><span>Catalogue</span></a>
  <button type="button" data-open-search class="<?= $sc === 'recherche.php' ? 'on' : '' ?>">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><span>Recherche</span></button>
  <a href="<?= h(url('favoris.php')) ?>" class="<?= $sc === 'favoris.php' ? 'on' : '' ?>">
    <span class="bn-ico"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg><span class="count-badge" data-fav-count<?= $nbF ? '' : ' hidden' ?>><?= $nbF ?></span></span><span>Favoris</span></a>
  <a href="<?= h(url('panier.php')) ?>" class="<?= $sc === 'panier.php' ? 'on' : '' ?>">
    <span class="bn-ico"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8a3 3 0 0 1 6 0"/></svg><?php if ($nbP): ?><span class="count-badge"><?= $nbP ?></span><?php endif; ?></span><span>Panier</span></a>
</nav>
<?php endif; ?>

<div class="toast-container position-fixed bottom-0 start-50 translate-middle-x p-3" style="z-index:1090">
  <?php foreach (flashes() as $f): ?>
    <div class="toast align-items-center text-bg-dark border-0 show" role="status" aria-live="polite" data-autohide>
      <div class="d-flex"><div class="toast-body"><?= h($f['message']) ?></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fermer"></button></div>
    </div>
  <?php endforeach; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (setting('pwa_actif', '1') === '1'): $pwaNom = (string)(setting('pwa_nom_court') ?: setting('nom_boutique', '')); ?>
<div class="pwa-banner" id="pwaBanner" hidden data-sw="<?= h(url('sw.js')) ?>" data-scope="<?= h(rtrim(parse_url(url(), PHP_URL_PATH) ?: '/', '/') . '/') ?>">
  <img src="<?= h(url('pwa-icon.php?s=192')) ?>" alt="" width="44" height="44">
  <div class="pwa-txt">
    <strong>Installer l'application <?= h($pwaNom) ?></strong>
    <span data-pwa-android>Accès direct depuis votre écran d'accueil, plus rapide.</span>
    <span data-pwa-ios hidden>Appuyez sur <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-label="Partager"><path d="M12 3v12M8 7l4-4 4 4"/><path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg> puis « <strong>Sur l'écran d'accueil</strong> ».</span>
  </div>
  <button type="button" class="btn btn-dark btn-sm rounded-pill" data-pwa-install>Installer</button>
  <button type="button" class="pwa-close" data-pwa-close aria-label="Fermer">×</button>
</div>
<?php endif; ?>
<script src="<?= h(asset('assets/js/site.js')) ?>"></script>
</body>
</html>
