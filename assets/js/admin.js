/* Espace pro — comportements communs (JavaScript natif, sans dépendance) */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // ---- Confirmation avant action sensible (formulaire ou bouton)
  document.addEventListener('submit', function (e) {
    var f = e.target, msg = f.getAttribute('data-confirm');
    var btn = e.submitter;
    if (btn && btn.hasAttribute('data-confirm')) msg = btn.getAttribute('data-confirm');
    if (btn && btn.hasAttribute('data-confirm-bulk')) {
      var sel = $('[data-bulk-action]', f);
      if (sel && sel.value === 'corbeille') msg = 'Mettre la sélection à la corbeille ?';
    }
    if (msg && !window.confirm(msg)) e.preventDefault();
  }, true);

  // ---- Sélection multiple + barre d'actions groupées
  $$('[data-check-all]').forEach(function (all) {
    var form = all.closest('form');
    var rows = function () { return $$('.row-check', form); };
    var bar = $('[data-bulk-bar]', form);
    var refresh = function () {
      var n = rows().filter(function (c) { return c.checked; }).length;
      if (bar) { bar.classList.toggle('d-none', n === 0); var c = $('[data-bulk-count]', bar); if (c) c.textContent = n; }
      all.checked = n > 0 && n === rows().length;
      all.indeterminate = n > 0 && n < rows().length;
    };
    all.addEventListener('change', function () { rows().forEach(function (c) { c.checked = all.checked; }); refresh(); });
    form.addEventListener('change', function (e) { if (e.target.classList.contains('row-check')) refresh(); });
    refresh();
  });
  $$('[data-bulk-action]').forEach(function (sel) {
    var form = sel.closest('form');
    var sync = function () { $$('[data-bulk-extra]', form).forEach(function (el) { el.classList.toggle('d-none', el.getAttribute('data-bulk-extra') !== sel.value); }); };
    sel.addEventListener('change', sync); sync();
  });

  // ---- Aperçu d'image avant envoi
  $$('input[type=file][data-preview]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var img = $(inp.getAttribute('data-preview'));
      if (img && inp.files && inp.files[0]) img.src = URL.createObjectURL(inp.files[0]);
    });
  });

  // ---- Photo marquée pour suppression
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-photo-del]')) e.target.closest('.photo-item').classList.toggle('to-delete', e.target.checked);
  });

  // ---- Tailles : tout cocher par groupe
  $$('[data-check-group]').forEach(function (b) {
    b.addEventListener('click', function () {
      var g = $$('[data-group="' + b.getAttribute('data-check-group') + '"]');
      var allOn = g.every(function (c) { return c.checked; });
      g.forEach(function (c) { c.checked = !allOn; });
      b.textContent = allOn ? 'tout cocher' : 'tout décocher';
    });
  });

  // ---- Formulaire article : couleurs + photos par couleur
  var lib = $('#colorLibrary');
  if (lib) {
    var search = $('#colorSearch'), chips = $('#selectedColors'), ordre = $('#couleursOrdre'),
        zones = $('#photoZones'), tpl = $('#photoZoneTpl');
    var order = ordre.value ? ordre.value.split(',') : [];
    var norm = function (s) { return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };

    search.addEventListener('input', function () {
      var q = norm(search.value.trim());
      $$('.color-option', lib).forEach(function (o) { o.classList.toggle('d-none', q !== '' && norm(o.getAttribute('data-name')).indexOf(q) === -1); });
    });
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    var render = function () {
      var boxes = $$('input[name="couleurs[]"]', lib);
      var checked = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
      order = order.filter(function (v) { return checked.indexOf(v) !== -1; });
      checked.forEach(function (v) { if (order.indexOf(v) === -1) order.push(v); });
      ordre.value = order.join(',');
      chips.innerHTML = '';
      order.forEach(function (v) {
        var b = $('input[name="couleurs[]"][value="' + v + '"]', lib);
        var chip = document.createElement('button');
        chip.type = 'button'; chip.className = 'color-chip';
        chip.setAttribute('aria-label', 'Retirer ' + b.dataset.label);
        chip.innerHTML = '<span class="swatch" style="background:' + b.dataset.hex + '"></span>' + b.dataset.label + ' <span aria-hidden="true">×</span>';
        chip.addEventListener('click', function () {
          var z = zones.querySelector('[data-zone="c' + v + '"]');
          if (z && z.querySelector('.photo-item') && !confirm('Retirer cette couleur supprimera aussi ses photos à l\'enregistrement. Continuer ?')) return;
          b.checked = false; render();
        });
        chips.appendChild(chip);
        if (!zones.querySelector('[data-zone="c' + v + '"]')) {
          var html = tpl.innerHTML.replace(/__KEY__/g, 'c' + v).replace(/__HEX__/g, b.dataset.hex).replace(/__LABEL__/g, b.dataset.label);
          zones.insertAdjacentHTML('beforeend', html);
        }
      });
      $$('.photo-zone', zones).forEach(function (z) {
        var k = z.getAttribute('data-zone');
        if (k !== 'commun') z.classList.toggle('d-none', order.indexOf(k.slice(1)) === -1);
      });
      // ordre des zones = ordre des pastilles
      order.forEach(function (v) { var z = zones.querySelector('[data-zone="c' + v + '"]'); if (z) zones.appendChild(z); });
    };
    lib.addEventListener('change', render);
    render();
  }

  // ---- Prix soldé ↔ pourcentage
  var prix = $('#prix'), promo = $('#prix_promo'), pct = $('#promo_pct'), sw = $('#en_solde'), preview = $('#promoPreview');
  if (prix && promo && pct && sw) {
    var fmt = function (n) { return Math.round(n).toLocaleString('fr-FR').replace(/ | /g, ' ') + ' FCFA'; };
    var upd = function () {
      var p = +prix.value, pp = +promo.value;
      if (p > 0 && pp > 0 && pp < p) {
        pct.value = Math.round((p - pp) / p * 100);
        preview.innerHTML = 'Affiché : <s>' + fmt(p) + '</s> <strong class="text-danger">' + fmt(pp) + ' -' + pct.value + ' %</strong>';
      } else preview.textContent = pp >= p && pp > 0 ? 'Le prix soldé doit être inférieur au prix normal.' : '';
    };
    pct.addEventListener('input', function () {
      var p = +prix.value, r = +pct.value;
      if (p > 0 && r > 0 && r < 100) promo.value = Math.max(1, Math.round(p * (100 - r) / 100 / 50) * 50);
      upd();
    });
    promo.addEventListener('input', upd); prix.addEventListener('input', upd);
    sw.addEventListener('change', function () { $('#soldeFields').classList.toggle('d-none', !sw.checked); if (sw.checked) promo.focus(); });
    upd();
  }
})();
