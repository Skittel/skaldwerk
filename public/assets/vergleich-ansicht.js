/* Skaldwerk – Vergleichsansicht (UI-Auftrag Phase 4, 20.12.2026, §29, §31, §76).
   Gemeinsame Hülle um die Vergleichskomponente (vergleich.js): Kopfzeile mit Titel und Aktionen, Dateileiste mit
   +/− je Datei, Inhalt je Datei als Zeilenvergleich (Text), Bildpaar (Bilder) oder Angaben (Binärdateien).
   Wiederverwendet im Versionsverlauf (verlauf.js) und im Editor (editor.js, Modul Vergleich).

   window.swVergleichAnsicht(container, {
     titel, untertitel, hinweis,                 // Kopf
     dateien: [{pfad, art neu|geaendert|geloescht, text, bild, plus, minus, grund, bytesVor, bytesNach}],
     von: {bezeichnung, zeit}, bis: {bezeichnung, zeit},
     laden(datei) → Promise<{links: {vorhanden, art text|bild|binaer, inhalt, url, bytes}, rechts: {…}}>,
     aktionen: HTML-Zeichenkette für den Kopf (optional), verdrahten(el, api) (optional),
     schliessen: Funktion (optional), start: Pfad (optional), dunkel: boolean
   }) → {el, zeige(pfad), aktiv(), zerstoeren} */
