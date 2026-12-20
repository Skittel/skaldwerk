// KI-Assistent als wiederverwendbare Komponente (Stefan, 20.12.2026; Editor-Umbau §18–§21): Auftragsverlauf, Eingabe,
// Betriebsart Bearbeiten | Fragen, Kontextauswahl, Bildreferenzen, Start per fetch, Poller, Nachladen.
// Verwendung: window.swKiAssistent(wurzel, optionen) – wurzel ist das <section id="ki-assistent"> aus editor/_ki_assistent.php.
// optionen (alle optional, vom Editor gesetzt):
//   kontext()            → {datei, sha, auswahl:{datei,von,bis,gen,zeichen}|null, offene:[{pfad,sha}]} – aktueller Editorzustand
//   pruefeAuswahl(a)     → true, wenn die Markierung noch zum Dokument passt
//   vorStart(modus)      → Promise<bool>: ungespeicherte Dateien klären; false bricht ab
//   gestartet(lauf, modus), fertig(status, modus) – Rückrufe für den Editor (Sperre, Baum, Tabs, Vorschau)
//   dateiliste()         → Promise<[{pfad,name}]> für die Dateiauswahl (sonst GET /datei/baum)
window.swKiAssistent = function (wurzel, opt) {
  opt = opt || {};
  const $ = id => wurzel.querySelector('#' + id);
  const D = wurzel.dataset;
  const verlauf = $('ki-verlauf'), liste = $('ki-liste'), form = $('ki-form'), ta = $('ki-prompt'), start = $('ki-start'), startText = $('ki-start-text'), fehler = $('ki-fehler'), hinweis = $('ki-hinweis');
  const modusFeld = $('ki-modus-feld'), kontextFeld = $('ki-kontext-feld'), chips = $('ki-kontext-chips'), kxHinweis = $('ki-kontext-hinweis');
  const imEditor = typeof opt.kontext === 'function';
  let sendet = false; // true, solange ein Start übertragen wird oder ein Auftrag läuft
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const name = p => p.split('/').pop();

  // ---- Betriebsart und Rechte: Bearbeiten braucht die Sperre, Fragen nicht (§19) ----
  let modus = 'bearbeiten';
  const darf = m => D.recht === '1' && D.kiAktiv !== '1' && D.erschoepft !== '1' && (m === 'fragen' || D.haelt === '1');
  const hinweisText = () => {
    if (D.recht !== '1') return 'Für KI-Aufträge fehlt dieser Sitzung das Recht.';
    if (D.kiAktiv === '1') return 'Ein Auftrag wird gerade bearbeitet.';
    if (D.erschoepft === '1') return 'Monatslimit erschöpft, Rücksetzung am Monatsersten.';
    if (D.haelt !== '1' && modus === 'bearbeiten') return 'Zum Bearbeiten bitte zuerst „' + D.uebernehmen + '“ auswählen – Fragen sind auch so möglich.';
    return '';
  };
  const modusSetzen = m => {
    modus = m === 'fragen' ? 'fragen' : 'bearbeiten';
    modusFeld.value = modus;
    wurzel.querySelectorAll('#ki-modus [data-modus]').forEach(b => { const an = b.dataset.modus === modus; b.classList.toggle('aktiv', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
    wurzel.classList.toggle('modus-fragen', modus === 'fragen');
    startText.textContent = modus === 'fragen' ? 'Frage stellen' : 'Auftrag starten';
    const fh = $('ki-fragen-hinweis'); if (fh) fh.hidden = modus !== 'fragen';
    const erlaubt = darf(modus);
    ta.disabled = !erlaubt;
    const bk = $('ki-bilder-knopf'); if (bk) bk.disabled = !erlaubt;
    const st = form.querySelector('select[name=stufe]'); if (st) st.disabled = !erlaubt;
    hinweis.textContent = hinweisText();
    refs.platzhalter(); kontextZeichnen(); eingabe();
  };
  wurzel.querySelectorAll('#ki-modus [data-modus]').forEach(b => b.addEventListener('click', () => { modusSetzen(b.dataset.modus); ta.focus(); }));

  // ---- Kontext (§20): getrennt vom Auftragstext; im Editor folgt „Aktuelle Datei“ dem Tab, solange nichts getippt ist ----
  let kx = {art: 'projekt', dateien: []}, fest = false, kxGewaehlt = false; // kxGewaehlt: die Person hat den Kontext selbst gewählt – dann folgt er nicht mehr dem Standard
  const quelle = () => (imEditor ? opt.kontext() : null) || {datei: null, sha: null, auswahl: null, offene: []};
  const kontextSetzen = (art, extra) => {
    const q = quelle();
    if (art === 'datei') { if (!q.datei) { kxMeldung('Keine Textdatei geöffnet – der Kontext bleibt unverändert.'); return false; } kx = {art: 'datei', dateien: [q.datei]}; }
    else if (art === 'auswahl') { if (!q.auswahl) { kxMeldung('Bitte zuerst Quellcode markieren.'); return false; } kx = {art: 'auswahl', datei: q.auswahl.datei, von: q.auswahl.von, bis: q.auswahl.bis, gen: q.auswahl.gen, dateien: [q.auswahl.datei]}; }
    else if (art === 'offene') { const o = (q.offene || []).map(x => x.pfad); if (!o.length) { kxMeldung('Keine Textdateien geöffnet.'); return false; } kx = {art: 'offene', dateien: o}; }
    else if (art === 'dateien') { const d = (extra && extra.dateien) || []; if (!d.length) { kontextDialog(); return false; } kx = {art: 'dateien', dateien: d.slice(0, 50)}; }
    else kx = {art: 'projekt', dateien: []};
    fest = ta.value.trim() !== '' && (kx.art === 'datei' || kx.art === 'offene');
    kxMeldung(''); kontextZeichnen(); return true;
  };
  const kxMeldung = t => { kxHinweis.hidden = !t; kxHinweis.textContent = t || ''; };
  // Dynamische Kontexte dem Editor nachführen (Tabwechsel, Markierung) – nicht, wenn schon ein Auftrag formuliert ist
  const kontextAktualisieren = () => {
    if (!imEditor) return;
    const q = quelle();
    if (!fest) {
      if (kx.art === 'datei' || (kx.art === 'projekt' && !kxGewaehlt && D.standardKontext === 'datei')) { kx = q.datei ? {art: 'datei', dateien: [q.datei]} : {art: 'projekt', dateien: []}; }
      if (kx.art === 'offene') { const o = (q.offene || []).map(x => x.pfad); if (o.length) kx.dateien = o; else kx = {art: 'projekt', dateien: []}; }
    }
    kontextZeichnen();
  };
  const auswahlGueltig = () => kx.art !== 'auswahl' || (opt.pruefeAuswahl ? opt.pruefeAuswahl(kx) : true);
  const kontextZeichnen = () => {
    const q = imEditor ? quelle() : null;
    let html = '';
    const chip = (text, titel, aktion, klasse) => '<span class="ki-chip' + (klasse ? ' ' + klasse : '') + '" title="' + esc(titel || '') + '">' + esc(text) + (aktion ? '<button type="button" class="ki-chip-weg" data-weg="' + esc(aktion) + '" aria-label="' + esc(text) + ' aus dem Kontext entfernen">×</button>' : '') + '</span>';
    if (kx.art === 'projekt') html = chip('Gesamtes Projekt', 'Die KI darf alle Dateien der Website lesen und ändern', null, 'ganz');
    else if (kx.art === 'auswahl') html = chip(kx.datei + ' · Zeile ' + kx.von + '–' + kx.bis, auswahlGueltig() ? 'Nur dieser Bereich darf geändert werden' : 'Markierung veraltet: die Datei wurde seitdem geändert – bitte neu markieren', 'auswahl', auswahlGueltig() ? '' : 'veraltet');
    else {
      const ds = kx.dateien, max = 4;
      html = ds.slice(0, ds.length > max ? max - 1 : max).map(p => chip(name(p), '/' + p, p)).join('');
      if (ds.length > max) html += '<button type="button" class="ki-chip mehr" data-mehr aria-label="Alle Kontextdateien anzeigen">+' + (ds.length - (max - 1)) + ' weitere</button>';
      if (kx.art === 'datei' && fest && q && q.datei && q.datei !== ds[0]) html += '<button type="button" class="ki-chip aktion" data-aktualisieren title="Der Kontext ist festgehalten, weil schon ein Auftrag formuliert ist">↻ ' + esc(name(q.datei)) + ' übernehmen</button>';
      if (kx.art === 'offene' && fest) html += '<span class="ki-chip still" title="Der Kontext ist festgehalten, weil schon ein Auftrag formuliert ist">festgehalten</span>';
    }
    chips.innerHTML = html;
    // Menü: nur im Editor gibt es Datei, Markierung und geöffnete Dateien; Einträge ohne Grundlage sind deaktiviert
    wurzel.querySelectorAll('#ki-kontext-menue [data-kontext]').forEach(b => {
      if (b.hasAttribute('data-nur-editor')) b.hidden = !imEditor;
      b.classList.toggle('aktiv', b.dataset.kontext === kx.art);
      if (!q) return;
      if (b.dataset.kontext === 'datei') b.disabled = !q.datei;
      if (b.dataset.kontext === 'auswahl') b.disabled = !q.auswahl;
      if (b.dataset.kontext === 'offene') b.disabled = !(q.offene && q.offene.length);
    });
    kontextFeld.value = kontextJson();
  };
  const kontextJson = () => {
    if (kx.art === 'projekt') return '';
    const q = quelle();
    if (kx.art === 'auswahl') { const t = (q.offene || []).find(x => x.pfad === kx.datei); return JSON.stringify({art: 'auswahl', datei: kx.datei, von: kx.von, bis: kx.bis, sha256: t && t.sha ? t.sha : ''}); }
    const shas = {}; (q.offene || []).forEach(x => { if (x.sha && kx.dateien.indexOf(x.pfad) !== -1) shas[x.pfad] = x.sha; });
    return JSON.stringify({art: kx.art, dateien: kx.dateien, sha256: shas});
  };
  chips.addEventListener('click', e => {
    const weg = e.target.closest('[data-weg]');
    if (weg) {
      kxGewaehlt = true;
      const w = weg.dataset.weg;
      if (kx.art === 'auswahl') { kontextSetzen(quelle().datei ? 'datei' : 'projekt'); }
      else { kx.dateien = kx.dateien.filter(p => p !== w); if (kx.art === 'offene') kx.art = 'dateien'; if (kx.art === 'datei' || !kx.dateien.length) kx = {art: 'projekt', dateien: []}; fest = true; kontextZeichnen(); }
      return;
    }
    if (e.target.closest('[data-aktualisieren]')) { fest = false; kontextAktualisieren(); fest = ta.value.trim() !== ''; return; }
    if (e.target.closest('[data-mehr]')) kontextDialog(kx.dateien);
  });
  // Auswahlmenü
  const kxKnopf = $('ki-kontext-knopf'), kxMenue = $('ki-kontext-menue');
  const menueZu = () => { kxMenue.hidden = true; kxKnopf.setAttribute('aria-expanded', 'false'); };
  kxKnopf.addEventListener('click', () => { const auf = kxMenue.hidden; kontextZeichnen(); kxMenue.hidden = !auf; kxKnopf.setAttribute('aria-expanded', auf ? 'true' : 'false'); });
  document.addEventListener('pointerdown', e => { if (!kxMenue.hidden && !e.target.closest('.ki-kontext-wahl')) menueZu(); });
  kxMenue.addEventListener('click', e => { const b = e.target.closest('[data-kontext]'); if (!b || b.disabled) return; menueZu(); kxGewaehlt = true; if (b.dataset.kontext === 'dateien') kontextDialog(kx.art === 'projekt' ? [] : kx.dateien); else kontextSetzen(b.dataset.kontext); });
  wurzel.addEventListener('keydown', e => { if (e.key === 'Escape' && !kxMenue.hidden) { menueZu(); e.stopPropagation(); } });
  // Dateiauswahl-Dialog
  const kxDialog = $('dialog-kontext'), kxListe = $('dialog-kontext-liste'), kxSuche = $('dialog-kontext-suche'), kxText = $('dialog-kontext-text');
  let dateiCache = null, gewaehlt = new Set();
  const dateiliste = async () => {
    if (opt.dateiliste) return opt.dateiliste();
    if (dateiCache) return dateiCache;
    const d = await fetch('/datei/baum', {headers: {'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store'}).then(r => r.json()).catch(() => null);
    const flach = []; const gehen = k => k.forEach(n => { if (n.typ === 'ordner') gehen(n.kinder || []); else if (!n.system) flach.push({pfad: n.pfad, name: n.name}); });
    gehen((d && d.baum) || []); dateiCache = flach; return flach;
  };
  const kxListeZeichnen = alle => {
    const f = kxSuche.value.trim().toLowerCase();
    const zeigen = alle.filter(d => !f || d.pfad.toLowerCase().includes(f));
    kxListe.innerHTML = zeigen.length ? zeigen.map(d => '<label class="ki-kontext-eintrag"><input type="checkbox" value="' + esc(d.pfad) + '"' + (gewaehlt.has(d.pfad) ? ' checked' : '') + '><span>' + esc(d.name) + '</span><small>' + esc(d.pfad.includes('/') ? d.pfad.slice(0, d.pfad.lastIndexOf('/')) + '/' : '') + '</small></label>').join('') : '<div class="mut" style="padding:8px">Keine Datei passt.</div>';
    kxText.textContent = gewaehlt.size ? gewaehlt.size + (gewaehlt.size === 1 ? ' Datei gewählt' : ' Dateien gewählt') + (gewaehlt.size >= 50 ? ' (Höchstzahl)' : '') : 'Noch keine Datei gewählt.';
  };
  const kontextDialog = async vorbelegt => {
    gewaehlt = new Set(vorbelegt || []);
    kxSuche.value = ''; kxListe.innerHTML = '<div class="mut" style="padding:8px">Lädt …</div>'; kxDialog.showModal();
    const alle = await dateiliste(); kxListeZeichnen(alle);
    kxSuche.oninput = () => kxListeZeichnen(alle);
    kxListe.onchange = e => { const c = e.target; if (c.type !== 'checkbox') return; if (c.checked) { if (gewaehlt.size >= 50) { c.checked = false; kxText.textContent = 'Höchstens 50 Dateien je Kontext.'; return; } gewaehlt.add(c.value); } else gewaehlt.delete(c.value); kxListeZeichnen(alle); };
    kxSuche.focus();
  };
  $('dialog-kontext-ok').addEventListener('click', () => { kxDialog.close(); if (gewaehlt.size) kontextSetzen('dateien', {dateien: Array.from(gewaehlt)}); });
  kxDialog.querySelector('[data-schliessen-kontext]').addEventListener('click', () => kxDialog.close());
  kxDialog.addEventListener('click', e => { if (e.target === kxDialog) kxDialog.close(); });
  kxDialog.addEventListener('keydown', e => e.stopPropagation());

  // ---- Verlauf: unten beginnen, „Zum neuesten“, lange Texte kürzen, Details, Übernehmen, Bilder groß ----
  const unten = () => { verlauf.scrollTop = verlauf.scrollHeight; };
  const nahUnten = () => verlauf.scrollHeight - verlauf.scrollTop - verlauf.clientHeight < 80;
  const neuester = $('ki-neuester');
  verlauf.addEventListener('scroll', () => { neuester.hidden = nahUnten(); });
  neuester.addEventListener('click', () => { verlauf.scrollTo({top: verlauf.scrollHeight, behavior: 'smooth'}); });
  function kuerzen(w) { w.querySelectorAll('.le-text.lang').forEach(t => {
    const knopf = t.nextElementSibling; if (!knopf || !knopf.classList.contains('le-mehr')) return;
    if (!t.dataset.verdrahtet) { t.dataset.verdrahtet = '1'; knopf.addEventListener('click', () => { const offen = t.classList.toggle('offen'); knopf.textContent = offen ? 'Weniger anzeigen' : 'Mehr anzeigen'; }); }
    if (t.classList.contains('offen')) return;
    knopf.hidden = t.scrollHeight <= t.clientHeight + 2;
  }); }
  addEventListener('resize', () => kuerzen(liste));
  const csrfSetzen = c => Object.entries(c).forEach(([n, v]) => document.querySelectorAll('input[name="' + n + '"]').forEach(i => { i.value = v; }));
  const meldung = (text, ok) => { fehler.hidden = !text; fehler.textContent = text || ''; fehler.classList.toggle('ok', !!ok); };
  const verdrahten = w => {
    kuerzen(w);
    w.querySelectorAll('[data-details]').forEach(b => b.addEventListener('click', () => { const d = b.closest('.le-antwort').querySelector('.le-details'); d.hidden = !d.hidden; b.textContent = d.hidden ? 'Details' : 'Details ausblenden'; }));
    w.querySelectorAll('[data-uebernehmen]').forEach(b => b.addEventListener('click', () => uebernehmen({text: b.dataset.prompt || '', bilder: b.dataset.bilder ? JSON.parse(b.dataset.bilder) : null, modus: b.dataset.modus || 'bearbeiten', kontext: b.dataset.kontext ? JSON.parse(b.dataset.kontext) : {art: 'projekt'}})));
    w.querySelectorAll('[data-kopieren]').forEach(b => { const alt = b.innerHTML; b.addEventListener('click', e => { e.preventDefault(); navigator.clipboard.writeText(b.dataset.kopieren).then(() => { b.classList.add('ok'); b.innerHTML = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>'; setTimeout(() => { b.classList.remove('ok'); b.innerHTML = alt; }, 1500); }); }); });
    w.querySelectorAll('[data-gross]').forEach(a => { if (a.tagName !== 'A' || !a.querySelector('img')) return; a.addEventListener('click', e => { e.preventDefault(); const d = $('bild-gross'); d.querySelector('img').src = a.href; d.showModal(); }); });
    w.querySelectorAll('form[data-abbrechen]').forEach(f => f.addEventListener('submit', async e => { e.preventDefault(); const r = await fetch(f.action, {method: 'POST', body: new FormData(f), headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(x => x.json()).catch(() => null); if (r && r.csrf) csrfSetzen(r.csrf); if (r && r.meldung) meldung(r.meldung, false); }));
    w.querySelectorAll('.le-laeuft[data-id]').forEach(l => pollen(l.dataset.id, null));
    // Änderungsübersicht nach schreibenden Aufträgen (§30): aus den Versionsständen vorher/nachher, einmal geladen, unveränderlich → sessionStorage
    w.querySelectorAll('.le-aenderungen[data-lauf]:not([data-geladen])').forEach(async box => {
      box.dataset.geladen = '1'; const id = box.dataset.lauf, key = 'sw-ki-aend-' + id; let d = null;
      try { d = JSON.parse(sessionStorage.getItem(key) || 'null'); } catch (e) {}
      if (!d) { try { d = await fetch('/vergleich/lauf/' + encodeURIComponent(id), {cache: 'no-store', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(r => r.json()); } catch (e) { d = null; } if (d && d.ok) { try { sessionStorage.setItem(key, JSON.stringify(d)); } catch (e) {} } }
      if (!d || !d.ok || !d.eindeutig || !d.dateien || !d.dateien.length) { if (d && d.ok && !d.eindeutig && d.grund) { box.hidden = false; box.innerHTML = '<span class="mut">Änderungsübersicht nicht verfügbar: ' + esc(d.grund) + '</span>'; } return; }
      // Tabelle Datei | + | − | Status (K2 §4.1): Zahlen rechtsbündig, kein +0/−0, Status als Badge, Pfad bricht um
      const status = x => x.art === 'neu' ? '<span class="sw-status gruen klein">Neu</span>' : x.art === 'geloescht' ? '<span class="sw-status rot klein">Gelöscht</span>' : '';
      const zahl = (v, k, z) => v != null && v > 0 ? '<span class="' + k + '">' + z + v + '</span>' : '';
      const zeile = x => '<tr><td class="le-aend-datei"><a href="#" data-aend-datei="' + esc(x.pfad) + '" title="' + esc('/' + x.pfad) + '">' + esc(x.pfad) + '</a></td>' +
        '<td class="le-aend-zahl">' + (x.plus != null ? zahl(x.plus, 'plus', '+') : '<span class="marke">' + esc(x.grund || (x.bild ? 'Bild' : 'Binär')) + '</span>') + '</td>' +
        '<td class="le-aend-zahl">' + (x.plus != null ? zahl(x.minus, 'minus', '−') : '') + '</td><td class="le-aend-status">' + status(x) + '</td></tr>';
      const arten = d.dateien.reduce((m, x) => { m[x.art] = (m[x.art] || 0) + 1; return m; }, {});
      const nurGeaendert = Object.keys(arten).every(k => k === 'geaendert');
      const kopf = d.anzahl + (nurGeaendert ? (d.anzahl === 1 ? ' Datei geändert' : ' Dateien geändert') : (d.anzahl === 1 ? ' Datei betroffen' : ' Dateien betroffen'));
      const artenText = nurGeaendert ? '' : [['neu', 'erstellt'], ['geaendert', 'geändert'], ['geloescht', 'gelöscht']].filter(([k]) => arten[k]).map(([k, t]) => arten[k] + ' ' + t).join(' · ');
      const zaehler = (d.plus || d.minus) ? ' <span class="le-aend-summe" data-tipp="' + esc(d.plus + ' Zeilen hinzugefügt und ' + d.minus + ' Zeilen entfernt.') + '"><span class="plus">+' + d.plus + '</span> <span class="minus">−' + d.minus + '</span></span>' : '';
      const tabelle = '<table>' + d.dateien.slice(0, 40).map(zeile).join('') + '</table>' + (d.dateien.length > 40 ? '<span class="mut">… und ' + (d.dateien.length - 40) + ' weitere</span>' : '');
      box.hidden = false;
      box.innerHTML = '<div class="le-aend-kopf"><strong>' + kopf + '</strong>' + zaehler + (artenText ? ' <span class="mut le-aend-arten">· ' + artenText + '</span>' : '') + '</div>' +
        (d.dateien.length > 3 ? '<details class="le-aend-klapp"><summary>Dateien anzeigen</summary>' + tabelle + '</details>' : tabelle) +
        (opt.vergleich ? '<button type="button" class="le-link" data-aend-alle>Änderungen anzeigen</button>' : '<a class="le-link" href="/dateien?vergleich=lauf:' + encodeURIComponent(id) + '">Änderungen im Editor anzeigen</a>');
      box.querySelectorAll('[data-aend-datei]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); if (opt.vergleich) opt.vergleich(id, a.dataset.aendDatei); else location.href = '/dateien?vergleich=lauf:' + encodeURIComponent(id); }));
      const alle = box.querySelector('[data-aend-alle]'); if (alle) alle.addEventListener('click', () => opt.vergleich(id, null));
    });
    // Dateiverweise im Editor im Tab öffnen statt die Seite zu wechseln
    // Dateiverweise (K5 §5): im Editor ohne Seitenwechsel öffnen (Tab wiederverwenden, Zeile/Bereich markieren); sonst folgt der Browser dem Link
    if (opt.oeffnen) w.querySelectorAll('a[href^="/dateien?datei="]').forEach(a => a.addEventListener('click', e => {
      if (e.ctrlKey || e.metaKey || e.button !== 0) return;
      e.preventDefault();
      const z = parseInt(a.dataset.zeile || '', 10), b = parseInt(a.dataset.bis || '', 10);
      const pfad = a.dataset.datei || decodeURIComponent(a.getAttribute('href').slice('/dateien?datei='.length).split('&')[0]);
      opt.oeffnen(pfad, z > 0 ? z : undefined, b > 0 ? b : undefined);
    }));
  };
  // Vorbelegen: Text, Betriebsart, Kontext, Bilder – startet nichts, überschreibt Eingaben nur nach Rückfrage (§21)
  const uebernehmen = v => {
    v = v || {};
    if (v.modus) modusSetzen(v.modus);
    if (ta.disabled) { meldung(hinweisText() || 'KI-Aufträge sind gerade nicht möglich.', false); return false; }
    const text = v.text || '';
    if (text && ta.value.trim() !== '' && ta.value.trim() !== text.trim() && !confirm('Den vorhandenen Eingabetext ersetzen?')) return false;
    if (v.kontext) { kxGewaehlt = true; const k = v.kontext; if (k.art === 'dateien' || k.art === 'offene' || k.art === 'datei') { if (k.dateien && k.dateien.length) kontextSetzen('dateien', {dateien: k.dateien}); } else if (typeof k === 'string') kontextSetzen(k); else kontextSetzen(k.art || 'projekt'); }
    if (text) { ta.value = text; eingabe(); }
    if (v.bilder && v.bilder.length) { if (refs.liste().length && !confirm('Die aktuell beigegebenen Bilder durch die des Auftrags ersetzen?')) return true; refs.setzen(v.bilder); }
    fest = ta.value.trim() !== '' && (kx.art === 'datei' || kx.art === 'offene');
    if (v.fokus !== false) { ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); }
    return true;
  };
  wurzel.querySelectorAll('[data-beispiel]').forEach(b => b.addEventListener('click', () => uebernehmen({text: b.dataset.beispiel, modus: b.dataset.modus || 'bearbeiten'})));
  verdrahten(liste);
  const markiert = D.gewaehlt && wurzel.querySelector('#lauf-' + CSS.escape(D.gewaehlt));
  if (markiert) { markiert.scrollIntoView({block: 'center'}); markiert.classList.add('markiert'); } else unten();
  neuester.hidden = nahUnten();
  let amEnde = !markiert;
  verlauf.addEventListener('scroll', () => { amEnde = nahUnten(); }, {passive: true});
  if (window.ResizeObserver) { const ro = new ResizeObserver(() => { if (amEnde) unten(); }); ro.observe(verlauf); ro.observe(liste); }
  addEventListener('load', () => { if (amEnde) unten(); });
  requestAnimationFrame(() => { if (amEnde) unten(); });

  // ---- Ältere Aufträge nachladen, Leseposition halten ----
  const aeltere = $('ki-aeltere');
  if (aeltere) aeltere.addEventListener('click', async () => {
    const erster = liste.querySelector('.lauf-eintrag'); if (!erster) return;
    aeltere.disabled = true; aeltere.textContent = 'Lädt …';
    const r = await fetch('/ki/laeufe?vor=' + encodeURIComponent(erster.dataset.zeit), {cache: 'no-store'});
    const html = await r.text(), vorher = verlauf.scrollHeight;
    const box = document.createElement('div'); box.innerHTML = html; const neu = Array.from(box.children);
    neu.reverse().forEach(n => liste.prepend(n));
    verdrahten(liste); verlauf.scrollTop += verlauf.scrollHeight - vorher;
    if (r.headers.get('X-Weitere') === '1') { aeltere.disabled = false; aeltere.textContent = 'Ältere Aufträge laden'; } else aeltere.remove();
  });

  // ---- Bildreferenzen: Chips über dem Eingabefeld, nummeriert in Auswahlreihenfolge ----
  const refs = (() => {
    const box = $('ki-referenzen'), ul = $('ki-ref-liste'), text = $('ki-ref-text'), max = parseInt(box.dataset.max || '12', 10);
    const liste = () => Array.from(ul.querySelectorAll('.ki-ref')).map(r => r.dataset.pfad);
    const platzhalter = () => { const n = liste().length; ta.placeholder = n === 0 ? (modus === 'fragen' ? ta.dataset.platzhalterFragen : ta.dataset.platzhalterBearbeiten) : (n === 1 ? ta.dataset.platzhalterBilder : ta.dataset.platzhalterMehrere); };
    const zeichnen = () => {
      ul.querySelectorAll('.ki-ref').forEach((r, i) => { r.querySelector('b').textContent = i + 1; r.querySelector('.ki-ref-weg').setAttribute('aria-label', 'Bild ' + (i + 1) + ' entfernen'); });
      const n = liste().length; box.hidden = n === 0;
      const bk = $('ki-bilder-knopf'); if (bk) { bk.classList.toggle('aktiv', n > 0); bk.dataset.tipp = n > 0 ? (n === 1 ? '1 Bild ausgewählt' : n + ' Bilder ausgewählt') + ' – weitere auswählen' : 'Bild auswählen'; }
      text.textContent = n === 0 ? '' : (n === 1 ? '1 Bild wird dem Auftrag beigegeben.' : n + ' Bilder werden dem Auftrag beigegeben – „Bild 1“, „Bild 2“ … im Text bezieht sich darauf.') + (n >= max ? ' Höchstzahl erreicht.' : '');
      platzhalter();
    };
    const chip = b => { const s = document.createElement('span'); s.className = 'ki-ref'; s.dataset.pfad = b.pfad;
      s.innerHTML = '<input type="hidden" name="bilder[]" value="' + esc(b.pfad) + '"><img src="/datei/laden?pfad=' + encodeURIComponent(b.pfad) + '" alt=""><b></b><span class="ki-ref-name" title="' + esc('/' + b.pfad) + '">' + esc(b.name || name(b.pfad)) + '</span><button type="button" class="ki-ref-weg" data-tipp="Bild aus dem Auftrag entfernen" aria-label="Entfernen">×</button>'; return s; };
    const hinzufuegen = bilder => { let voll = false; (bilder || []).forEach(b => { if (!b || !b.pfad || liste().indexOf(b.pfad) !== -1) return; if (liste().length >= max) { voll = true; return; } ul.appendChild(chip(b)); }); zeichnen(); if (voll) meldung('Höchstens ' + max + ' Bilder je Auftrag – weitere wurden nicht übernommen.', false); };
    ul.addEventListener('click', e => { const w = e.target.closest('.ki-ref-weg'); if (!w) return; w.closest('.ki-ref').remove(); zeichnen(); });
    $('ki-ref-alle').addEventListener('click', () => { ul.innerHTML = ''; zeichnen(); });
    zeichnen();
    return { liste, hinzufuegen, platzhalter, setzen: bilder => { ul.innerHTML = ''; hinzufuegen(bilder); }, leeren: () => { ul.innerHTML = ''; zeichnen(); } };
  })();
  if (refs.liste().length && !imEditor) { ta.focus(); history.replaceState(null, '', '/ki'); }

  // ---- Bildauswahl mit der gemeinsamen Galerie-Komponente ----
  (() => {
    const dialog = $('dialog-bilder'), knopf = $('ki-bilder-knopf'); if (!dialog || !knopf || !window.swGalerie) return;
    let galerie = null;
    const ok = $('dialog-bilder-ok'), text = $('dialog-bilder-text');
    const laden = () => fetch('/bilder/liste', {cache: 'no-store'}).then(r => r.json()).then(d => { galerie.setzen((d.bilder || []).filter(b => !b.entwurf)); }).catch(() => { $('dialog-bilder-galerie').innerHTML = '<div class="bk-leer">Die Bilder konnten nicht geladen werden.</div>'; });
    knopf.addEventListener('click', () => {
      if (!galerie) {
        galerie = window.swGalerie($('dialog-bilder-galerie'), { auswahl: true, nurAuswahl: true, aktionen: false, leer: 'Noch keine Bilder. In der Bilderverwaltung lassen sich Bilder hochladen oder erstellen.',
          auswahlGeaendert: a => { ok.disabled = a.length === 0; ok.textContent = a.length ? (a.length === 1 ? '1 Bild hinzufügen' : a.length + ' Bilder hinzufügen') : 'Hinzufügen'; text.textContent = a.length ? 'Reihenfolge = Nummerierung im Auftrag.' : 'Klicken Sie auf Bilder, um sie auszuwählen.'; } });
        $('dialog-bilder-suche').addEventListener('input', function () { galerie.suchen(this.value); });
      }
      galerie.auswahlLeeren(); laden(); dialog.showModal();
    });
    $('dialog-bilder-abbrechen').addEventListener('click', () => dialog.close());
    ok.addEventListener('click', () => { const a = galerie.auswahl().map(p => galerie.finden(p)).filter(Boolean); dialog.close(); refs.hinzufuegen(a); ta.focus(); });
    dialog.addEventListener('keydown', e => e.stopPropagation());
  })();

  // ---- Eingabe: automatische Höhe, Strg/Cmd+Enter, Knopf nur mit Text ----
  const spalte = wurzel.closest('.ki-links') || wurzel;
  const maxHoehe = () => Math.max(80, Math.floor(spalte.clientHeight * (wurzel.classList.contains('ki-gross-feld') ? 0.7 : (wurzel.classList.contains('kompakt') ? 0.3 : 0.35))));
  const minHoehe = wurzel.classList.contains('kompakt') ? 64 : 100;
  const eingabe = () => { ta.style.height = 'auto'; ta.style.height = Math.min(Math.max(minHoehe, ta.scrollHeight + 2), maxHoehe()) + 'px'; start.disabled = ta.disabled || ta.value.trim().length < 3 || sendet; };
  ta.addEventListener('input', () => { const leer = ta.value.trim() === ''; if (leer && fest) { fest = false; kontextAktualisieren(); } else if (!leer && !fest && (kx.art === 'datei' || kx.art === 'offene')) { fest = true; } eingabe(); });
  addEventListener('resize', eingabe);
  ta.addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); if (!start.disabled) form.requestSubmit(); } e.stopPropagation(); });
  const gross = $('ki-gross'); if (gross) gross.addEventListener('click', () => { wurzel.classList.toggle('ki-gross-feld'); eingabe(); });

  // ---- Start per fetch: laufender Eintrag, Poller, dann echtes Ergebnis ----
  form.addEventListener('submit', async e => {
    e.preventDefault(); if (sendet || start.disabled) return;
    meldung('');
    if (!auswahlGueltig()) { meldung('Die Markierung ist veraltet – die Datei wurde seitdem geändert. Bitte neu markieren oder den Kontext ändern.', false); return; }
    if (opt.vorStart && !(await opt.vorStart(modus))) return;
    kontextFeld.value = kontextJson(); modusFeld.value = modus; // nach dem Speichern: aktuelle Prüfsummen
    sendet = true; start.disabled = true;
    const text = ta.value, kxText = chips.textContent.replace(/×/g, ' ').replace(/\s+/g, ' ').trim();
    try {
      const r = await fetch('/ki/starten', {method: 'POST', body: new FormData(form), headers: {'X-Requested-With': 'XMLHttpRequest'}});
      const d = await r.json(); if (d.csrf) csrfSetzen(d.csrf);
      if (!r.ok || !d.lauf) { meldung(d.meldung || 'Der Auftrag konnte nicht gestartet werden.', false); sendet = false; eingabe(); return; }
      const w = $('ki-willkommen'); if (w) w.remove();
      const warUnten = nahUnten(), jetzt = new Date(), wer = (document.querySelector('.menue-wer summary') || {}).textContent || '';
      const refHtml = refs.liste().length ? '<div class="le-referenzen">' + refs.liste().map((p, i) => '<a class="le-ref" href="/datei/laden?pfad=' + encodeURIComponent(p) + '" data-gross><img src="/datei/laden?pfad=' + encodeURIComponent(p) + '" alt=""><b>' + (i + 1) + '</b></a>').join('') + '</div>' : '';
      const herkunft = modus === 'fragen' ? '<span class="le-herkunft">Frage</span>' : '';
      const kxHtml = kx.art !== 'projekt' ? '<div class="le-kontext">' + esc(kxText.replace(/\s*(↻.*übernehmen|festgehalten)\s*$/, '')) + '</div>' : '';
      const el = document.createElement('article'); el.className = 'lauf-eintrag laeuft'; el.id = 'lauf-' + d.lauf; el.dataset.id = d.lauf; el.dataset.zeit = jetzt.toISOString();
      el.innerHTML = '<div class="le-auftrag"><div class="le-meta"><strong>' + esc(wer.replace(/\s*▾\s*$/, '').trim()) + '</strong> · ' + esc(jetzt.toLocaleDateString('de-DE') + ' · ' + jetzt.toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'}) + ' Uhr') + herkunft + '</div><div class="le-blase"><div class="le-text lang">' + esc(text.replace(/\n{3,}/g, '\n\n')) + '</div><button type="button" class="le-mehr" hidden>Mehr anzeigen</button></div>' + kxHtml + refHtml + '</div>'
        + '<div class="le-antwort"><div class="le-meta ki"><strong>Skaldwerk KI</strong></div><div class="le-laeuft" data-id="' + esc(d.lauf) + '"><div>' + (modus === 'fragen' ? 'Ihre Frage wird beantwortet …' : 'Ihr Auftrag wird bearbeitet …') + '</div><div class="le-status-zeile"><span class="puls klein"></span><span class="le-seit">Wartet auf den Start</span><span class="le-aktion mut"></span></div></div></div>';
      liste.appendChild(el); kuerzen(el); if (warUnten) unten();
      ta.value = ''; refs.leeren(); fest = false; kontextAktualisieren(); eingabe(); hinweis.textContent = modus === 'fragen' ? 'Eine Frage wird gerade beantwortet.' : 'Ein Auftrag wird gerade bearbeitet.';
      if (opt.gestartet) opt.gestartet(d.lauf, modus);
      pollen(d.lauf, modus);
    } catch (err) { meldung('Übertragung fehlgeschlagen – der Text bleibt erhalten.', false); sendet = false; eingabe(); }
  });

  const laufend = new Set();
  async function pollen(id, laufModus) {
    if (laufend.has(id)) return; laufend.add(id); sendet = true; start.disabled = true;
    const el = wurzel.querySelector('#lauf-' + CSS.escape(id));
    const tick = async () => {
      const s = await fetch('/ki/status/' + encodeURIComponent(id), {cache: 'no-store'}).then(x => x.ok ? x.json() : null).catch(() => null);
      if (!s) { setTimeout(tick, 5000); return; }
      if (s.ergebnis === null) {
        const seit = el && el.querySelector('.le-seit'), akt = el && el.querySelector('.le-aktion');
        if (seit) seit.textContent = s.gestartet ? 'Seit ' + s.dauer_s + ' Sekunden' : 'Wartet auf den Start';
        if (akt) akt.textContent = s.letzte_aktion && s.gestartet ? ' · ' + s.letzte_aktion : '';
        setTimeout(tick, 3000); return;
      }
      const warUnten = nahUnten();
      const html = await fetch('/ki/lauf/' + encodeURIComponent(id), {cache: 'no-store'}).then(x => x.text()).catch(() => '');
      if (html && el) { const box = document.createElement('div'); box.innerHTML = html; const neu = box.firstElementChild; el.replaceWith(neu); verdrahten(neu); } else if (el) { el.classList.remove('laeuft'); }
      if (warUnten) unten();
      laufend.delete(id); sendet = false;
      hinweis.textContent = hinweisText(); eingabe();
      standLaden();
      if (opt.fertig) opt.fertig(s, laufModus);
    };
    tick();
  }
  async function standLaden() {
    const s = await fetch('/ki/stand', {cache: 'no-store'}).then(x => x.json()).catch(() => null); if (!s) return;
    $('ki-stand-text').textContent = s.verbraucht + (s.limit ? ' / ' + s.limit : '');
    wurzel.querySelectorAll('[data-stand]').forEach(d => { if (s[d.dataset.stand] != null) d.textContent = s[d.dataset.stand]; });
    const b = wurzel.querySelector('.ki-balken span'); if (b && s.prozent != null) { b.style.width = s.prozent + '%'; b.className = s.prozent >= 90 ? 'rot' : (s.prozent >= 75 ? 'orange' : ''); }
    if (s.erschoepft) { D.erschoepft = '1'; modusSetzen(modus); }
  }

  // Start: Standardkontext (Editor: aktuelle Datei, sonst ganzes Projekt), Betriebsart Bearbeiten
  kontextSetzen(D.standardKontext === 'datei' && quelle().datei ? 'datei' : 'projekt');
  modusSetzen('bearbeiten');
  return {
    vorbelegen: uebernehmen, fokus: () => { if (!ta.disabled) { ta.focus(); } }, aktualisieren: kontextAktualisieren, modus: modusSetzen, kontext: kontextSetzen,
    laeuft: () => sendet, kuerzen: () => kuerzen(liste), eingabe,
  };
};

// Eigenständige Seite /ki: Komponente plus Spaltenbreite, Vorschau vergrößern, Vorschau neu laden
(() => {
  const seite = document.getElementById('ki-seite'); if (!seite) return;
  const $ = id => document.getElementById(id);
  const ki = window.swKiAssistent($('ki-assistent'), {});
  window.swSpalten(seite, $('ki-griff'), 'sw-ki-b', function () { ki.kuerzen(); });
  // Vorschau rechts: gemeinsame Komponente (UI-Auftrag Phase 2), Kontext „ki“, Standard Desktop; Zusatzknopf blendet den Assistenten aus
  const vw = $('ki-vorschau');
  if (vw && window.swVorschau) {
    const breit = {ikon: 'vollbild', tipp: 'Vorschau vergrößern (Assistent ausblenden)', fn: () => {
      const an = seite.classList.toggle('nur-vorschau');
      breit.el.innerHTML = window.swIkon ? window.swIkon(an ? 'einpassen' : 'vollbild') : ''; breit.el.dataset.tipp = an ? 'Assistent wieder einblenden' : 'Vorschau vergrößern (Assistent ausblenden)';
    }};
    window.swVorschau(vw, {url: vw.dataset.url, kontext: 'ki', kennung: vw.dataset.kennung, geraete: JSON.parse(vw.dataset.geraete || '{}'), standard: JSON.parse(vw.dataset.standard || '{}'),
      modi: ['flexibel', 'desktop', 'tablet', 'mobil'], startModus: 'desktop', kompakt: true, grossUrl: '/vorschau', knoepfe: [breit]});
  }
})();
