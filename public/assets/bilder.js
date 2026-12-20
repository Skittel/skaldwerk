// Bilderverwaltung (Stefan, 20.12.2026): Erstellen, Bearbeiten, Galerie, Vorschau, Varianten, Hochladen,
// Übergabe an den KI-Assistenten. Kostenpflichtige Läufe nur auf ausdrücklichen Klick; Fortschritt aus /ki/status.
(function () {
  var seite = document.getElementById('bilder-seite'); if (!seite) return;
  function $(id) { return document.getElementById(id); }
  var darfKi = seite.dataset.darfKi === '1', schreiben = seite.dataset.schreiben === '1';
  var kostenCent = JSON.parse(seite.dataset.kosten || '{}');
  var daten = JSON.parse(($('bl-daten') || {}).textContent || '[]');
  var startInfo = JSON.parse(($('bl-info') || {}).textContent || 'null');
  var sendet = false, aktuellerPfad = null, zoomer = null, aktuelleInfo = null, vergleich = null, ansicht = 'ergebnis', laufendeId = null;
  var kiRecht = seite.dataset.kiRecht === '1', haelt = seite.dataset.haelt === '1', erschoepft = seite.dataset.erschoepft === '1', sperreKnopf = seite.dataset.sperreKnopf || 'Bearbeitung beginnen';
  var IK = {kopie: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>'};
  function ikon(n, g) { return '<svg viewBox="0 0 24 24" width="' + (g || 14) + '" height="' + (g || 14) + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + IK[n] + '</svg>'; }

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
  window.swSpalten(seite, $('bl-griff'), 'sw-bl-b', function () { if (zoomer && !$('bl-vorschau-ansicht').hidden) einpassen(); });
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
    gerendert: function () { navAktualisieren(); var n = galerie.bilder().filter(function (b) { return !b.entwurf; }).length, e = galerie.bilder().length - n; $('bl-anzahl').textContent = '(' + n + (e ? ' · ' + e + ' ' + (e === 1 ? 'Entwurf' : 'Entwürfe') : '') + ')'; }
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
    // Ablegen (§5): die ganze rechte Galeriefläche nimmt Dateien an; Zähler, weil dragenter/dragleave für jedes Kind feuern
    var ablageZiel = $('bl-galerie-ansicht'), ablage = $('bl-ablage'), ablageTiefe = 0;
    function ablageZeigen(e) {
      var n = 0; try { n = Array.prototype.filter.call(e.dataTransfer.items || [], function (it) { return it.kind === 'file'; }).length; } catch (x) { n = 0; }
      $('bl-ablage-text').textContent = n > 1 ? n + ' Bilder zum Hochladen ablegen' : 'Bilder hier ablegen, um sie hochzuladen';
      ablage.hidden = false;
    }
    function ablageWeg() { ablageTiefe = 0; ablage.hidden = true; }
    ablageZiel.addEventListener('dragenter', function (e) { if (!hatDateien(e)) return; e.preventDefault(); ablageTiefe++; ablageZeigen(e); });
    ablageZiel.addEventListener('dragover', function (e) { if (!hatDateien(e)) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
    ablageZiel.addEventListener('dragleave', function (e) { if (!hatDateien(e)) return; ablageTiefe = Math.max(0, ablageTiefe - 1); if (ablageTiefe === 0) ablageWeg(); });
    ablageZiel.addEventListener('drop', function (e) { if (!hatDateien(e)) return; e.preventDefault(); ablageWeg(); var dateien = Array.prototype.slice.call(e.dataTransfer.files); if (dateien.length) hochladen(dateien); });
    document.addEventListener('paste', function (e) {
      var ziel = e.target; if (ziel && (ziel.tagName === 'INPUT' || ziel.tagName === 'TEXTAREA' || ziel.isContentEditable)) return; // normales Einfügen von Text bleibt
      var dateien = []; Array.prototype.forEach.call((e.clipboardData || {}).items || [], function (it) { if (it.kind === 'file' && /^image\//.test(it.type)) { var f = it.getAsFile(); if (f) dateien.push(new File([f], f.name && f.name !== 'image.png' ? f.name : 'zwischenablage-' + new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14) + '.' + (it.type.split('/')[1] || 'png').replace('jpeg', 'jpg'), {type: f.type})); } });
      if (dateien.length) { e.preventDefault(); hochladen(dateien); }
    });
  }
  function hatDateien(e) { return !!(e.dataTransfer && Array.prototype.some.call(e.dataTransfer.types || [], function (t) { return t === 'Files'; })); }
  // Der Browser darf eine daneben abgelegte Datei nie selbst öffnen – auch im Lesemodus
  document.addEventListener('dragover', function (e) { if (hatDateien(e)) e.preventDefault(); });
  document.addEventListener('drop', function (e) { if (hatDateien(e)) e.preventDefault(); });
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
  // Fester Aktionsbereich unten (Stefan, 20.12.2026): dieselbe Schaltfläche dient „Bild erstellen“ und „Mit KI bearbeiten“
  function kostenAnzeigen() {
    if (!$('bl-erstellen').hidden) {
      var n = parseInt(gewaehlt('anzahl') || '1', 10), c = kostenCent[gewaehlt('format') || 'quer'] || 0;
      $('bl-kosten').textContent = n + (n === 1 ? ' Bild' : ' Bilder') + ' · ca. ' + euro(n * c);
      start.setAttribute('form', 'bl-form-erzeugen'); startText('Bild erstellen');
      start.hidden = false; start.disabled = !darfKi || sendet || ta.value.trim().length < 3;
      return;
    }
    var fb = $('bl-form-bearbeiten'), an = $('bl-anweisung');
    if (fb && an) {
      $('bl-kosten').textContent = aktuelleInfo && aktuelleInfo.kosten_cent != null ? '1 Bild · ca. ' + euro(aktuelleInfo.kosten_cent) : '';
      start.setAttribute('form', 'bl-form-bearbeiten'); startText('Mit KI bearbeiten');
      start.hidden = false; start.disabled = !darfKi || sendet || an.value.trim().length < 3;
    } else { $('bl-kosten').textContent = ''; start.hidden = true; }
  }
  function startText(t) { var s = start.querySelector('.bl-start-text'); if (s) s.textContent = t; }
  // Hinweis unter dem Aktionsbereich entsprechend Sperre, Recht und Budget (§11); laufende Aufträge zeigen ihren eigenen Text
  function hinweisStandard() {
    if (laufendeId) return;
    var art = $('bl-erstellen').hidden ? 'Zum Bearbeiten' : 'Zum Erstellen';
    if (!kiRecht) hinweis('Für KI-Aufträge fehlt dieser Sitzung das Recht.');
    else if (seite.dataset.kiAktiv === '1') hinweis('Ein KI-Auftrag wird gerade bearbeitet.');
    else if (!haelt) hinweis(art + ' bitte zuerst „' + sperreKnopf + '“ auswählen.');
    else if (erschoepft) hinweis('Monatslimit erschöpft, Rücksetzung am Monatsersten.');
    else hinweis('');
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

  // Vergrößerte Stil-Vorschau (Stefan, 20.12.2026): nach 500 ms Mouseover 270 × 180 px über bzw. unter der Kachel,
  // nur für Kacheln mit Beispielbild; bei Tastaturfokus sofort. Schließt bei Verlassen, Klick, Scrollen, Escape.
  (function () {
    var karte = null, timer = null;
    function weg() { clearTimeout(timer); timer = null; if (karte) karte.hidden = true; }
    function zeigen(k) {
      var img = k.querySelector('.bl-stil-bild img'); if (!img) return;
      if (!karte) {
        karte = document.createElement('div'); karte.className = 'bl-stil-vorschau'; karte.setAttribute('role', 'tooltip');
        karte.innerHTML = '<img alt="" width="270" height="180"><div class="bl-stil-vorschau-text"><b></b><span></span></div>';
        document.body.appendChild(karte);
      }
      karte.querySelector('img').src = img.currentSrc || img.src;
      karte.querySelector('b').textContent = k.querySelector('.bl-stil-name').textContent;
      karte.querySelector('span').textContent = k.dataset.beschreibung || '';
      karte.hidden = false;
      var r = k.getBoundingClientRect(), kb = karte.offsetWidth, kh = karte.offsetHeight;
      var links = Math.max(8, Math.min(r.left + r.width / 2 - kb / 2, window.innerWidth - kb - 8));
      var oben = r.top - kh - 10; if (oben < 8) oben = r.bottom + 10;
      karte.style.left = links + 'px'; karte.style.top = oben + 'px';
    }
    document.querySelectorAll('.bl-stil').forEach(function (k) {
      if (!k.querySelector('.bl-stil-bild img')) return;
      k.addEventListener('mouseenter', function () { clearTimeout(timer); timer = setTimeout(function () { zeigen(k); }, 500); });
      k.addEventListener('mouseleave', weg);
      var radio = k.querySelector('input'); if (radio) { radio.addEventListener('focus', function () { if (radio.matches(':focus-visible')) zeigen(k); }); radio.addEventListener('blur', weg); }
    });
    document.addEventListener('pointerdown', weg); window.addEventListener('scroll', weg, true); window.addEventListener('resize', weg);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') weg(); });
  })();

  // ---------- Laufender Auftrag ----------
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
        laufendeId = null; sendet = false; seite.dataset.kiAktiv = '0'; hinweisStandard();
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
      if (s.erschoepft) { erschoepft = true; darfKi = false; hinweisStandard(); kostenAnzeigen(); }
    }).catch(function () {});
  }

  // ---------- Ansichten ----------
  function zeigen(links, rechts) {
    ['bl-erstellen', 'bl-bearbeiten'].forEach(function (id) { $(id).hidden = id !== links; });
    ['bl-galerie-ansicht', 'bl-vorschau-ansicht', 'bl-varianten-ansicht'].forEach(function (id) { $(id).hidden = id !== rechts; });
    kostenAnzeigen(); hinweisStandard();
  }
  var galerieScroll = 0;
  function galerieZeigen() { aktuellerPfad = null; aktuelleInfo = null; zeigen('bl-erstellen', 'bl-galerie-ansicht'); history.replaceState(null, '', '/bilder'); $('bl-galerie').scrollTop = galerieScroll; navAktualisieren(); }
  // Navigation in der großen Vorschau (Stefan, 20.12.2026): folgt der sichtbaren Galerie (Suche, Filter, Sortierung)
  function navListe() { return galerie.sichtbar().map(function (b) { return b.pfad; }); }
  function navAktualisieren() {
    var nav = $('bl-nav'); if (!aktuellerPfad || $('bl-vorschau-ansicht').hidden) { nav.hidden = true; return; }
    var l = navListe(), i = l.indexOf(aktuellerPfad);
    nav.hidden = l.length < 2 || i < 0; if (nav.hidden) return;
    $('bl-nav-text').textContent = 'Bild ' + (i + 1) + ' von ' + l.length;
    nav.querySelector('[data-nav="-1"]').disabled = i === 0; nav.querySelector('[data-nav="1"]').disabled = i === l.length - 1;
  }
  function navWechseln(richtung) {
    var l = navListe(), i = l.indexOf(aktuellerPfad); if (i < 0) return; var ziel = l[i + richtung]; if (!ziel) return;
    var an = $('bl-anweisung');
    var weiter = an && an.value.trim() ? frage('Anweisung verwerfen?', 'Ihre Bearbeitungsanweisung gilt nur für das aktuelle Bild und geht beim Wechsel verloren.', 'Trotzdem wechseln') : Promise.resolve(true);
    weiter.then(function (ja) { if (ja) bearbeitenOeffnen(ziel); });
  }
  $('bl-nav').addEventListener('click', function (e) { var k = e.target.closest('[data-nav]'); if (k && !k.disabled) navWechseln(parseInt(k.dataset.nav, 10)); });
  document.addEventListener('keydown', function (e) {
    if ($('bl-vorschau-ansicht').hidden || document.querySelector('dialog[open]')) return;
    var t = e.target;
    if (t && t !== document.body && t !== document.documentElement && t.closest('input, textarea, select, button, a, [contenteditable], [role="slider"], [tabindex]:not([tabindex="-1"])')) return;
    if (e.key === 'ArrowLeft') { navWechseln(-1); e.preventDefault(); }
    else if (e.key === 'ArrowRight') { navWechseln(1); e.preventDefault(); }
    else if (e.key === 'Escape') {
      if (!menue.hidden) return; // Menü schließt sich selbst
      if (ansicht !== 'ergebnis') { ansichtSetzen('ergebnis'); e.preventDefault(); return; } // Vergleichsansicht hat Vorrang
      galerieZeigen(); e.preventDefault();
    }
  }, true);
  $('bl-zurueck').addEventListener('click', galerieZeigen);
  $('bl-varianten-zurueck').addEventListener('click', galerieZeigen);

  // ---------- Bearbeiten ----------
  function bearbeitenOeffnen(pfad, behalteText) {
    var alterText = behalteText && $('bl-anweisung') ? $('bl-anweisung').value : '';
    fetch('/bilder/info?pfad=' + encodeURIComponent(pfad), {cache: 'no-store'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (info) {
      if (!info) { meldung('Das Bild wurde nicht gefunden.', false); listeLaden(); return; }
      if (!$('bl-galerie-ansicht').hidden) galerieScroll = $('bl-galerie').scrollTop;
      bearbeitenRendern(info); if (alterText && $('bl-anweisung')) $('bl-anweisung').value = alterText;
      vorschauZeigen(info); zeigen('bl-bearbeiten', 'bl-vorschau-ansicht'); history.replaceState(null, '', '/bilder?bild=' + encodeURIComponent(pfad)); navAktualisieren();
    });
  }
  // Schnellaktionen (§7): nur, was das Bearbeitungsmodell leisten kann – gleiche Abmessungen, kein transparenter Hintergrund.
  // „…“ am Ende markiert eine Stelle, die der Nutzer ergänzt; sie wird nach dem Einfügen markiert.
  var SCHNELL = [
    ['Weißer Hintergrund', 'Ersetze den Hintergrund durch eine gleichmäßige, rein weiße Fläche und erhalte das Hauptmotiv möglichst unverändert.', 'Ersetzt den Hintergrund durch eine weiße Fläche. Das Bild erhält keine Transparenz.'],
    ['Hintergrund ändern', 'Ersetze den bisherigen Hintergrund durch …', 'Nach dem Einfügen beschreiben Sie den neuen Hintergrund'],
    ['Aufhellen', 'Helle das Bild auf und erhalte natürliche Farben und Kontraste.', null],
    ['Farben anpassen', 'Passe die Farben des Bildes wie folgt an: …', 'Nach dem Einfügen beschreiben Sie die gewünschten Farben'],
    ['Objekt entfernen', 'Entferne folgendes Objekt aus dem Bild und ergänze den Hintergrund passend: …', 'Nach dem Einfügen benennen Sie das Objekt'],
    ['Schärfen', 'Verbessere die wahrgenommene Schärfe und Detailzeichnung des Bildes.', null],
    ['Schwarz-Weiß', 'Erstelle eine kontrastreiche Schwarz-Weiß-Version des Bildes.', null]
  ];
  function dateiEintrag(p) {
    var html = /\.(html?|shtml)$/i.test(p);
    return '<a href="' + (html ? '/vorschau?pfad=' + encodeURIComponent(p) : '/dateien?datei=' + encodeURIComponent(p)) + '"' + (html ? ' target="skaldwerk-vorschau"' : '') + ' data-tipp="' + (html ? 'Seite in der Website-Vorschau öffnen' : 'Datei im Editor öffnen') + '">/' + esc(p) + '</a>'
      + '<button type="button" class="ikon kopieren klein" data-kopieren="/' + esc(p) + '" data-tipp="Pfad kopieren" aria-label="Pfad kopieren">' + ikon('kopie', 12) + '</button>';
  }
  // Verwendungsstellen (§4): ein Treffer direkt, mehrere als aufklappbare Liste; Status-Punkt wie in der Galerie
  function verwendungHtml(verw) {
    var d = verw.dateien || [], st = {verwendet: 'ok', keine: 'neutral', entwurf: 'entwurf', unklar: 'neutral'}[verw.status] || 'neutral';
    var punkt = '<span class="bl-punkt ' + st + '" aria-hidden="true"></span>';
    if (verw.status === 'entwurf') return '<div class="bl-verwendung">' + punkt + 'Entwurf, noch nicht übernommen</div>';
    if ((verw.status === 'verwendet' || verw.status === 'unklar') && d.length) {
      var vor = verw.status === 'unklar' ? 'Vermutlich verwendet in ' : 'Verwendet in ';
      var nach = verw.status === 'unklar' ? '<p class="bl-hilfe">Es gibt gleichnamige Dateien – die Zuordnung ist nicht eindeutig.</p>' : '';
      if (d.length === 1) return '<div class="bl-verwendung">' + punkt + vor + dateiEintrag(d[0]) + '</div>' + nach;
      return '<details class="bl-verwendung bl-verw-liste"><summary>' + punkt + vor + '<b>' + d.length + ' Dateien</b></summary><ul>' + d.map(function (p) { return '<li>' + dateiEintrag(p) + '</li>'; }).join('') + '</ul></details>' + nach;
    }
    return '<div class="bl-verwendung">' + punkt + 'Keine Verwendung gefunden <span class="bl-info-i" data-tipp="Kein Verweis in HTML, CSS oder JS gefunden – das ist keine Garantie für gefahrloses Löschen">i</span></div>';
  }
  function ersetzenHinweis(verw) {
    var d = verw.dateien || [], genutzt = verw.status === 'verwendet' || verw.status === 'unklar';
    if (genutzt && d.length > 1) return 'Dieses Bild wird aktuell in ' + d.length + ' Dateien verwendet. Die Änderung wirkt sich auf alle Verwendungsstellen aus.';
    if (genutzt && d.length === 1) return 'Dieses Bild wird aktuell in /' + esc(d[0]) + ' verwendet. Die Änderung wirkt sich dort unmittelbar aus.';
    return 'Für dieses Bild wurde keine Verwendung gefunden. Das bisherige Bild wird trotzdem überschrieben; über den Verlauf bleibt es wiederherstellbar.';
  }
  function bearbeitenRendern(info) {
    aktuellerPfad = info.pfad; aktuelleInfo = info;
    var b = info.begleit || {}, svgDatei = info.format === 'SVG';
    var herk = {ki: 'KI-generiert', ki_bearbeitet: 'KI-bearbeitet', hochgeladen: 'Hochgeladen'}[info.herkunft] || '';
    var zeit = b.zeit || info.mtime; var zeitText = zeit ? new Date(zeit).toLocaleString('de-DE', {dateStyle: 'medium', timeStyle: 'short'}) + ' Uhr' : '–';
    var verw = info.verwendung || {status: 'unklar', dateien: []};
    // Kompakter Infobereich (§3): Name fett, darunter Maße · Größe · Format · Herkunft, dann die Verwendung
    var meta = [];
    if (info.breite) meta.push(info.breite + ' × ' + info.hoehe + ' px');
    meta.push(esc(info.groesse)); meta.push(esc(info.format));
    if (herk) meta.push('<span class="bl-herkunft">' + (info.herkunft === 'hochgeladen' ? galerie.svg('hochladen', 12) : galerie.svg('sparkles', 12)) + ' ' + herk + '</span>');
    var h = '<div class="bl-kopfinfo"><div class="bl-kopfname" title="/' + esc(info.pfad) + '">' + esc(info.name) + '</div>'
      + '<div class="bl-kopfmeta">' + meta.map(function (m) { return '<span>' + m + '</span>'; }).join('') + '</div>' + verwendungHtml(verw) + '</div>';
    if (info.entwurf && schreiben) h += '<div class="bl-entwurf-hinweis">Dieses Bild ist ein Entwurf. <button type="button" class="knopf klein primaer" data-entwurf-uebernehmen>In die Galerie übernehmen</button></div>';
    if (svgDatei) {
      h += '<p class="bl-hilfe">SVG-Grafiken lassen sich nicht mit KI bearbeiten oder umrechnen. Sie können sie herunterladen, ersetzen oder im Editor bearbeiten.</p>';
    } else {
      h += '<form id="bl-form-bearbeiten" autocomplete="off"><input type="hidden" name="pfad" value="' + esc(info.pfad) + '">'
        + '<label class="bl-label" for="bl-anweisung">Was möchten Sie an diesem Bild ändern?</label>'
        + '<div class="ki-feld"><textarea id="bl-anweisung" name="anweisung" class="bl-textarea" rows="3" maxlength="4000" placeholder="Beschreiben Sie beispielsweise, welche Farben, Gegenstände oder Details verändert werden sollen …"' + (darfKi ? '' : ' disabled') + '></textarea>'
        + '<button type="button" class="ikon ki-gross" id="bl-gross-bearbeiten" data-tipp="Eingabefeld vergrößern" aria-label="Eingabefeld vergrößern">' + galerie.svg('gross', 16) + '</button></div>'
        + '<div class="bl-vorschlaege">' + SCHNELL.map(function (s) { return '<button type="button" data-vorschlag="' + esc(s[1]) + '"' + (s[2] ? ' data-tipp="' + esc(s[2]) + '"' : '') + '>' + esc(s[0]) + '</button>'; }).join('') + '</div>'
        + '<div class="bl-label">Ergebnis speichern</div>'
        + '<label class="bl-wahl"><input type="radio" name="ersetzen" value="0" checked><span><b>Als neues Bild speichern</b><small>Das Original bleibt unverändert erhalten.</small></span></label>'
        + '<label class="bl-wahl"><input type="radio" name="ersetzen" value="1"><span><b>Bestehendes Bild ersetzen</b><small>Das bisherige Bild wird an allen Stellen ersetzt, an denen es verwendet wird.</small></span></label>'
        + '<p class="bl-warnung bl-ersetzen-hinweis" hidden>' + ersetzenHinweis(verw) + '</p>'
        + '</form>';
      h += '<details class="bl-klapp"><summary>Größe und Format ändern</summary><form id="bl-form-ableiten" autocomplete="off"><input type="hidden" name="pfad" value="' + esc(info.pfad) + '">'
        + '<p class="bl-hilfe">Aktuelle Größe: ' + (info.breite ? info.breite + ' × ' + info.hoehe + ' px' : 'unbekannt') + '. Diese Umrechnung ist kostenlos und legt eine neue Datei an.</p>'
        + '<div class="bl-zeile"><label>Breite <input type="number" name="breite" min="16" max="4096" step="1" value="' + (info.breite ? Math.min(info.breite, 960) : 960) + '" class="bl-zahl"> px</label><span class="mut" id="bl-ableiten-hoehe"></span>'
        + '<label>Format <select name="endung" class="bl-select"><option value="webp">WebP</option><option value="jpg">JPG</option><option value="png">PNG</option></select></label>'
        + '<button class="knopf klein" type="submit"' + (schreiben ? '' : ' disabled') + '>Größenvariante erstellen</button></div></form></details>';
    }
    var tech = '<dl class="bl-dl klein"><dt>Dateipfad</dt><dd><code>/' + esc(info.pfad) + '</code> <button type="button" class="ikon kopieren klein" data-kopieren="/' + esc(info.pfad) + '" data-tipp="Pfad kopieren" aria-label="Pfad kopieren">' + ikon('kopie', 12) + '</button></dd>'
      + '<dt>Erstellt</dt><dd>' + esc(zeitText) + '</dd>'
      + '<dt>Herkunft</dt><dd>' + (herk || 'keine Angabe') + '</dd>';
    if (b.modell) tech += '<dt>KI-Modell</dt><dd>' + esc(b.modell) + '</dd>';
    if (b.prompt) tech += '<dt>Bildbeschreibung</dt><dd>' + esc(b.prompt) + '</dd>';
    if (b.anweisung) tech += '<dt>Anweisung</dt><dd>' + esc(b.anweisung) + '</dd>';
    if (b.stil) tech += '<dt>Bildstil</dt><dd>' + esc(b.stil) + '</dd>';
    if (b.stilvorgabe || b.stilprofil) tech += '<dt>Stilvorgabe</dt><dd>' + esc(b.stilvorgabe || b.stilprofil) + '</dd>';
    if (b.quelle) tech += '<dt>Quelldatei</dt><dd>/' + esc(b.quelle) + (info.vergleich ? '' : ' <span class="mut">(nicht mehr vorhanden oder identisch)</span>') + '</dd>';
    if (b.quelle_kopie) tech += '<dt>Kopie von</dt><dd>/' + esc(b.quelle_kopie) + '</dd>';
    if (b.lauf) tech += '<dt>Auftragskennung</dt><dd><code>' + esc(b.lauf) + '</code></dd>';
    Object.keys(b).forEach(function (k) { if (['modell', 'prompt', 'anweisung', 'stil', 'stilvorgabe', 'stilprofil', 'quelle', 'quelle_kopie', 'lauf', 'zeit', 'breite', 'hoehe', 'bytes', 'format'].indexOf(k) === -1) tech += '<dt>' + esc(k) + '</dt><dd>' + esc(typeof b[k] === 'object' ? JSON.stringify(b[k]) : b[k]) + '</dd>'; });
    tech += '</dl>';
    h += '<details class="bl-klapp"><summary>Technische Informationen</summary>' + tech + '</details>';
    var inhalt = $('bl-bearbeiten-inhalt'); inhalt.innerHTML = h; inhalt.scrollTop = 0;
    // Handler
    var fb = $('bl-form-bearbeiten');
    if (fb) {
      var an = $('bl-anweisung');
      var hoeheAn = function () { an.style.height = 'auto'; an.style.height = Math.min(Math.max(140, an.scrollHeight + 2), Math.floor(document.querySelector('.ki-links').clientHeight * (seite.classList.contains('ki-gross-feld') ? 0.6 : 0.35))) + 'px'; };
      an.addEventListener('input', function () { hoeheAn(); kostenAnzeigen(); }); hoeheAn();
      $('bl-gross-bearbeiten').addEventListener('click', function () { seite.classList.toggle('ki-gross-feld'); hoeheAn(); hoehe(); an.focus(); });
      an.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); if (!start.disabled) fb.requestSubmit(); } });
      fb.querySelectorAll('[data-vorschlag]').forEach(function (v) { v.addEventListener('click', function () {
        var t = v.dataset.vorschlag, alt = an.value.replace(/\s+$/, '');
        an.value = (alt ? alt + '\n' : '') + t; kostenAnzeigen(); an.focus();
        if (/…$/.test(t)) an.setSelectionRange(an.value.length - 1, an.value.length); else an.setSelectionRange(an.value.length, an.value.length);
      }); });
      fb.querySelectorAll('input[name="ersetzen"]').forEach(function (r) { r.addEventListener('change', function () { fb.querySelector('.bl-ersetzen-hinweis').hidden = fb.querySelector('input[name="ersetzen"]:checked').value !== '1'; }); });
      fb.addEventListener('submit', function (e) {
        e.preventDefault(); if (start.disabled) return;
        var fd = new FormData(fb);
        var weiter = fd.get('ersetzen') === '1' ? frage('Bild ersetzen?', 'Das bearbeitete Bild ersetzt /' + info.pfad + '. ' + ersetzenHinweis(verw).replace(/<[^>]+>/g, '') + ' Das Original bleibt über den Verlauf wiederherstellbar.', 'Ersetzen') : Promise.resolve(true);
        weiter.then(function (ja) {
          if (!ja) return; sendet = true; kostenAnzeigen(); meldung('');
          senden('/bilder/bearbeiten', fd).then(function (d) {
            if (!d.ok || !d.lauf) { sendet = false; kostenAnzeigen(); meldung(d.meldung || 'Der Auftrag konnte nicht gestartet werden.', false); return; }
            pollen(d.lauf, 'bearbeiten');
          }).catch(function () { sendet = false; kostenAnzeigen(); meldung('Übertragung fehlgeschlagen – Ihre Eingabe bleibt erhalten.', false); });
        });
      });
      var fa = $('bl-form-ableiten'), br = fa.querySelector('[name="breite"]'), hz = $('bl-ableiten-hoehe');
      var hoeheZeigen = function () { var w = parseInt(br.value, 10); hz.textContent = info.breite && w > 0 ? '→ ' + Math.round(w * info.hoehe / info.breite) + ' px hoch' : ''; };
      br.addEventListener('input', hoeheZeigen); hoeheZeigen();
      fa.addEventListener('submit', function (e) {
        e.preventDefault(); var k = fa.querySelector('button[type="submit"]'); k.disabled = true;
        senden('/bilder/ableiten', new FormData(fa)).then(function (d) { k.disabled = false; meldung(d.meldung, d.ok); if (d.ok) listeLaden(); }).catch(function () { k.disabled = false; meldung('Umrechnung fehlgeschlagen.', false); });
      });
    }
    inhalt.querySelectorAll('[data-kopieren]').forEach(function (k) { k.addEventListener('click', function () { navigator.clipboard.writeText(k.dataset.kopieren).then(function () { meldung('Pfad kopiert.', true); }); }); });
    var eu = inhalt.querySelector('[data-entwurf-uebernehmen]'); if (eu) eu.addEventListener('click', function () { aktion({art: 'uebernehmen', pfad: info.pfad}).then(function (d) { if (d && d.ok) bearbeitenOeffnen(d.pfad); }); });
    kostenAnzeigen();
  }

  // ---------- Große Vorschau (bildzoom.js) mit Vorher-Nachher-Vergleich (§9) ----------
  var bild = $('bl-vorschau-bild'), buehne = $('bl-buehne'), leinwand = $('bl-leinwand'), vergleichBox = $('bl-vergleich'), nebenBox = $('bl-nebenbild');
  zoomer = window.swBildZoom(buehne, bild, $('bl-vorschau-ansicht'), {speicher: 'sw-bl-zoom', nachSetzen: function (z) {
    // Nebeneinander-Darstellung: zweites Bild mit demselben Zoomfaktor
    if (!nebenBox.hidden && vergleich && vergleich.breite) { $('bl-neben-bild').style.width = Math.round(vergleich.breite * z) + 'px'; $('bl-neben-bild').style.height = Math.round(vergleich.hoehe * z) + 'px'; }
  }});
  function einpassen() { zoomer.einpassen(); }
  var ladeMarke = Date.now();
  function bildUrl(p) { return '/datei/laden?pfad=' + encodeURIComponent(p) + '&t=' + ladeMarke; }
  function vorschauZeigen(info) {
    aktuelleInfo = info; ladeMarke = Date.now();
    $('bl-vorschau-name').textContent = '/' + info.pfad;
    $('bl-download').href = '/datei/laden?pfad=' + encodeURIComponent(info.pfad) + '&download=1';
    var transparent = /\.(png|webp|gif|svg|avif)$/i.test(info.pfad);
    [bild, $('bl-vergleich-bild'), $('bl-neben-bild')].forEach(function (b) { b.classList.toggle('schach', transparent); });
    vergleich = info.vergleich && info.vergleich.pfad ? info.vergleich : null;
    $('bl-ansichten').hidden = !vergleich;
    if (vergleich) {
      var bez = vergleich.unveraendert ? 'Original' : 'Quelldatei';
      $('bl-ansicht-original').textContent = bez;
      $('bl-ansicht-original').dataset.tipp = vergleich.unveraendert ? 'Quelldatei /' + vergleich.pfad + ' – seit der Bearbeitung unverändert' : 'Quelldatei /' + vergleich.pfad + ' – wurde nach der Bearbeitung möglicherweise verändert, keine historische Version verfügbar';
      $('bl-vergleich-label-links').textContent = bez; $('bl-neben-label').textContent = bez;
    }
    ansichtSetzen('ergebnis');
  }
  function ansichtSetzen(art) {
    ansicht = vergleich ? art : 'ergebnis';
    $('bl-ansichten').querySelectorAll('button').forEach(function (k) { k.classList.toggle('aktiv', k.dataset.ansicht === ansicht); });
    vergleichBox.hidden = true; nebenBox.hidden = true; leinwand.classList.remove('nebeneinander');
    var info = aktuelleInfo; if (!info) return;
    if (ansicht === 'original') { zoomer.laden(bildUrl(vergleich.pfad), vergleich.breite || 0, vergleich.hoehe || 0); return; }
    zoomer.laden(bildUrl(info.pfad), info.breite || 0, info.hoehe || 0);
    if (ansicht === 'vergleich') {
      var gleich = info.breite && info.hoehe && vergleich.breite && vergleich.hoehe && Math.abs(info.breite / info.hoehe - vergleich.breite / vergleich.hoehe) < 0.01;
      if (gleich) { $('bl-vergleich-bild').src = bildUrl(vergleich.pfad); vergleichBox.hidden = false; reglerSetzen(50); }
      else { $('bl-neben-bild').src = bildUrl(vergleich.pfad); nebenBox.hidden = false; leinwand.classList.add('nebeneinander'); zoomer.setzen(zoomer.zoom()); }
    }
  }
  $('bl-ansichten').addEventListener('click', function (e) { var k = e.target.closest('[data-ansicht]'); if (k) ansichtSetzen(k.dataset.ansicht); });
  // Trennregler: Maus/Stift über die ganze Vergleichsfläche, Tastatur über den Griff
  var griff = $('bl-vergleich-griff'), reglerPos = 50, ziehtRegler = false;
  function reglerSetzen(p) { reglerPos = Math.max(0, Math.min(100, p)); vergleichBox.style.setProperty('--p', reglerPos + '%'); griff.setAttribute('aria-valuenow', String(Math.round(reglerPos))); }
  function reglerAusEreignis(e) { var r = vergleichBox.getBoundingClientRect(); if (r.width) reglerSetzen((e.clientX - r.left) / r.width * 100); }
  vergleichBox.addEventListener('pointerdown', function (e) { if (e.button !== 0) return; e.stopPropagation(); e.preventDefault(); ziehtRegler = true; griff.setPointerCapture(e.pointerId); reglerAusEreignis(e); griff.focus(); });
  griff.addEventListener('pointermove', function (e) { if (ziehtRegler) reglerAusEreignis(e); });
  ['pointerup', 'pointercancel'].forEach(function (ev) { griff.addEventListener(ev, function () { ziehtRegler = false; }); });
  griff.addEventListener('keydown', function (e) {
    var s = e.shiftKey ? 10 : 2;
    if (e.key === 'ArrowLeft') reglerSetzen(reglerPos - s); else if (e.key === 'ArrowRight') reglerSetzen(reglerPos + s); else if (e.key === 'Home') reglerSetzen(0); else if (e.key === 'End') reglerSetzen(100); else return;
    e.preventDefault();
  });
  $('bl-vollbild').addEventListener('click', function () { if (aktuellerPfad) gross(ansicht === 'original' && vergleich ? vergleich.pfad : aktuellerPfad); });
  $('bl-vorschau-verwenden').addEventListener('click', function () { if (aktuellerPfad) verwenden([aktuellerPfad]); });
  $('bl-vorschau-mehr').addEventListener('click', function () { if (aktuellerPfad) menueZeigen(aktuellerPfad, this); });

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
  kostenAnzeigen(); hinweisStandard();
  if (startInfo) { bearbeitenRendern(startInfo); vorschauZeigen(startInfo); zeigen('bl-bearbeiten', 'bl-vorschau-ansicht'); navAktualisieren(); }
  if (seite.dataset.lauf) pollen(seite.dataset.lauf, 'erzeugen');
  if (galerie.bilder().some(function (b) { return b.entwurf; })) { var f = $('bl-filter'); if (!f.querySelector('option[value="entwurf"]').textContent.match(/\(/)) f.querySelector('option[value="entwurf"]').textContent = 'Entwürfe (' + galerie.bilder().filter(function (b) { return b.entwurf; }).length + ')'; }
})();