(function () {
  'use strict';
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  function bytes(b) { if (b == null) return '–'; if (b < 1024) return b + ' B'; if (b < 1048576) return (b / 1024).toFixed(1).replace('.', ',') + ' KB'; return (b / 1048576).toFixed(2).replace('.', ',') + ' MB'; }
  var MARKE = {neu: 'neu', geaendert: '', geloescht: 'gelöscht'};

  window.swVergleichAnsicht = function (container, opt) {
    opt = opt || {};
    var dateien = opt.dateien || [], aktiv = null, cache = {}, zerstoert = false, laufendes = 0;
    container.classList.add('vg-ansicht');
    container.innerHTML =
      '<div class="vg-leiste"><h2>' + esc(opt.titel || 'Vergleich') + '</h2>' + (opt.untertitel ? '<span class="mut">' + esc(opt.untertitel) + '</span>' : '') +
        (opt.aktionen || '') + (opt.schliessen ? '<button type="button" class="vg-knopf" data-vga="zu" title="Vergleich schließen">Schließen</button>' : '') + '</div>' +
      (opt.hinweis ? '<div class="vg-hinweis">' + esc(opt.hinweis) + '</div>' : '') +
      '<div class="vg-dateien" role="tablist"></div><div class="vg-inhalt"></div>';
    var leiste = container.querySelector('.vg-dateien'), inhalt = container.querySelector('.vg-inhalt');

    function chips() {
      if (!dateien.length) { leiste.innerHTML = '<span class="mut">Keine Dateiänderung.</span>'; return; }
      leiste.innerHTML = dateien.map(function (d) {
        var m = MARKE[d.art] || '';
        return '<button type="button" class="vg-datei' + (aktiv && aktiv.pfad === d.pfad ? ' aktiv' : '') + (d.art === 'neu' ? ' plus' : d.art === 'geloescht' ? ' minus' : '') + '" role="tab" data-pfad="' + esc(d.pfad) + '" title="' + esc('/' + d.pfad) + '" aria-selected="' + (aktiv && aktiv.pfad === d.pfad ? 'true' : 'false') + '">' +
          esc(d.pfad) + (m ? '<span class="marke">' + m + '</span>' : '') +
          (d.text && d.plus != null ? '<span class="plus">+' + d.plus + '</span><span class="minus">−' + d.minus + '</span>' : '') + '</button>';
      }).join('');
      var a = leiste.querySelector('.vg-datei.aktiv'); if (a && a.scrollIntoView) a.scrollIntoView({block: 'nearest', inline: 'nearest'});
    }

    function seite(x, bez) {
      if (!x || !x.vorhanden) return '<div class="vg-bild"><span class="vg-bez">' + esc(bez) + '</span><div class="rahmen"><span class="leer">Datei nicht vorhanden</span></div></div>';
      if (x.art === 'bild' && x.url) return '<div class="vg-bild"><span class="vg-bez">' + esc(bez) + ' <span class="mut">' + esc(bytes(x.bytes)) + '</span></span><div class="rahmen"><img src="' + esc(x.url) + '" alt="' + esc(bez) + '"></div></div>';
      return '<div class="vg-bild"><span class="vg-bez">' + esc(bez) + '</span><div class="rahmen"><span class="leer">' + esc(bytes(x.bytes)) + (x.url ? ' · <a href="' + esc(x.url) + (x.url.indexOf('?') >= 0 ? '&' : '?') + 'download=1">Herunterladen</a>' : '') + '</span></div></div>';
    }
    function meta(d, s) {
      var l = s.links || {}, r = s.rechts || {};
      return '<div class="vg-meta"><p><strong>/' + esc(d.pfad) + '</strong>' + (d.grund ? ' · <span class="mut">' + esc(d.grund) + '</span>' : '') + '</p><table>' +
        '<tr><td></td><td>' + esc((opt.von || {}).bezeichnung || 'Vorher') + '</td><td>' + esc((opt.bis || {}).bezeichnung || 'Nachher') + '</td></tr>' +
        '<tr><td>Vorhanden</td><td>' + (l.vorhanden ? 'ja' : 'nein') + '</td><td>' + (r.vorhanden ? 'ja' : 'nein') + '</td></tr>' +
        '<tr><td>Größe</td><td>' + esc(l.vorhanden ? bytes(l.bytes) : '–') + '</td><td>' + esc(r.vorhanden ? bytes(r.bytes) : '–') + '</td></tr>' +
        (l.sha256 || r.sha256 ? '<tr><td>Prüfsumme</td><td><code>' + esc((l.sha256 || '').slice(0, 12) || '–') + '</code></td><td><code>' + esc((r.sha256 || '').slice(0, 12) || '–') + '</code></td></tr>' : '') +
        (l.url || r.url ? '<tr><td>Datei</td><td>' + (l.url ? '<a href="' + esc(l.url) + '" target="_blank" rel="noopener">Öffnen</a>' : '–') + '</td><td>' + (r.url ? '<a href="' + esc(r.url) + '" target="_blank" rel="noopener">Öffnen</a>' : '–') + '</td></tr>' : '') +
        '</table>' + (d.text === false && !d.bild ? '<p class="mut">Für diese Datei gibt es keinen Zeilenvergleich.</p>' : '') + '</div>';
    }

    function zeige(pfad) {
      var d = dateien.filter(function (x) { return x.pfad === pfad; })[0] || dateien[0]; if (!d) { inhalt.innerHTML = '<div class="vg-meta mut">Keine Dateien im Vergleich.</div>'; return Promise.resolve(); }
      aktiv = d; chips();
      inhalt.innerHTML = '<div class="vg-meta mut">Lade /' + esc(d.pfad) + ' …</div>';
      var nr = ++laufendes;
      var p = cache[d.pfad] ? Promise.resolve(cache[d.pfad]) : Promise.resolve(opt.laden ? opt.laden(d) : null);
      return p.then(function (s) {
        if (zerstoert || nr !== laufendes) return;
        if (!s) { inhalt.innerHTML = '<div class="vg-meta mut">Inhalt nicht verfügbar.</div>'; return; }
        cache[d.pfad] = s;
        var l = s.links || {}, r = s.rechts || {};
        var vonBez = (opt.von || {}).bezeichnung || 'Vorher', bisBez = (opt.bis || {}).bezeichnung || 'Nachher';
        if ((l.art === 'text' || !l.vorhanden) && (r.art === 'text' || !r.vorhanden) && (l.vorhanden || r.vorhanden) && !d.grund) {
          inhalt.innerHTML = ''; var box = document.createElement('div'); inhalt.appendChild(box);
          window.swVergleich(box, {links: {text: l.vorhanden ? l.inhalt : '', bezeichnung: vonBez, zeit: (opt.von || {}).zeit || '', titel: '/' + d.pfad}, rechts: {text: r.vorhanden ? r.inhalt : '', bezeichnung: bisBez, zeit: (opt.bis || {}).zeit || '', titel: '/' + d.pfad}, dunkel: !!opt.dunkel});
        } else if (d.bild || l.art === 'bild' || r.art === 'bild') {
          inhalt.innerHTML = '<div class="vg-bilder">' + seite(l, vonBez) + seite(r, bisBez) + '</div>';
        } else {
          inhalt.innerHTML = meta(d, s);
        }
      }).catch(function () { if (!zerstoert && nr === laufendes) inhalt.innerHTML = '<div class="vg-meta mut">Der Vergleich konnte nicht geladen werden.</div>'; });
    }

    container.addEventListener('click', function (e) {
      var k = e.target.closest('[data-vga="zu"]'); if (k && opt.schliessen) { opt.schliessen(); return; }
      var c = e.target.closest('.vg-datei'); if (c) zeige(c.dataset.pfad);
    });
    chips();
    var api = {el: container, zeige: zeige, aktiv: function () { return aktiv; }, zerstoeren: function () { zerstoert = true; container.innerHTML = ''; container.classList.remove('vg-ansicht'); },
      setzeDateien: function (neu) { dateien = neu || []; cache = {}; aktiv = null; chips(); }};
    if (opt.verdrahten) opt.verdrahten(container, api);
    if (dateien.length) zeige(opt.start && dateien.some(function (x) { return x.pfad === opt.start; }) ? opt.start : dateien[0].pfad);
    else inhalt.innerHTML = '<div class="vg-meta mut">' + esc(opt.leerText || 'Zwischen den beiden Ständen gibt es keine Dateiänderung.') + '</div>';
    return api;
  };
})();
