// Bilderverwaltung (Stefan, 20.12.2026): Erstellen, Bearbeiten, Galerie, Vorschau, Varianten, Hochladen,
// Übergabe an den KI-Assistenten. Kostenpflichtige Läufe nur auf ausdrücklichen Klick; Fortschritt aus /ki/status.
(function () {
  var seite = document.getElementById('bilder-seite'); if (!seite) return;
  function $(id) { return document.getElementById(id); }
  var darfKi = seite.dataset.darfKi === '1', schreiben = seite.dataset.schreiben === '1';
  var kostenCent = JSON.parse(seite.dataset.kosten || '{}');
  var daten = JSON.parse(($('bl-daten') || {}).textContent || '[]');
  var startInfo = JSON.parse(($('bl-info') || {}).textContent || 'null');
  var sendet = false, aktuellerPfad = null, zoom = 1, natB = 0, natH = 0;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
  function euro(cent) { return (cent / 100).toLocaleString('de-DE', {style: 'currency', currency: 'EUR'}); }
  function csrfWert() { var i = document.querySelector('input[name="csrf_test_name"]'); return i ? i.value : ''; }
  function csrfSetzen(c) { if (!c) return; Object.keys(c).forEach(function (n) { document.querySelectorAll('input[name="' + n + '"]').forEach(function (i) { i.value = c[n]; }); }); }
  function meldung(text, ok) { var f = $('bl-fehler'); f.hidden = !text; f.textContent = text || ''; f.classList.toggle('ok', !!ok); if (text && ok) setTimeout(function () { if (f.textContent === text) { f.hidden = true; } }, 6000); }
  function hinweis(text) { $('bl-hinweis').textContent = text || ''; }
  function senden(url, felder, methode) {
    var fd = felder instanceof FormData ? felder : new FormData();
    if (!(felder instanceof FormData)) Object.keys(felder || {}).forEach(function (k) { fd.append(k, felder[k]); });
    if (!fd.has('csrf_test_name')) fd.append('csrf_test_name', csrfWert());
    return fetch(url, {method: methode || 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (r) {
      return r.json().then(function (d) { csrfSetzen(d.csrf); d.http = r.status; return d; });
    });
  }
  function frage(titel, text, knopf) {
    return new Promise(function (loesen) {
      var d = $('bl-dialog-frage'); $('bl-dialog-frage-titel').textContent = titel; $('bl-dialog-frage-text').textContent = text; $('bl-dialog-frage-ok').textContent = knopf || 'Ja';
      d.onclose = function () { loesen(d.returnValue === 'ok'); }; d.showModal();
    });
  }
  function nameFrage(titel, text, wert, knopf) {
    return new Promise(function (loesen) {
      var d = $('bl-dialog-name'), f = $('bl-dialog-name-feld'); $('bl-dialog-name-titel').textContent = titel; $('bl-dialog-name-text').textContent = text || ''; $('bl-dialog-name-ok').textContent = knopf || 'Übernehmen'; f.value = wert || '';
      d.onclose = function () { loesen(d.returnValue === 'ok' ? f.value.trim() : null); }; d.showModal(); f.focus(); f.select();
    });
  }
  function gross(pfad) { var d = $('bild-gross'); d.querySelector('img').src = '/datei/laden?pfad=' + encodeURIComponent(pfad); d.showModal(); }
  function verwenden(pfade) { if (!pfade.length) return; location.href = '/ki?bilder=' + encodeURIComponent(pfade.join(',')); }

  // ---------- Spalten, Galerie ----------
  window.swSpalten(seite, $('bl-griff'), 'sw-bl-b', function () { if (!$('bl-vorschau-ansicht').hidden) einpassen(); });
  var galerie = window.swGalerie($('bl-galerie'), {
    auswahl: true, aktionen: true,
    oeffnen: bearbeitenOeffnen,
    aktion: function (art, pfad, knopf) {
      if (art === 'gross') gross(pfad);
      else if (art === 'bearbeiten') bearbeitenOeffnen(pfad);
      else if (art === 'verwenden') verwenden([pfad]);
      else if (art === 'mehr') menueZeigen(pfad, knopf);
    },
    auswahlGeaendert: function (auswahl) {
      var leiste = $('bl-auswahlleiste'); leiste.hidden = !auswahl.length;
      $('bl-auswahl-text').textContent = auswahl.length + (auswahl.length === 1 ? ' Bild ausgewählt' : ' Bilder ausgewählt');
    },
    gerendert: function () { var n = galerie.bilder().filter(function (b) { return !b.entwurf; }).length, e = galerie.bilder().length - n; $('bl-anzahl').textContent = '(' + n + (e ? ' · ' + e + ' ' + (e === 1 ? 'Entwurf' : 'Entwürfe') : '') + ')'; }
  });
  galerie.setzen(daten);
  $('bl-suche').addEventListener('input', function () { galerie.suchen(this.value); });
  $('bl-sortierung').addEventListener('change', function () { galerie.sortieren(this.value); });
  $('bl-filter').addEventListener('change', function () { galerie.filtern(this.value); });
  $('bl-auswahl-aufheben').addEventListener('click', function () { galerie.auswahlLeeren(); });
  $('bl-auswahl-verwenden').addEventListener('click', function () { verwenden(galerie.auswahl()); });
  function listeLaden() {
    return fetch('/bilder/liste', {cache: 'no-store'}).then(function (r) { return r.json(); }).then(function (d) { galerie.setzen(d.bilder || []); if (!$('bl-varianten-ansicht').hidden) variantenRendern(); }).catch(function () {});
  }

  // ---------- Dreipunkt-Menü ----------
  var menue = $('bk-menue'), menuePfad = null;
  function menueZeigen(pfad, anker) {
    menuePfad = pfad;
    var b = galerie.finden(pfad) || {verwendung: {status: 'unklar', dateien: []}};
    var eintraege = [['herunterladen', 'Herunterladen'], ['pfad', 'Dateipfad kopieren']];
    if (schreiben) eintraege = eintraege.concat([['umbenennen', 'Umbenennen'], ['duplizieren', 'Duplizieren'], ['ersetzen', 'Ersetzen …']]);
    if (b.entwurf && schreiben) eintraege.push(['uebernehmen', 'In die Galerie übernehmen']);
    eintraege.push(['editor', 'Im Editor öffnen']);
    if (schreiben) eintraege.push(['loeschen', 'Löschen']);
    menue.innerHTML = eintraege.map(function (e) { return '<button type="button" role="menuitem" data-menue="' + e[0] + '"' + (e[0] === 'loeschen' ? ' class="warnung"' : '') + '>' + e[1] + '</button>'; }).join('');
    menue.hidden = false;
    var r = anker.getBoundingClientRect(); menue.style.top = (r.bottom + 4 + window.scrollY) + 'px'; menue.style.left = Math.max(8, Math.min(r.right - menue.offsetWidth, window.innerWidth - menue.offsetWidth - 8)) + 'px';
    var erster = menue.querySelector('button'); if (erster) erster.focus();
  }
  function menueSchliessen() { menue.hidden = true; }
  document.addEventListener('click', function (e) { if (!menue.hidden && !menue.contains(e.target) && !e.target.closest('[data-aktion="mehr"], #bl-vorschau-mehr')) menueSchliessen(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') menueSchliessen(); });
  menue.addEventListener('click', function (e) {
    var k = e.target.closest('[data-menue]'); if (!k) return; menueSchliessen(); var pfad = menuePfad; var b = galerie.finden(pfad);
    var art = k.dataset.menue;
    if (art === 'herunterladen') { location.href = '/datei/laden?pfad=' + encodeURIComponent(pfad) + '&download=1'; }
    else if (art === 'pfad') { navigator.clipboard.writeText('/' + pfad).then(function () { meldung('Pfad /' + pfad + ' kopiert.', true); }); }
    else if (art === 'editor') { location.href = '/dateien?datei=' + encodeURIComponent(pfad); }
    else if (art === 'umbenennen') {
      nameFrage('Bild umbenennen', 'Verweise in Ihren Seiten werden nicht automatisch angepasst. Nutzen Sie dafür den KI-Assistenten.', pfad.split('/').pop(), 'Umbenennen').then(function (neu) {
        if (!neu) return; aktion({art: 'umbenennen', pfad: pfad, name: neu}).then(function (d) { if (d && d.ok && aktuellerPfad === pfad) bearbeitenOeffnen(d.pfad); });
      });
    }
    else if (art === 'duplizieren') { aktion({art: 'duplizieren', pfad: pfad}); }
    else if (art === 'uebernehmen') { aktion({art: 'uebernehmen', pfad: pfad}); }
    else if (art === 'ersetzen') { ersetzenPfad = pfad; $('bl-datei-ersetzen').value = ''; $('bl-datei-ersetzen').click(); }
    else if (art === 'loeschen') {
      var warn = b && b.verwendung.status === 'verwendet' ? ' Achtung: Das Bild wird verwendet in ' + b.verwendung.dateien.map(function (d) { return '/' + d; }).join(', ') + ' – dort entsteht eine Lücke.' : (b && b.verwendung.status === 'unklar' ? ' Die Verwendung ließ sich nicht sicher feststellen.' : '');
      frage('Bild löschen?', '/' + pfad + ' wird aus dem Arbeitsstand entfernt.' + warn + ' Über den Verlauf lässt es sich wiederherstellen.', 'Löschen').then(function (ja) {
        if (!ja) return; aktion({art: 'loeschen', pfad: pfad}).then(function (d) { if (d && d.ok && aktuellerPfad === pfad) galerieZeigen(); });
      });
    }
  });
  function aktion(felder) {
    return senden('/bilder/aktion', felder).then(function (d) { meldung(d.meldung, d.ok); if (d.ok) listeLaden(); return d; }).catch(function () { meldung('Die Aktion konnte nicht ausgeführt werden.', false); });
  }

  // ---------- Hochladen: Knopf, Ablegen, Zwischenablage ----------
  var ersetzenPfad = null;
  if (schreiben) {
    $('bl-hochladen').addEventListener('click', function () { $('bl-datei').value = ''; $('bl-datei').click(); });
    $('bl-datei').addEventListener('change', function () { hochladen(Array.prototype.slice.call(this.files)); });
    $('bl-datei-ersetzen').addEventListener('change', function () {
      var f = this.files[0]; if (!f || !ersetzenPfad) return; var pfad = ersetzenPfad; ersetzenPfad = null;
      frage('Bild ersetzen?', '/' + pfad + ' wird durch „' + f.name + '“ ersetzt. Die Darstellung ändert sich an allen Stellen, an denen dieses Bild verwendet wird.', 'Ersetzen').then(function (ja) { if (ja) hochladen([f], {zielpfad: pfad, ueberschreiben: '1'}); });
    });
    var flaeche = $('bl-galerie');
    ['dragenter', 'dragover'].forEach(function (ev) { flaeche.addEventListener(ev, function (e) { if (!e.dataTransfer || !Array.prototype.some.call(e.dataTransfer.types, function (t) { return t === 'Files'; })) return; e.preventDefault(); flaeche.classList.add('ablage'); }); });
    flaeche.addEventListener('dragleave', function (e) { if (!flaeche.contains(e.relatedTarget)) flaeche.classList.remove('ablage'); });
    flaeche.addEventListener('drop', function (e) { if (!e.dataTransfer || !e.dataTransfer.files.length) return; e.preventDefault(); flaeche.classList.remove('ablage'); hochladen(Array.prototype.slice.call(e.dataTransfer.files)); });
    document.addEventListener('paste', function (e) {
      var ziel = e.target; if (ziel && (ziel.tagName === 'INPUT' || ziel.tagName === 'TEXTAREA' || ziel.isContentEditable)) return; // normales Einfügen von Text bleibt
      var dateien = []; Array.prototype.forEach.call((e.clipboardData || {}).items || [], function (it) { if (it.kind === 'file' && /^image\//.test(it.type)) { var f = it.getAsFile(); if (f) dateien.push(new File([f], f.name && f.name !== 'image.png' ? f.name : 'zwischenablage-' + new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14) + '.' + (it.type.split('/')[1] || 'png').replace('jpeg', 'jpg'), {type: f.type})); } });
      if (dateien.length) { e.preventDefault(); hochladen(dateien); }
    });
  }
  function hochladen(dateien, extra) {
    if (!dateien.length || !schreiben) return;
    var stand = $('bl-upload-stand'), ok = 0, meldungen = [];
    stand.hidden = false;
    function eine(i, ueberschreiben) {
      if (i >= dateien.length) { stand.textContent = ok + ' von ' + dateien.length + ' hochgeladen.' + (meldungen.length ? ' ' + meldungen.join(' ') : ''); setTimeout(function () { stand.hidden = true; }, meldungen.length ? 9000 : 3000); listeLaden(); return; }
      var f = dateien[i]; stand.textContent = 'Lädt ' + (i + 1) + ' von ' + dateien.length + ': ' + f.name + ' …';
      var fd = new FormData(); fd.append('dateien[]', f, f.name); fd.append('ordner', 'bilder');
      if (extra && extra.zielpfad) fd.append('zielpfad', extra.zielpfad);
      if (ueberschreiben || (extra && extra.ueberschreiben === '1')) fd.append('ueberschreiben', '1');
      senden('/bilder/hochladen', fd).then(function (d) {
        if (d.http === 409 && d.kollision && d.kollision.length) {
          frage('Datei vorhanden', '/' + d.kollision[0] + ' gibt es schon. Überschreiben?', 'Überschreiben').then(function (ja) { if (ja) eine(i, true); else { meldungen.push(f.name + ' übersprungen.'); eine(i + 1, false); } });
          return;
        }
        if (d.ok) ok += (d.ok.length !== undefined ? d.ok.length : 1); else meldungen.push(d.meldung || (f.name + ' fehlgeschlagen.'));
        if (d.fehler && d.fehler.length) d.fehler.forEach(function (x) { meldungen.push(x.datei + ': ' + x.grund + '.'); });
        eine(i + 1, false);
      }).catch(function () { meldungen.push(f.name + ': Übertragung fehlgeschlagen.'); eine(i + 1, false); });
    }
    eine(0, false);
  }

  // ---------- Erstellen ----------
  var form = $('bl-form-erzeugen'), ta = $('bl-prompt'), start = $('bl-start');
  function gewaehlt(name) { var el = form.querySelector('input[name="' + name + '"]:checked'); return el ? el.value : ''; }
  function kostenAnzeigen() {
    if (!$('bl-erstellen').hidden) {
      var n = parseInt(gewaehlt('anzahl') || '1', 10), c = kostenCent[gewaehlt('format') || 'quer'] || 0;
      $('bl-kosten').textContent = n + (n === 1 ? ' Bild' : ' Bilder') + ' · ca. ' + euro(n * c);
      start.hidden = false; start.disabled = !darfKi || sendet || ta.value.trim().length < 3;
    } else { $('bl-kosten').textContent = ''; start.hidden = true; }
  }
  function hoehe() { ta.style.height = 'auto'; ta.style.height = Math.min(Math.max(140, ta.scrollHeight + 2), Math.floor(document.querySelector('.ki-links').clientHeight * (seite.classList.contains('ki-gross-feld') ? 0.6 : 0.35))) + 'px'; }
  ta.addEventListener('input', function () { hoehe(); kostenAnzeigen(); }); hoehe();
  $('bl-gross').addEventListener('click', function () { seite.classList.toggle('ki-gross-feld'); hoehe(); });
  form.addEventListener('change', kostenAnzeigen);
  ta.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); if (!start.disabled) form.requestSubmit(); } });
  document.querySelectorAll('#bl-erstellen [data-beispiel]').forEach(function (b) { b.addEventListener('click', function () {
    var t = b.dataset.beispiel; if (ta.value.trim() && ta.value.trim() !== t && !confirm('Den vorhandenen Text ersetzen?')) return; ta.value = t; hoehe(); kostenAnzeigen(); ta.focus();
  }); });
  var vorlage = $('bl-vorlage'); if (vorlage) vorlage.addEventListener('click', function () { var sv = $('bl-stilvorgabe'); if (sv.value.trim() && !confirm('Vorhandene Stilvorgabe ersetzen?')) return; sv.value = vorlage.dataset.vorlage; });
  form.addEventListener('submit', function (e) {
    e.preventDefault(); if (sendet || start.disabled) return;
    erzeugen(false);
  });
  function erzeugen(ueberschreiben) {
    sendet = true; kostenAnzeigen(); meldung('');
    var fd = new FormData(form); fd.set('ueberschreiben', ueberschreiben ? '1' : '0');
    senden('/bilder/erzeugen', fd).then(function (d) {
      if (d.http === 409 && d.kollision) {
        sendet = false; kostenAnzeigen();
        frage('Dateiname vergeben', '/' + d.kollision + ' gibt es schon. Überschreiben? Sonst wird „' + d.vorschlag + '“ verwendet.', 'Überschreiben').then(function (ja) { if (ja) erzeugen(true); else { $('bl-dateiname').value = d.vorschlag; erzeugen(false); } });
        return;
      }
      if (!d.ok || !d.lauf) { sendet = false; kostenAnzeigen(); meldung(d.meldung || 'Der Auftrag konnte nicht gestartet werden.', false); return; }
      pollen(d.lauf, 'erzeugen');
    }).catch(function () { sendet = false; kostenAnzeigen(); meldung('Übertragung fehlgeschlagen – Ihre Eingaben bleiben erhalten.', false); });
  }

  // ---------- Laufender Auftrag ----------
  var laufendeId = null;
  function pollen(id, art) {
    laufendeId = id; sendet = true; kostenAnzeigen(); seite.dataset.kiAktiv = '1';
    var bearbForm = document.getElementById('bl-form-bearbeiten'); if (bearbForm) bearbForm.querySelectorAll('button, textarea').forEach(function (x) { x.disabled = true; });
    function tick() {
      fetch('/ki/status/' + encodeURIComponent(id), {cache: 'no-store'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (s) {
        if (!s) { setTimeout(tick, 5000); return; }
        if (s.ergebnis === null) {
          hinweis((art === 'erzeugen' ? 'Bild wird erstellt' : 'Bild wird bearbeitet') + ' … ' + (s.gestartet ? 'seit ' + s.dauer_s + ' Sekunden' : 'wartet auf den Start') + (s.letzte_aktion && s.gestartet ? ' · ' + s.letzte_aktion : ''));
          setTimeout(tick, 3000); return;
        }
        laufendeId = null; sendet = false; seite.dataset.kiAktiv = '0'; hinweis('');
        standLaden();
        listeLaden().then(function () {
          var dateien = s.dateien || [];
          if (s.status === 'fertig') {
            meldung(s.ergebnis || 'Auftrag abgeschlossen.', true);
            if (art === 'erzeugen') { ta.value = ''; hoehe(); }
            if (dateien.length > 1) variantenZeigen(); else if (dateien.length === 1) bearbeitenOeffnen(dateien[0]); else if (art === 'bearbeiten' && aktuellerPfad) bearbeitenOeffnen(aktuellerPfad);
          } else {
            meldung(s.ergebnis || 'Der Auftrag ist fehlgeschlagen. Ihre Eingaben sind erhalten.', false);
            if (art === 'bearbeiten' && aktuellerPfad) bearbeitenOeffnen(aktuellerPfad, true);
          }
          kostenAnzeigen();
        });
      }).catch(function () { setTimeout(tick, 5000); });
    }
    tick();
  }
  function standLaden() {
    fetch('/ki/stand', {cache: 'no-store'}).then(function (r) { return r.json(); }).then(function (s) {
      $('ki-stand-text').textContent = s.verbraucht + (s.limit ? ' / ' + s.limit : '');
      document.querySelectorAll('[data-stand]').forEach(function (d) { if (s[d.dataset.stand] != null) d.textContent = s[d.dataset.stand]; });
      var b = document.querySelector('.ki-balken span'); if (b && s.prozent != null) { b.style.width = s.prozent + '%'; b.className = s.prozent >= 90 ? 'rot' : (s.prozent >= 75 ? 'orange' : ''); }
      if (s.erschoepft) { hinweis('Monatslimit erschöpft, Rücksetzung am Monatsersten.'); darfKi = false; kostenAnzeigen(); }
    }).catch(function () {});
  }

  // ---------- Ansichten ----------
  function zeigen(links, rechts) {
    ['bl-erstellen', 'bl-bearbeiten'].forEach(function (id) { $(id).hidden = id !== links; });
    ['bl-galerie-ansicht', 'bl-vorschau-ansicht', 'bl-varianten-ansicht'].forEach(function (id) { $(id).hidden = id !== rechts; });
    kostenAnzeigen();
  }
  function galerieZeigen() { aktuellerPfad = null; zeigen('bl-erstellen', 'bl-galerie-ansicht'); history.replaceState(null, '', '/bilder'); }
  $('bl-zurueck').addEventListener('click', galerieZeigen);
  $('bl-varianten-zurueck').addEventListener('click', galerieZeigen);

  // ---------- Bearbeiten ----------
  function bearbeitenOeffnen(pfad, behalteText) {
    var alterText = behalteText && $('bl-anweisung') ? $('bl-anweisung').value : '';
    fetch('/bilder/info?pfad=' + encodeURIComponent(pfad), {cache: 'no-store'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (info) {
      if (!info) { meldung('Das Bild wurde nicht gefunden.', false); listeLaden(); return; }
      bearbeitenRendern(info); if (alterText && $('bl-anweisung')) $('bl-anweisung').value = alterText;
      vorschauZeigen(info); zeigen('bl-bearbeiten', 'bl-vorschau-ansicht'); history.replaceState(null, '', '/bilder?bild=' + encodeURIComponent(pfad));
    });
  }
  function bearbeitenRendern(info) {
    aktuellerPfad = info.pfad;
    var b = info.begleit || {}, svgDatei = info.format === 'SVG';
    var herk = {ki: 'KI-generiert', ki_bearbeitet: 'KI-bearbeitet', hochgeladen: 'Hochgeladen'}[info.herkunft] || '–';
    var zeit = b.zeit || info.mtime; var zeitText = zeit ? new Date(zeit).toLocaleString('de-DE', {dateStyle: 'medium', timeStyle: 'short'}) + ' Uhr' : '–';
    var verw = info.verwendung || {status: 'unklar', dateien: []};
    var verwText = verw.status === 'verwendet' ? 'Verwendet in ' + verw.dateien.map(function (d) { return '/' + d; }).join(', ') : (verw.status === 'unklar' ? 'Verwendung unklar (gleichnamige Dateien)' : (verw.status === 'entwurf' ? 'Entwurf, noch nicht übernommen' : 'Keine Verwendung gefunden'));
    var h = '<dl class="bl-dl">'
      + '<dt>Dateiname</dt><dd>' + esc(info.name) + '</dd>'
      + (info.breite ? '<dt>Auflösung</dt><dd>' + info.breite + ' × ' + info.hoehe + ' px</dd>' : '')
      + '<dt>Dateigröße</dt><dd>' + esc(info.groesse) + '</dd>'
      + '<dt>Dateiformat</dt><dd>' + esc(info.format) + '</dd>'
      + '<dt>Herkunft</dt><dd>' + herk + '</dd>'
      + '<dt>Erstellt</dt><dd>' + esc(zeitText) + '</dd>'
      + '<dt>Verwendung</dt><dd>' + esc(verwText) + '</dd>'
      + '</dl>';
    if (info.entwurf && schreiben) h += '<div class="bl-entwurf-hinweis">Dieses Bild ist ein Entwurf. <button type="button" class="knopf klein primaer" data-entwurf-uebernehmen>In die Galerie übernehmen</button></div>';
    h += '<h4 class="bl-h4">Mit KI bearbeiten</h4>';
    if (svgDatei) {
      h += '<p class="bl-hilfe">SVG-Grafiken lassen sich nicht mit KI bearbeiten oder umrechnen. Sie können sie herunterladen, ersetzen oder im Editor bearbeiten.</p>';
    } else {
      h += '<form id="bl-form-bearbeiten" autocomplete="off"><input type="hidden" name="pfad" value="' + esc(info.pfad) + '">'
        + '<label class="bl-label" for="bl-anweisung">Was möchten Sie an diesem Bild ändern?</label>'
        + '<textarea id="bl-anweisung" name="anweisung" class="bl-textarea" rows="3" maxlength="4000" placeholder="Beschreiben Sie beispielsweise, welche Farben, Gegenstände oder Details verändert werden sollen …"' + (darfKi ? '' : ' disabled') + '></textarea>'
        + '<div class="bl-vorschlaege">' + ['Hintergrund entfernen', 'Bild heller gestalten', 'Farben anpassen', 'Ein Objekt entfernen', 'Hintergrund verändern'].map(function (v) { return '<button type="button" data-vorschlag="' + esc(v) + '">' + v + '</button>'; }).join('') + '</div>'
        + '<div class="bl-label">Ergebnis speichern</div>'
        + '<label class="bl-radio"><input type="radio" name="ersetzen" value="0" checked> Als neues Bild speichern <span class="mut">(Original bleibt erhalten)</span></label>'
        + '<label class="bl-radio"><input type="radio" name="ersetzen" value="1"> Bestehendes Bild ersetzen</label>'
        + '<p class="bl-hilfe bl-ersetzen-hinweis" hidden>Beim Ersetzen ändert sich die Darstellung an allen Stellen, an denen dieses Bild verwendet wird.</p>'
        + '<div class="bl-aktionszeile"><span class="bl-kosten">' + (info.kosten_cent != null ? 'ca. ' + euro(info.kosten_cent) : '') + '</span><button class="knopf primaer" type="submit" id="bl-bearbeiten-start" disabled>' + galerie.svg('sparkles', 16) + ' Mit KI bearbeiten</button></div>'
        + '</form>';
      h += '<details class="bl-klapp"><summary>Größe und Format ändern</summary><form id="bl-form-ableiten" autocomplete="off"><input type="hidden" name="pfad" value="' + esc(info.pfad) + '">'
        + '<p class="bl-hilfe">Aktuelle Größe: ' + (info.breite ? info.breite + ' × ' + info.hoehe + ' px' : 'unbekannt') + '. Diese Umrechnung ist kostenlos und legt eine neue Datei an.</p>'
        + '<div class="bl-zeile"><label>Breite <input type="number" name="breite" min="16" max="4096" step="1" value="' + (info.breite ? Math.min(info.breite, 960) : 960) + '" class="bl-zahl"> px</label><span class="mut" id="bl-ableiten-hoehe"></span>'
        + '<label>Format <select name="endung" class="bl-select"><option value="webp">WebP</option><option value="jpg">JPG</option><option value="png">PNG</option></select></label>'
        + '<button class="knopf klein" type="submit"' + (schreiben ? '' : ' disabled') + '>Größenvariante erstellen</button></div></form></details>';
    }
    var tech = '<dl class="bl-dl klein"><dt>Dateipfad</dt><dd><code>/' + esc(info.pfad) + '</code> <button type="button" class="ikon kopieren klein" data-kopieren="/' + esc(info.pfad) + '" data-tipp="Pfad kopieren" aria-label="Pfad kopieren">' + '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>' + '</button></dd>';
    if (b.modell) tech += '<dt>KI-Modell</dt><dd>' + esc(b.modell) + '</dd>';
    if (b.prompt) tech += '<dt>Bildbeschreibung</dt><dd>' + esc(b.prompt) + '</dd>';
    if (b.anweisung) tech += '<dt>Anweisung</dt><dd>' + esc(b.anweisung) + '</dd>';
    if (b.stil) tech += '<dt>Bildstil</dt><dd>' + esc(b.stil) + '</dd>';
    if (b.stilvorgabe || b.stilprofil) tech += '<dt>Stilvorgabe</dt><dd>' + esc(b.stilvorgabe || b.stilprofil) + '</dd>';
    if (b.quelle) tech += '<dt>Quelldatei</dt><dd>/' + esc(b.quelle) + '</dd>';
    if (b.quelle_kopie) tech += '<dt>Kopie von</dt><dd>/' + esc(b.quelle_kopie) + '</dd>';
    if (b.lauf) tech += '<dt>Auftragskennung</dt><dd><code>' + esc(b.lauf) + '</code></dd>';
    if (b.zeit) tech += '<dt>Erstellt</dt><dd>' + esc(new Date(b.zeit).toLocaleString('de-DE')) + '</dd>';
    Object.keys(b).forEach(function (k) { if (['modell', 'prompt', 'anweisung', 'stil', 'stilvorgabe', 'stilprofil', 'quelle', 'quelle_kopie', 'lauf', 'zeit', 'breite', 'hoehe', 'bytes', 'format'].indexOf(k) === -1) tech += '<dt>' + esc(k) + '</dt><dd>' + esc(typeof b[k] === 'object' ? JSON.stringify(b[k]) : b[k]) + '</dd>'; });
    tech += '</dl>';
    h += '<details class="bl-klapp"><summary>Technische Informationen</summary>' + tech + '</details>';
    var inhalt = $('bl-bearbeiten-inhalt'); inhalt.innerHTML = h; inhalt.scrollTop = 0;
    // Handler
    var fb = $('bl-form-bearbeiten');
    if (fb) {
      var an = $('bl-anweisung'), startB = $('bl-bearbeiten-start');
      function pruefen() { startB.disabled = !darfKi || sendet || an.value.trim().length < 3; }
      an.addEventListener('input', pruefen); pruefen();
      fb.querySelectorAll('[data-vorschlag]').forEach(function (v) { v.addEventListener('click', function () { an.value = (an.value.trim() ? an.value.replace(/\s*$/, '') + ' ' : '') + v.dataset.vorschlag + '.'; pruefen(); an.focus(); }); });
      fb.querySelectorAll('input[name="ersetzen"]').forEach(function (r) { r.addEventListener('change', function () { fb.querySelector('.bl-ersetzen-hinweis').hidden = fb.querySelector('input[name="ersetzen"]:checked').value !== '1'; }); });
      fb.addEventListener('submit', function (e) {
        e.preventDefault(); if (startB.disabled) return;
        var fd = new FormData(fb);
        var weiter = fd.get('ersetzen') === '1' ? frage('Bild ersetzen?', 'Das bearbeitete Bild ersetzt /' + info.pfad + '. Die Darstellung ändert sich an allen Verwendungsstellen. Das Original bleibt über den Verlauf wiederherstellbar.', 'Ersetzen') : Promise.resolve(true);
        weiter.then(function (ja) {
          if (!ja) return; sendet = true; pruefen(); meldung('');
          senden('/bilder/bearbeiten', fd).then(function (d) {
            if (!d.ok || !d.lauf) { sendet = false; pruefen(); meldung(d.meldung || 'Der Auftrag konnte nicht gestartet werden.', false); return; }
            pollen(d.lauf, 'bearbeiten');
          }).catch(function () { sendet = false; pruefen(); meldung('Übertragung fehlgeschlagen – Ihre Eingabe bleibt erhalten.', false); });
        });
      });
      var fa = $('bl-form-ableiten'), br = fa.querySelector('[name="breite"]'), hz = $('bl-ableiten-hoehe');
      function hoeheZeigen() { var w = parseInt(br.value, 10); hz.textContent = info.breite && w > 0 ? '→ ' + Math.round(w * info.hoehe / info.breite) + ' px hoch' : ''; }
      br.addEventListener('input', hoeheZeigen); hoeheZeigen();
      fa.addEventListener('submit', function (e) {
        e.preventDefault(); var k = fa.querySelector('button[type="submit"]'); k.disabled = true;
        senden('/bilder/ableiten', new FormData(fa)).then(function (d) { k.disabled = false; meldung(d.meldung, d.ok); if (d.ok) listeLaden(); }).catch(function () { k.disabled = false; meldung('Umrechnung fehlgeschlagen.', false); });
      });
    }
    inhalt.querySelectorAll('[data-kopieren]').forEach(function (k) { k.addEventListener('click', function () { navigator.clipboard.writeText(k.dataset.kopieren).then(function () { meldung('Pfad kopiert.', true); }); }); });
    var eu = inhalt.querySelector('[data-entwurf-uebernehmen]'); if (eu) eu.addEventListener('click', function () { aktion({art: 'uebernehmen', pfad: info.pfad}).then(function (d) { if (d && d.ok) bearbeitenOeffnen(d.pfad); }); });
  }

  // ---------- Große Vorschau ----------
  var bild = $('bl-vorschau-bild'), buehne = $('bl-buehne');
  function vorschauZeigen(info) {
    $('bl-vorschau-name').textContent = '/' + info.pfad;
    $('bl-download').href = '/datei/laden?pfad=' + encodeURIComponent(info.pfad) + '&download=1';
    bild.classList.toggle('schach', /\.(png|webp|gif|svg|avif)$/i.test(info.pfad));
    natB = info.breite || 0; natH = info.hoehe || 0;
    bild.onload = function () { natB = bild.naturalWidth || natB; natH = bild.naturalHeight || natH; einpassen(); };
    bild.src = '/datei/laden?pfad=' + encodeURIComponent(info.pfad) + '&t=' + Date.now();
    if (bild.complete && bild.naturalWidth) bild.onload();
  }
  function zoomSetzen(z) { zoom = Math.max(0.05, Math.min(8, z)); if (natB) { bild.style.width = Math.round(natB * zoom) + 'px'; bild.style.height = Math.round(natH * zoom) + 'px'; } $('bl-zoom-wert').textContent = Math.round(zoom * 100) + ' %'; }
  function einpassen() { if (!natB || !natH) return; var pb = buehne.clientWidth - 48, ph = buehne.clientHeight - 48; zoomSetzen(Math.min(1, pb / natB, ph / natH)); }
  document.querySelectorAll('[data-zoom]').forEach(function (k) { k.addEventListener('click', function () {
    var a = k.dataset.zoom; if (a === 'ein') zoomSetzen(zoom * 1.25); else if (a === 'aus') zoomSetzen(zoom / 1.25); else if (a === 'original') zoomSetzen(1); else einpassen();
  }); });
  $('bl-zoom-wert').addEventListener('click', function () { zoomSetzen(1); });
  buehne.addEventListener('wheel', function (e) { if (!e.ctrlKey) return; e.preventDefault(); zoomSetzen(zoom * (e.deltaY < 0 ? 1.1 : 1 / 1.1)); }, {passive: false});
  (function () { // Verschieben bei vergrößertem Bild
    var aktiv = false, sx = 0, sy = 0, sl = 0, st = 0;
    buehne.addEventListener('pointerdown', function (e) { if (e.button !== 0) return; aktiv = true; sx = e.clientX; sy = e.clientY; sl = buehne.scrollLeft; st = buehne.scrollTop; buehne.setPointerCapture(e.pointerId); buehne.classList.add('greift'); });
    buehne.addEventListener('pointermove', function (e) { if (!aktiv) return; buehne.scrollLeft = sl - (e.clientX - sx); buehne.scrollTop = st - (e.clientY - sy); });
    ['pointerup', 'pointercancel'].forEach(function (ev) { buehne.addEventListener(ev, function () { aktiv = false; buehne.classList.remove('greift'); }); });
  })();
  $('bl-vorschau-verwenden').addEventListener('click', function () { if (aktuellerPfad) verwenden([aktuellerPfad]); });
  $('bl-vorschau-mehr').addEventListener('click', function () { if (aktuellerPfad) menueZeigen(aktuellerPfad, this); });
  if (window.ResizeObserver) new ResizeObserver(function () { if (!$('bl-vorschau-ansicht').hidden) einpassen(); }).observe(buehne);

  // ---------- Varianten (Entwürfe) ----------
  function variantenZeigen() { variantenRendern(); zeigen('bl-erstellen', 'bl-varianten-ansicht'); }
  function variantenRendern() {
    var liste = galerie.bilder().filter(function (b) { return b.entwurf; }).sort(function (a, b) { return b.mtime.localeCompare(a.mtime) || a.pfad.localeCompare(b.pfad); });
    $('bl-varianten-anzahl').textContent = liste.length ? '(' + liste.length + ')' : '';
    var w = $('bl-varianten');
    if (!liste.length) { w.innerHTML = '<div class="bk-leer">Keine Entwürfe vorhanden.</div>'; return; }
    w.innerHTML = liste.map(function (b) {
      var transparent = /\.(png|webp|gif|svg|avif)$/i.test(b.pfad);
      return '<article class="bk variante" data-pfad="' + esc(b.pfad) + '"><div class="bk-bild">' + (b.breite ? '<span class="bk-rahmen' + (transparent ? ' schach' : '') + '" style="--r:' + (b.breite / b.hoehe).toFixed(4) + '"><img src="/datei/laden?pfad=' + encodeURIComponent(b.pfad) + '" alt="' + esc(b.name) + '" loading="lazy"></span>' : '<img class="bk-frei" src="/datei/laden?pfad=' + encodeURIComponent(b.pfad) + '" alt="">') + '</div>'
        + '<div class="bk-info"><div class="bk-name" title="' + esc(b.pfad) + '">' + esc(b.name) + '</div><div class="bk-meta">' + (b.breite ? b.breite + ' × ' + b.hoehe + ' px · ' : '') + esc(b.groesse) + '</div></div>'
        + '<div class="bl-varianten-aktionen"><button type="button" class="le-link" data-v="gross">Vergrößern</button>' + (schreiben ? '<button type="button" class="knopf klein primaer" data-v="uebernehmen">Übernehmen</button>' : '') + '<button type="button" class="le-link" data-v="bearbeiten">Weiter bearbeiten</button><a class="le-link" href="/datei/laden?pfad=' + encodeURIComponent(b.pfad) + '&download=1">Herunterladen</a>' + (schreiben ? '<button type="button" class="le-link warnung" data-v="verwerfen">Verwerfen</button>' : '') + '</div></article>';
    }).join('');
  }
  $('bl-varianten').addEventListener('click', function (e) {
    var k = e.target.closest('[data-v]'); if (!k) return; var pfad = k.closest('.bk').dataset.pfad;
    if (k.dataset.v === 'gross') gross(pfad);
    else if (k.dataset.v === 'bearbeiten') bearbeitenOeffnen(pfad);
    else if (k.dataset.v === 'uebernehmen') aktion({art: 'uebernehmen', pfad: pfad});
    else if (k.dataset.v === 'verwerfen') frage('Entwurf verwerfen?', '/' + pfad + ' wird gelöscht. Über den Verlauf lässt es sich wiederherstellen.', 'Verwerfen').then(function (ja) { if (ja) aktion({art: 'loeschen', pfad: pfad}); });
  });

  // ---------- Start ----------
  kostenAnzeigen();
  if (startInfo) { bearbeitenRendern(startInfo); vorschauZeigen(startInfo); zeigen('bl-bearbeiten', 'bl-vorschau-ansicht'); }
  if (seite.dataset.lauf) pollen(seite.dataset.lauf, 'erzeugen');
  if (galerie.bilder().some(function (b) { return b.entwurf; })) { var f = $('bl-filter'); if (!f.querySelector('option[value="entwurf"]').textContent.match(/\(/)) f.querySelector('option[value="entwurf"]').textContent = 'Entwürfe (' + galerie.bilder().filter(function (b) { return b.entwurf; }).length + ')'; }
})();
