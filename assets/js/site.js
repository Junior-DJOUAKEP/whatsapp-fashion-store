/* Site public — JavaScript natif, léger (compatible navigateurs Android récents, iOS Safari, Opera, Phoenix) */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' FCFA'; };

  // ---- hauteur de l'en-tête (pour les éléments collants)
  var header = $('.site-header');
  var setH = function () { if (header) document.documentElement.style.setProperty('--header-h', header.offsetHeight + 'px'); };
  setH(); window.addEventListener('resize', setH);


  // ---- en-tête compact + recherche qui se cache au défilement (téléphone)
  // (seuils avec marge et petit délai après chaque changement : pas de clignotement)
  var lastY = window.scrollY, ticking = false, lockUntil = 0;
  var onScroll = function () {
    var y = window.scrollY, now = Date.now(), b = document.body;
    if (now < lockUntil) { lastY = y; ticking = false; return; }
    var changed = false;
    if (!b.classList.contains('scrolled') && y > 90) { b.classList.add('scrolled'); changed = true; }
    else if (b.classList.contains('scrolled') && y < 10) { b.classList.remove('scrolled'); changed = true; }
    var nearBottom = y + window.innerHeight > document.documentElement.scrollHeight - 160;
    if (window.innerWidth < 992 && !nearBottom) {
      if (y > lastY + 12 && y > 160 && !b.classList.contains('search-hidden')) { b.classList.add('search-hidden'); changed = true; }
      else if ((y < lastY - 12 || y < 60) && b.classList.contains('search-hidden')) { b.classList.remove('search-hidden'); changed = true; }
    } else if (window.innerWidth >= 992) b.classList.remove('search-hidden');
    if (changed) { lockUntil = now + 350; setTimeout(setH, 260); }
    lastY = y; ticking = false;
  };
  window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
  onScroll();

  // ---- barre du bas : bouton Recherche
  $$('[data-open-search]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.body.classList.remove('search-hidden');
      var q = $('#q-mob') || $('#q-desk');
      window.scrollTo({ top: 0, behavior: 'smooth' });
      if (q) setTimeout(function () { q.focus(); }, 250);
    });
  });

  // ---- confirmations
  document.addEventListener('submit', function (e) {
    var b = e.submitter, msg = (b && b.getAttribute('data-confirm')) || e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  }, true);

  // ---- favoris (cookie, sans compte)
  var COOKIE = 'shop_favoris';
  var getFav = function () {
    var m = document.cookie.match(new RegExp('(?:^|; )' + COOKIE + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]).split('.').filter(Boolean) : [];
  };
  var setFav = function (ids) {
    document.cookie = COOKIE + '=' + ids.slice(-100).join('.') + '; path=/; max-age=31536000; SameSite=Lax';
    $$('[data-fav-count]').forEach(function (b) { b.textContent = ids.length; b.hidden = ids.length === 0; });
  };
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-fav]');
    if (!btn) return;
    e.preventDefault();
    var id = btn.getAttribute('data-fav'), ids = getFav(), i = ids.indexOf(id);
    if (i === -1) ids.push(id); else ids.splice(i, 1);
    setFav(ids);
    $$('[data-fav="' + id + '"]').forEach(function (b) { b.classList.toggle('active', i === -1); b.setAttribute('aria-pressed', i === -1 ? 'true' : 'false'); });
    if (i !== -1 && document.body.querySelector('.pgrid') && location.pathname.indexOf('favoris') !== -1) {
      var card = btn.closest('.pcard'); if (card) card.remove();
    }
  });

  // ---- cartes : pastilles de couleur → photo de la couleur
  document.addEventListener('mouseover', function (e) { var d = e.target.closest('.pcard-colors .dot'); if (d) showDot(d); });
  document.addEventListener('click', function (e) { var d = e.target.closest('.pcard-colors .dot'); if (d) { e.preventDefault(); showDot(d); } });
  function showDot(d) {
    var card = d.closest('.pcard'), img = $('[data-card-img]', card);
    $$('.dot', d.parentNode).forEach(function (x) { x.classList.toggle('active', x === d); });
    if (img && d.dataset.img) img.src = d.dataset.img;
  }

  // ---- texte d'intro : « Lire plus »
  $$('[data-clamp]').forEach(function (el) {
    el.classList.add('clamped');
    var btn = el.nextElementSibling;
    if (btn && el.scrollHeight > el.clientHeight + 4) {
      btn.hidden = false;
      btn.addEventListener('click', function () { var c = el.classList.toggle('clamped'); btn.textContent = c ? 'Lire plus' : 'Lire moins'; });
    }
  });

  // ---- quantités
  $$('[data-qty]').forEach(function (q) {
    var input = $('input', q);
    $$('[data-step]', q).forEach(function (b) {
      b.addEventListener('click', function () {
        var min = +input.min || 0, max = +input.max || 20;
        input.value = Math.max(min, Math.min(max, (+input.value || 0) + (+b.getAttribute('data-step'))));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
    if (q.hasAttribute('data-autosubmit')) {
      input.addEventListener('change', function () {
        var f = input.form, h = document.createElement('input');
        h.type = 'hidden'; h.name = 'action'; h.value = 'maj'; f.appendChild(h); f.submit();
      });
    }
  });

  // ---- fiche produit
  var buy = $('#buyForm');
  if (buy) {
    var name = $('[data-color-name]');
    $$('input[name="pcid"]', buy).forEach(function (r) {
      r.addEventListener('change', function () {
        $$('[data-gallery]').forEach(function (g) { g.classList.toggle('d-none', g.getAttribute('data-gallery') !== r.value); });
        if (name) name.textContent = r.dataset.name;
        var u = new URL(location.href); u.searchParams.set('couleur', r.value); history.replaceState(null, '', u);
        var g = $('[data-gallery="' + r.value + '"]'); if (g) g.scrollLeft = 0;
        var img = g && $('img', g), sticky = $('.sticky-buy img'); if (img && sticky) sticky.src = img.src;
        dots();
      });
    });
    buy.addEventListener('submit', function (e) {
      var sizes = $$('input[name="taille_id"]', buy);
      if (sizes.length && !sizes.some(function (s) { return s.checked; })) {
        e.preventDefault();
        var block = sizes[0].closest('.opt-block'), msg = $('[data-size-msg]', buy);
        block.classList.add('invalid'); if (msg) msg.hidden = false;
        block.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
    buy.addEventListener('change', function (e) {
      if (e.target.name === 'taille_id') { var b = e.target.closest('.opt-block'); b.classList.remove('invalid'); var m = $('[data-size-msg]', b); if (m) m.hidden = true; }
    });
    // points sous la galerie (téléphone)
    var dotsBox = $('.gallery-dots');
    var dots = function () {
      if (!dotsBox) return;
      var g = $('.gallery:not(.d-none)'); if (!g) return;
      var n = g.children.length; dotsBox.innerHTML = n > 1 ? new Array(n + 1).join('<span></span>') : '';
      var upd = function () { var i = Math.round(g.scrollLeft / (g.children[0].offsetWidth + 8)); $$('span', dotsBox).forEach(function (s, k) { s.classList.toggle('on', k === i); }); };
      g.onscroll = upd; upd();
    };
    dots();
    // barre d'achat fixe quand le bouton principal n'est plus visible
    var sticky = $('.sticky-buy'), mainBtn = $('.btn-buy', buy);
    if (sticky && mainBtn && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (en) { sticky.classList.toggle('show', !en[0].isIntersecting && en[0].boundingClientRect.top < 0); }).observe(mainBtn);
    }
  }

  // ---- panier : réception, paiement, total
  var co = $('#checkout');
  if (co) {
    var zones = JSON.parse(co.getAttribute('data-zones') || '[]');
    var sousTotal = +co.getAttribute('data-soustotal');
    var payList = $('[data-pay-list]', co), hint = $('[data-pay-hint]', co);
    var refresh = function () {
      var m = $('input[name="mode_reception"]:checked', co), mode = m ? m.value : '';
      $$('.cond', co).forEach(function (c) { c.classList.toggle('show', c.getAttribute('data-show-for') === mode); });
      $$('.choice', payList).forEach(function (c) {
        var ok = mode && c.getAttribute('data-' + mode) === '1';
        c.classList.toggle('d-none', !ok);
        if (!ok) $('input', c).checked = false;
      });
      hint.hidden = !!mode;
      var frais = null, zone = null;
      if (mode === 'livraison' || mode === 'expedition') {
        var sel = $('[name="zone_' + mode + '"]', co), id = sel ? +sel.value : 0;
        zone = zones.filter(function (z) { return z.id === id; })[0];
        frais = zone ? zone.frais : null;
      }
      var row = $('[data-frais-row]', co), note = $('[data-frais-note]', co);
      row.hidden = !(mode === 'livraison' || mode === 'expedition');
      $('[data-frais-label]', co).textContent = mode === 'expedition' ? 'Expédition' : 'Livraison';
      $('[data-frais]', co).textContent = frais === null ? 'à confirmer' : fmt(frais);
      note.hidden = !(zone && frais === null);
      $('[data-total]', co).textContent = fmt(sousTotal + (frais || 0)) + (zone && frais === null ? ' + frais' : '');
    };
    co.addEventListener('change', refresh);
    refresh();
    co.addEventListener('submit', function (e) {
      var errs = [];
      var m = $('input[name="mode_reception"]:checked', co);
      if (!m) errs.push('Choisissez comment recevoir votre commande.');
      else if (m.value === 'livraison' && !$('#quartier').value.trim()) errs.push('Indiquez votre quartier.');
      else if (m.value === 'expedition' && !$('#ville').value.trim()) errs.push('Indiquez la ville de destination.');
      if (!$('input[name="paiement"]:checked', co)) errs.push('Choisissez un mode de paiement.');
      if (!$('#nom').value.trim()) errs.push('Indiquez votre nom.');
      if (errs.length) { e.preventDefault(); alert(errs.join('\n')); }
    });
  }


  // ---- apparition des blocs au défilement + compteurs animés
  var reveal = $$('[data-reveal]');
  var count = function (el) {
    var end = +el.getAttribute('data-count'), t0 = null;
    if (!end) return;
    var step = function (t) { if (!t0) t0 = t; var p = Math.min(1, (t - t0) / 1400); el.textContent = Math.round(end * (1 - Math.pow(1 - p, 3))).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' '); if (p < 1) requestAnimationFrame(step); };
    requestAnimationFrame(step);
  };
  if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var io = new IntersectionObserver(function (en) {
      en.forEach(function (e) {
        if (!e.isIntersecting) return;
        e.target.classList.add('in'); io.unobserve(e.target);
        $$('[data-count]', e.target).forEach(count);
      });
    }, { threshold: .12, rootMargin: '0px 0px -40px 0px' });
    reveal.forEach(function (el) { io.observe(el); });
  } else reveal.forEach(function (el) { el.classList.add('in'); });

  // ---- visionneuse (galerie À propos)
  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-lightbox]');
    if (!a) return;
    e.preventDefault();
    var box = document.createElement('div');
    box.className = 'lightbox'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', 'Photo agrandie');
    box.innerHTML = '<button type="button" aria-label="Fermer">×</button><img alt=""><p></p>';
    $('img', box).src = a.getAttribute('href');
    $('p', box).textContent = a.getAttribute('data-caption') || '';
    var close = function () { box.remove(); document.removeEventListener('keydown', esc); };
    var esc = function (ev) { if (ev.key === 'Escape') close(); };
    box.addEventListener('click', function (ev) { if (ev.target === box || ev.target.tagName === 'BUTTON') close(); });
    document.addEventListener('keydown', esc);
    document.body.appendChild(box); $('button', box).focus();
  });

  // ---- notifications
  $$('.toast[data-autohide]').forEach(function (t) { setTimeout(function () { t.classList.remove('show'); }, 3500); });
})();

