// Gemeinsame Bildergalerie (Stefan, 20.12.2026): Karten mit vollständigem, unbeschnittenem Bild, Suche,
// Sortierung, Filter, Mehrfachauswahl und Karten-Aktionen. Genutzt von der Bilderverwaltung und vom
// Auswahldialog im KI-Assistenten. Keine Bilddaten im Browser gespeichert – nur Pfade.
window.swGalerie = function (wurzel, opt) {
  opt = opt || {};
  var IKON = {
    gross: '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
    stift: '<path d="m3 21 4-1 11-11-3-3L4 17z"/><path d="m14 7 3 3"/>',
    sparkles: '<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 15c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/>',
    mehr: '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
    haken: '<path d="m5 12 5 5L20 7"/>',
    hochladen: '<path d="M12 16V4"/><path d="m6 10 6-6 6 6"/><path d="M4 20h16"/>'
  };
  function svg(n, g) { return '<svg viewBox="0 0 24 24" width="' + (g || 16) + '" height="' + (g || 16) + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + IKON[n] + '</svg>'; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
  var HERKUNFT = {ki: 'KI-generiert', ki_bearbeitet: 'KI-bearbeitet', hochgeladen: 'Hochgeladen'};
  var STATUS = {verwendet: ['In Verwendung', 'ok'], keine: ['Keine Verwendung gefunden', 'neutral'], entwurf: ['Entwurf', 'entwurf'], unklar: ['Verwendung unklar', 'neutral']};

  var zustand = {bilder: [], suche: '', sortierung: 'neu', filter: 'alle', auswahl: []};

  function gefiltert() {
    var s = zustand.suche.trim().toLowerCase();
    var liste = zustand.bilder.filter(function (b) {
      if (zustand.filter === 'entwurf' && !b.entwurf) return false;
      if (zustand.filter !== 'entwurf' && zustand.filter !== 'alle' && b.herkunft !== zustand.filter) return false;
      if (zustand.filter === 'alle' && b.entwurf && !opt.mitEntwuerfen) return false;
      if (s && b.pfad.toLowerCase().indexOf(s) === -1) return false;
      return true;
    });
    var so = zustand.sortierung;
    liste.sort(function (a, b) {
      if (so === 'neu') return b.mtime.localeCompare(a.mtime) || a.pfad.localeCompare(b.pfad);
      if (so === 'alt') return a.mtime.localeCompare(b.mtime) || a.pfad.localeCompare(b.pfad);
      if (so === 'az') return a.name.localeCompare(b.name, 'de', {sensitivity: 'base'});
      if (so === 'za') return b.name.localeCompare(a.name, 'de', {sensitivity: 'base'});
      if (so === 'gross') return b.bytes - a.bytes;
      return 0;
    });
    return liste;
  }

  function karte(b) {
    var gewaehlt = zustand.auswahl.indexOf(b.pfad) !== -1;
    var nr = gewaehlt ? zustand.auswahl.indexOf(b.pfad) + 1 : 0;
    var masse = b.breite && b.hoehe ? b.breite + ' × ' + b.hoehe + ' px · ' : '';
    var st = STATUS[b.verwendung.status] || STATUS.keine;
    var stTipp = b.verwendung.status === 'verwendet' || b.verwendung.status === 'unklar' ? 'Gefunden in: ' + b.verwendung.dateien.map(function (d) { return '/' + d; }).join(', ') : (b.verwendung.status === 'keine' ? 'Kein Verweis in HTML, CSS oder JS gefunden – das ist keine Garantie' : 'Noch nicht übernommene Variante');
    var transparent = /\.(png|webp|gif|svg|avif)$/i.test(b.pfad);
    var rahmen = b.breite && b.hoehe
      ? '<span class="bk-rahmen' + (transparent ? ' schach' : '') + '" style="--r:' + (b.breite / b.hoehe).toFixed(4) + '"><img src="/datei/laden?pfad=' + encodeURIComponent(b.pfad) + '" alt="' + esc(b.name) + '" loading="lazy" decoding="async"></span>'
      : '<img class="bk-frei" src="/datei/laden?pfad=' + encodeURIComponent(b.pfad) + '" alt="' + esc(b.name) + '" loading="lazy" decoding="async">';
    return '<article class="bk' + (gewaehlt ? ' gewaehlt' : '') + '" data-pfad="' + esc(b.pfad) + '" tabindex="0" role="button" aria-label="' + esc(b.name) + '">'
      + (opt.auswahl ? '<label class="bk-wahl" data-tipp="' + (gewaehlt ? 'Auswahl aufheben' : 'Auswählen') + '"><input type="checkbox"' + (gewaehlt ? ' checked' : '') + ' aria-label="Bild auswählen">' + (nr ? '<b>' + nr + '</b>' : svg('haken', 13)) + '</label>' : '')
      + '<div class="bk-bild">' + rahmen + '</div>'
      + '<div class="bk-info"><div class="bk-name" title="' + esc(b.pfad) + '">' + esc(b.name) + '</div>'
      + '<div class="bk-meta">' + masse + esc(b.groesse) + '</div>'
      + '<div class="bk-zeile">' + (b.herkunft ? '<span class="bk-herkunft">' + (b.herkunft !== 'hochgeladen' ? svg('sparkles', 12) + ' ' : svg('hochladen', 12) + ' ') + HERKUNFT[b.herkunft] + '</span>' : '<span></span>')
      + '<span class="bk-status ' + st[1] + '" data-tipp="' + esc(stTipp) + '">' + st[0] + '</span></div></div>'
      + (opt.aktionen ? '<div class="bk-aktionen">'
        + '<button type="button" data-aktion="gross" data-tipp="Vergrößern" aria-label="Vergrößern">' + svg('gross') + '</button>'
        + '<button type="button" data-aktion="bearbeiten" data-tipp="Bearbeiten" aria-label="Bearbeiten">' + svg('stift') + '</button>'
        + '<button type="button" data-aktion="verwenden" data-tipp="Auf Website verwenden" aria-label="Auf Website verwenden">' + svg('sparkles') + '</button>'
        + '<button type="button" data-aktion="mehr" data-tipp="Weitere Bildaktionen" aria-label="Weitere Bildaktionen">' + svg('mehr') + '</button>'
        + '</div>' : '')
      + '</article>';
  }

  function render() {
    var liste = gefiltert();
    if (!liste.length) {
      wurzel.innerHTML = '<div class="bk-leer">' + esc(zustand.bilder.length ? 'Keine Bilder passen zu Suche oder Filter.' : (opt.leer || 'Noch keine Bilder. Erstellen Sie links ein Bild oder laden Sie eigene Bilder hoch.')) + '</div>';
    } else {
      wurzel.innerHTML = liste.map(karte).join('');
    }
    if (opt.gerendert) opt.gerendert(liste);
  }

  function umschalten(pfad) {
    var i = zustand.auswahl.indexOf(pfad);
    if (i === -1) zustand.auswahl.push(pfad); else zustand.auswahl.splice(i, 1);
    render();
    if (opt.auswahlGeaendert) opt.auswahlGeaendert(zustand.auswahl.slice());
  }

  wurzel.addEventListener('click', function (e) {
    var karteEl = e.target.closest('.bk'); if (!karteEl || !wurzel.contains(karteEl)) return;
    var pfad = karteEl.dataset.pfad;
    var wahl = e.target.closest('.bk-wahl');
    if (wahl) { e.preventDefault(); umschalten(pfad); return; }
    var knopf = e.target.closest('[data-aktion]');
    if (knopf) { e.stopPropagation(); if (opt.aktion) opt.aktion(knopf.dataset.aktion, pfad, knopf); return; }
    if (opt.auswahl && (zustand.auswahl.length || opt.nurAuswahl)) { umschalten(pfad); return; }
    if (opt.oeffnen) opt.oeffnen(pfad);
  });
  wurzel.addEventListener('keydown', function (e) {
    var karteEl = e.target.closest('.bk'); if (!karteEl || e.target !== karteEl) return;
    if (e.key === 'Enter') { e.preventDefault(); if (opt.auswahl && (zustand.auswahl.length || opt.nurAuswahl)) umschalten(karteEl.dataset.pfad); else if (opt.oeffnen) opt.oeffnen(karteEl.dataset.pfad); }
    if (e.key === ' ' && opt.auswahl) { e.preventDefault(); umschalten(karteEl.dataset.pfad); }
  });

  return {
    sichtbar: gefiltert,
    setzen: function (bilder) {
      zustand.bilder = bilder || [];
      var vorhanden = {}; zustand.bilder.forEach(function (b) { vorhanden[b.pfad] = true; });
      zustand.auswahl = zustand.auswahl.filter(function (p) { return vorhanden[p]; }); // gelöschte Bilder fallen aus der Auswahl
      render();
      if (opt.auswahlGeaendert) opt.auswahlGeaendert(zustand.auswahl.slice());
    },
    bilder: function () { return zustand.bilder; },
    finden: function (pfad) { return zustand.bilder.filter(function (b) { return b.pfad === pfad; })[0] || null; },
    suchen: function (s) { zustand.suche = s || ''; render(); },
    sortieren: function (s) { zustand.sortierung = s; render(); },
    filtern: function (f) { zustand.filter = f; render(); },
    auswahl: function () { return zustand.auswahl.slice(); },
    auswahlLeeren: function () { zustand.auswahl = []; render(); if (opt.auswahlGeaendert) opt.auswahlGeaendert([]); },
    render: render,
    svg: svg,
    esc: esc
  };
};
