/* Skaldwerk – Vergleichskomponente (Editor-Modernisierung Phase 4, 20.12.2026, §28).
   Zeigt zwei Textfassungen nebeneinander (breit) oder als gemeinsame Zeilenansicht (schmal) mit Zeilennummern,
   Hervorhebung innerhalb geänderter Zeilen, einklappbaren unveränderten Bereichen und Sprung zur nächsten/vorherigen
   Änderung. Grundlage: jsdiff 9 (window.Diff, BSD-3), Block-Zuordnung über Diff.diffLines. Wiederverwendbar im
   Editor-Tab, Versionsverlauf und KI-Assistenten: window.swVergleich(container, {links, rechts, modus, dunkel}). */
(function () {
  'use strict';
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  var KONTEXT = 3, MAX_ZEILEN_INTRA = 400;

  // Zeilen-Diff → Liste von Blöcken {art: gleich|plus|minus|aend, a: [...], b: [...]}; „minus“ gefolgt von „plus“ wird zu „aend“ gepaart
  function bloecke(a, b) {
    var teile = window.Diff.diffLines(a, b), erg = [], i, zeilen = function (t) { var z = t.value.split('\n'); if (z.length && z[z.length - 1] === '') z.pop(); return z; };
    for (i = 0; i < teile.length; i++) {
      var t = teile[i];
      if (t.added) { erg.push({art: 'plus', a: [], b: zeilen(t)}); }
      else if (t.removed) {
        if (teile[i + 1] && teile[i + 1].added) { erg.push({art: 'aend', a: zeilen(t), b: zeilen(teile[i + 1])}); i++; }
        else erg.push({art: 'minus', a: zeilen(t), b: []});
      } else erg.push({art: 'gleich', a: zeilen(t), b: zeilen(t)});
    }
    return erg;
  }
  // Hervorhebung innerhalb einer Zeile: Wortdiff zwischen alter und neuer Zeile
  function intra(alt, neu) {
    var d = window.Diff.diffWordsWithSpace(alt, neu), la = '', lb = '';
    d.forEach(function (t) {
      if (t.added) lb += '<ins>' + esc(t.value) + '</ins>';
      else if (t.removed) la += '<del>' + esc(t.value) + '</del>';
      else { la += esc(t.value); lb += esc(t.value); }
    });
    return [la, lb];
  }

  window.swVergleich = function (container, opt) {
    opt = opt || {};
    var links = opt.links || {}, rechts = opt.rechts || {}, modus = opt.modus || (container.clientWidth < 900 ? 'zeilen' : 'neben');
    var a = String(links.text == null ? '' : links.text).replace(/\r\n/g, '\n'), b = String(rechts.text == null ? '' : rechts.text).replace(/\r\n/g, '\n');
    var bl = bloecke(a, b), stat = {plus: 0, minus: 0, aend: 0}, offen = {}, aktuelleAenderung = -1, anzahlAenderungen = 0;
    bl.forEach(function (x) { if (x.art === 'plus') stat.plus += x.b.length; else if (x.art === 'minus') stat.minus += x.a.length; else if (x.art === 'aend') { stat.aend++; stat.plus += x.b.length; stat.minus += x.a.length; } });
    anzahlAenderungen = bl.filter(function (x) { return x.art !== 'gleich'; }).length;
    container.classList.add('vg'); container.classList.toggle('vg-zeilen', modus === 'zeilen'); container.classList.toggle('vg-neben', modus !== 'zeilen');
    if (opt.dunkel) container.classList.add('dunkel');

    function kopf() {
      var n = anzahlAenderungen;
      return '<div class="vg-kopf">' +
        '<div class="vg-seiten"><div class="vg-seite links" title="' + esc(links.titel || '') + '"><span class="vg-bez">' + esc(links.bezeichnung || 'Vorherige Version') + '</span>' + (links.zeit ? '<span class="vg-zeit">' + esc(links.zeit) + '</span>' : '') + '</div>' +
        '<div class="vg-seite rechts" title="' + esc(rechts.titel || '') + '"><span class="vg-bez">' + esc(rechts.bezeichnung || 'Neue Version') + '</span>' + (rechts.zeit ? '<span class="vg-zeit">' + esc(rechts.zeit) + '</span>' : '') + '</div></div>' +
        '<div class="vg-werkzeuge">' +
        '<span class="vg-stat"><b class="plus">+' + stat.plus + '</b> <b class="minus">−' + stat.minus + '</b> <span class="vg-mut">' + (n === 0 ? 'keine Änderung' : n === 1 ? '1 Änderung' : n + ' Änderungen') + '</span></span>' +
        '<button type="button" class="vg-knopf" data-vg="vor" ' + (n ? '' : 'disabled') + ' title="Vorherige Änderung (Alt + ↑)">↑</button><button type="button" class="vg-knopf" data-vg="weiter" ' + (n ? '' : 'disabled') + ' title="Nächste Änderung (Alt + ↓)">↓</button>' +
        '<button type="button" class="vg-knopf" data-vg="modus" title="Darstellung wechseln">' + (modus === 'zeilen' ? 'Nebeneinander' : 'Zeilenansicht') + '</button>' +
        '<button type="button" class="vg-knopf" data-vg="alle" title="Alle unveränderten Bereiche ein- oder ausklappen">Alles zeigen</button>' +
        (opt.schliessen ? '<button type="button" class="vg-knopf" data-vg="zu" title="Vergleich schließen">Schließen</button>' : '') +
        '</div></div>';
    }
    function zeileHtml(nr, html, art, seite) { return '<div class="vg-z ' + art + '"><span class="vg-nr">' + (nr == null ? '' : nr) + '</span><span class="vg-code">' + (html === '' ? ' ' : html) + '</span></div>'; }
    function rumpf() {
      var html = '', na = 1, nb = 1, idx = 0;
      bl.forEach(function (x, bi) {
        if (x.art === 'gleich') {
          var n = x.a.length, zeigen = offen[bi] || n <= 2 * KONTEXT + 1;
          var vor = bi === 0 ? 0 : KONTEXT, nach = bi === bl.length - 1 ? 0 : KONTEXT;
          if (bi === 0 && bl.length === 1) { vor = 0; nach = 0; zeigen = n <= 40 || offen[bi]; }
          var rows = [];
          x.a.forEach(function (z, i) {
            var sichtbar = zeigen || i < vor || i >= n - nach;
            if (sichtbar) rows.push(modus === 'zeilen' ? zeileHtml(na + i, esc(z), 'gleich') : '<div class="vg-paar"><div class="vg-zl">' + zeileHtml(na + i, esc(z), 'gleich') + '</div><div class="vg-zr">' + zeileHtml(nb + i, esc(z), 'gleich') + '</div></div>');
            else if (i === vor) rows.push('<div class="vg-falte" data-block="' + bi + '"><button type="button">' + (n - vor - nach) + ' unveränderte Zeilen anzeigen</button></div>');
          });
          html += rows.join(''); na += n; nb += n;
        } else {
          var hl = [], hr = [], i, k = Math.max(x.a.length, x.b.length), intraOk = x.art === 'aend' && k <= MAX_ZEILEN_INTRA;
          for (i = 0; i < k; i++) {
            var za = x.a[i], zb = x.b[i], la = za == null ? null : esc(za), lb = zb == null ? null : esc(zb);
            if (intraOk && za != null && zb != null) { var p = intra(za, zb); la = p[0]; lb = p[1]; }
            if (modus === 'zeilen') {
              if (za != null) hl.push(zeileHtml(na + i, la, 'minus'));
              if (zb != null) hr.push(zeileHtml(nb + i, lb, 'plus'));
            } else {
              hl.push('<div class="vg-paar"><div class="vg-zl">' + (za != null ? zeileHtml(na + i, la, 'minus') : zeileHtml(null, '', 'leer')) + '</div><div class="vg-zr">' + (zb != null ? zeileHtml(nb + i, lb, 'plus') : zeileHtml(null, '', 'leer')) + '</div></div>');
            }
          }
          html += '<div class="vg-aend" data-aend="' + (idx++) + '">' + hl.join('') + hr.join('') + '</div>';
          na += x.a.length; nb += x.b.length;
        }
      });
      return '<div class="vg-rumpf">' + (html || '<div class="vg-leer">Beide Fassungen sind leer.</div>') + '</div>';
    }
    function render() {
      var scroll = container.querySelector('.vg-rumpf') ? container.querySelector('.vg-rumpf').scrollTop : 0;
      container.innerHTML = kopf() + rumpf();
      var r = container.querySelector('.vg-rumpf'); if (r) r.scrollTop = scroll;
      markiere();
    }
    function markiere() {
      container.querySelectorAll('.vg-aend.aktiv').forEach(function (e) { e.classList.remove('aktiv'); });
      var e = container.querySelector('.vg-aend[data-aend="' + aktuelleAenderung + '"]'); if (e) { e.classList.add('aktiv'); e.scrollIntoView({block: 'center'}); }
    }
    function springe(richtung) {
      if (!anzahlAenderungen) return;
      aktuelleAenderung = (aktuelleAenderung + richtung + anzahlAenderungen) % anzahlAenderungen; markiere();
    }
    container.addEventListener('click', function (e) {
      var f = e.target.closest('.vg-falte'); if (f) { offen[f.dataset.block] = true; render(); return; }
      var k = e.target.closest('[data-vg]'); if (!k) return;
      var was = k.dataset.vg;
      if (was === 'vor') springe(-1); else if (was === 'weiter') springe(1);
      else if (was === 'modus') { modus = modus === 'zeilen' ? 'neben' : 'zeilen'; container.classList.toggle('vg-zeilen', modus === 'zeilen'); container.classList.toggle('vg-neben', modus !== 'zeilen'); render(); }
      else if (was === 'alle') { var alle = bl.every(function (x, i) { return x.art !== 'gleich' || offen[i]; }); bl.forEach(function (x, i) { offen[i] = !alle; }); render(); k = container.querySelector('[data-vg="alle"]'); if (k) k.textContent = alle ? 'Alles zeigen' : 'Einklappen'; }
      else if (was === 'zu' && opt.schliessen) opt.schliessen();
    });
    container.addEventListener('keydown', function (e) { if (e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); springe(e.key === 'ArrowDown' ? 1 : -1); } });
    container.tabIndex = 0;
    render();
    return {statistik: stat, aenderungen: anzahlAenderungen, springe: springe, setzeDunkel: function (an) { container.classList.toggle('dunkel', !!an); }, neu: function (l, r) { links = l || links; rechts = r || rechts; a = String(links.text || '').replace(/\r\n/g, '\n'); b = String(rechts.text || '').replace(/\r\n/g, '\n'); bl = bloecke(a, b); stat = {plus: 0, minus: 0, aend: 0}; offen = {}; aktuelleAenderung = -1; bl.forEach(function (x) { if (x.art === 'plus') stat.plus += x.b.length; else if (x.art === 'minus') stat.minus += x.a.length; else if (x.art === 'aend') { stat.aend++; stat.plus += x.b.length; stat.minus += x.a.length; } }); anzahlAenderungen = bl.filter(function (x) { return x.art !== 'gleich'; }).length; render(); }};
  };
})();