/* ---- v3.1 : bouton « Copier » */
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-copy]'); if (!b) return;
  var el = document.querySelector(b.getAttribute('data-copy')); if (!el) return;
  var done = function () { var t = b.textContent; b.textContent = 'Copié ✓'; setTimeout(function () { b.textContent = t; }, 2000); };
  var txt = el.value || el.textContent;
  if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(txt).then(done, function () { el.select(); document.execCommand('copy'); done(); });
  else { el.select(); document.execCommand('copy'); done(); }
});

/* ---- v3.1 : comptes à rebours (ventes flash) — data-countdown = secondes restantes */
(function () {
  var els = Array.prototype.slice.call(document.querySelectorAll('[data-countdown]'));
  if (!els.length) return;
  var t0 = Date.now();
  var p2 = function (n) { return (n < 10 ? '0' : '') + n; };
  var tick = function () {
    els.forEach(function (el) {
      var reste = Math.max(0, Math.floor(+el.getAttribute('data-countdown') - (Date.now() - t0) / 1000));
      var out = el.querySelector('[data-cd-out]') || el;
      var j = Math.floor(reste / 86400), h = Math.floor(reste % 86400 / 3600), m = Math.floor(reste % 3600 / 60), s = reste % 60;
      if (reste <= 0) { out.textContent = 'Terminée'; el.classList.add('cd-fini'); return; }
      if (el.hasAttribute('data-cd-short')) out.textContent = (j ? j + ' j ' : '') + p2(h) + ':' + p2(m) + ':' + p2(s);
      else out.innerHTML = (j ? '<b>' + j + '</b> j ' : '') + '<b>' + p2(h) + '</b> h <b>' + p2(m) + '</b> min <b>' + p2(s) + '</b> s';
    });
  };
  tick(); setInterval(tick, 1000);
})();

/* ---- v3.1 : stock réel par taille / couleur sur la fiche article */
(function () {
  var buy = document.getElementById('buyForm');
  if (!buy || !buy.hasAttribute('data-stocks')) return;
  var stocks = {}; try { stocks = JSON.parse(buy.getAttribute('data-stocks')) || {}; } catch (e) {}
  var seuil = +buy.getAttribute('data-seuil') || 2;
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var alerte = document.querySelector('[data-alerte]');
  var aPc = document.querySelector('[data-alerte-pcid]'), aT = document.querySelector('[data-alerte-taille]');
  var btns = $$('.btn-buy, button[name="go"]', buy).concat($$('.sticky-buy button'));
  btns.forEach(function (b) { b.dataset.txt = b.innerHTML; });
  var qte = buy.querySelector('input[name="qte"]');

  var maj = function () {
    var pcR = buy.querySelector('input[name="pcid"]:checked'), pc = pcR ? pcR.value : '0';
    var sizes = $$('input[name="taille_id"]', buy), sel = null;
    sizes.forEach(function (s) {
      var q = stocks[pc + '-' + s.value] || 0, lab = buy.querySelector('label[for="' + s.id + '"]');
      if (lab) { lab.classList.toggle('is-out', q <= 0); lab.title = q <= 0 ? 'Épuisé' : ''; }
      if (s.checked) sel = s;
    });
    var q = sizes.length ? (sel ? (stocks[pc + '-' + sel.value] || 0) : null) : (stocks[pc + '-0'] || 0);
    var tout = sizes.length ? sizes.every(function (s) { return !(stocks[pc + '-' + s.value] > 0); }) : q <= 0;
    var epuise = tout || q === 0;
    btns.forEach(function (b) {
      b.disabled = epuise;
      if (b.classList.contains('btn-buy')) b.innerHTML = epuise ? 'Épuisé' : b.dataset.txt;
    });
    $$('[data-stock-hint]', buy).forEach(function (h) {
      if (q !== null && q > 0 && q <= seuil) { h.hidden = false; h.textContent = 'Plus que ' + q + ' pièce' + (q > 1 ? 's' : '') + (sizes.length ? ' dans cette taille' : '') + ' !'; }
      else h.hidden = true;
    });
    if (qte) { qte.max = q ? Math.min(20, q) : 20; if (+qte.value > +qte.max) qte.value = qte.max; }
    if (alerte) {
      alerte.hidden = !epuise;
      var t = alerte.querySelector('[data-alerte-titre]');
      if (t) t.textContent = tout ? (sizes.length ? 'Toutes les tailles sont épuisées' : 'Épuisé dans cette couleur') : 'Épuisé dans cette taille';
      if (aPc) aPc.value = pc;
      if (aT) aT.value = sel && !tout ? sel.value : '0';
    }
  };
  buy.addEventListener('change', maj);
  maj();
})();

/* ---- v3.1 : application web (installation sur l'écran d'accueil) */
(function () {
  var bar = document.getElementById('pwaBanner');
  if (!bar) return;
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () { navigator.serviceWorker.register(bar.getAttribute('data-sw'), { scope: bar.getAttribute('data-scope') }).catch(function () {}); });
  }
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  if (standalone) return;
  var ls = function (k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } };
  var ferme = +ls('pwa_ferme') || 0;
  if (Date.now() - ferme < 30 * 864e5) return;                 // refusé il y a moins de 30 jours
  var vues = (+ls('pwa_vues') || 0) + 1; ls('pwa_vues', vues);
  var ua = navigator.userAgent;
  var ios = /iPhone|iPad|iPod/.test(ua) || (navigator.maxTouchPoints > 1 && /Macintosh/.test(ua));
  var montrer = function () {
    if (document.body.classList.contains('page-produit') || document.body.classList.contains('page-panier')) return;
    bar.hidden = false; requestAnimationFrame(function () { bar.classList.add('show'); });
  };
  bar.querySelector('[data-pwa-close]').addEventListener('click', function () { ls('pwa_ferme', Date.now()); bar.classList.remove('show'); setTimeout(function () { bar.hidden = true; }, 300); });
  var invite = null;
  window.addEventListener('beforeinstallprompt', function (e) {      // Android (Chrome, Samsung Internet, Edge…)
    e.preventDefault(); invite = e;
    if (vues >= 2) setTimeout(montrer, 2500);
  });
  bar.querySelector('[data-pwa-install]').addEventListener('click', function () {
    if (invite) { invite.prompt(); invite.userChoice.then(function () { bar.hidden = true; invite = null; }); }
  });
  window.addEventListener('appinstalled', function () { bar.hidden = true; ls('pwa_ferme', Date.now() + 3650 * 864e5); });
  if (ios && vues >= 2) {                                            // iPhone / iPad : pas de bouton automatique, on montre comment faire
    bar.querySelector('[data-pwa-android]').hidden = true;
    bar.querySelector('[data-pwa-ios]').hidden = false;
    bar.querySelector('[data-pwa-install]').hidden = true;
    setTimeout(montrer, 2500);
  }
})();
