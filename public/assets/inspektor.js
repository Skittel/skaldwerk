// Skaldwerk KI-Inspektor – Teil in der Anwendung (UI-Auftrag Phase 3, 20.12.2026, §15–§23).
// window.swInspektor(vs, opt): hängt sich an eine Vorschau-Komponente (vorschau.js) und zeigt den kompakten Dialog
// „Mit KI bearbeiten“ in der Vorschauseite. Nachrichten aus dem iframe werden nur mit passendem origin und source
// angenommen; sie liefern Daten, lösen aber nie selbst einen Auftrag aus. Der Auftrag läuft über den bestehenden
// Mechanismus POST /ki/starten (Kontextart „inspektor“), die Analyse über POST /ki/inspektor/analyse.
//   opt.darf      Recht „ki“ vorhanden        opt.haelt   Sitzung hält die Bearbeitung    opt.kiAktiv  ein KI-Auftrag läuft
//   opt.csrf      {name, hash}                opt.stufen  [{wert, name}] erlaubte Modelle (erste = Vorgabe)
(function () {
  'use strict';
  const IK = window.swIkon || (() => '');
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const el = (tag, klasse, inhalt) => { const e = document.createElement(tag); if (klasse) e.className = klasse; if (inhalt != null) e.innerHTML = inhalt; return e; };
  const HINWEIS = 'Klicken Sie auf ein Element Ihrer Website, um es zu bearbeiten. Strg+Klick (Mac: ⌘+Klick) folgt einem Link.'; // Visueller Editor: Modus immer an (Stefan, 22.12.2026)
  const UMFANG = [['element', 'Nur dieses Element'], ['seite', 'Gleichartige Elemente dieser Seite'], ['website', 'Gleichartige Elemente der Website']];
  const GERAETE = [['alle', 'Alle Geräte'], ['desktop', 'Nur Desktop'], ['tablet', 'Nur Tablet'], ['mobil', 'Nur Mobil']];
  // Schnellaktionen (§19): bereiten eine bearbeitbare Anweisung vor, führen nichts aus
  const AKTIONEN = {
    text: [['Umformulieren', 'Formuliere den Text neu, ohne die Aussage zu verändern.'], ['Kürzen', 'Kürze den Text auf etwa die Hälfte, die Kernaussage bleibt erhalten.'], ['Schriftgröße', 'Vergrößere die Schrift dieses Textes etwas.'], ['Farbe', 'Ändere die Textfarbe in … (bitte Farbe angeben).'], ['Ausrichtung', 'Richte den Text zentriert aus.']],
    bild: [['Austauschen', 'Tausche das Bild gegen … aus (bitte Bild aus der Bilderverwaltung nennen oder beschreiben).'], ['Größe', 'Zeige das Bild kleiner, etwa in halber Breite.'], ['Position', 'Verschiebe das Bild nach … (links/rechts/oben/unten).'], ['Ecken abrunden', 'Runde die Ecken des Bildes ab.']],
    schaltflaeche: [['Beschriftung', 'Ändere die Beschriftung in „…“.'], ['Farbe', 'Ändere die Farbe der Schaltfläche in … (bitte Farbe angeben).'], ['Verlinkung', 'Verlinke die Schaltfläche auf … (bitte Ziel angeben).'], ['Größe', 'Mache die Schaltfläche etwas größer.'], ['Abstand', 'Vergrößere den Abstand um die Schaltfläche.']],
    abschnitt: [['Hintergrund', 'Ändere die Hintergrundfarbe des Abschnitts in … (bitte Farbe angeben).'], ['Abstände', 'Vergrößere die Innenabstände des Abschnitts.'], ['Verschieben', 'Verschiebe den Abschnitt um eine Position nach … (oben/unten).'], ['Duplizieren', 'Dupliziere den Abschnitt direkt darunter.'], ['Entfernen', 'Entferne den Abschnitt vollständig.']],
    navigation: [['Menüpunkt hinzufügen', 'Füge den Menüpunkt „…“ hinzu, der auf … verlinkt.'], ['Menüpunkt entfernen', 'Entferne den Menüpunkt „…“.'], ['Reihenfolge', 'Ändere die Reihenfolge der Menüpunkte: …'], ['Darstellung', 'Stelle die Navigation anders dar: … (z. B. zentriert, mit mehr Abstand, als Schaltflächen).']],
  };
  const typVon = d => { const t = d.tag; if (/^h[1-6]$|^(p|span|li|blockquote|label|td|th|strong|em|b|i)$/.test(t)) return 'text'; if (/^(img|picture|figure|svg|video)$/.test(t)) return 'bild'; if (t === 'a' || t === 'button' || t === 'input') return 'schaltflaeche'; if (/^(nav|ul|ol)$/.test(t)) return 'navigation'; return 'abschnitt'; };

  window.swInspektor = function (vs, opt) {
    opt = opt || {};
    let an = false, auswahl = null, analyse = null, lauf = null, poller = null, csrf = opt.csrf || null, gezogen = false, analyseAbbruch = null;
    let origin = null; try { origin = new URL(vs.url()).origin; } catch (e) { return null; }
    const wurzel = typeof vs.wurzel === "function" ? vs.wurzel() : vs.wurzel, knopf = typeof vs.kiKnopf === "function" ? vs.kiKnopf() : vs.kiKnopf;
    const dlg = el('section', 'vs-ki-dialog'); dlg.hidden = true; dlg.setAttribute('role', 'dialog'); dlg.setAttribute('aria-label', 'Mit KI bearbeiten'); wurzel.append(dlg);

    const senden = msg => { const f = vs.iframe(); if (!f || !f.contentWindow) return; msg.skaldwerk = 'inspektor'; try { f.contentWindow.postMessage(msg, origin); } catch (e) {} };
    const umschalten = zustand => {
      an = zustand === undefined ? !an : !!zustand;
      if (knopf) { knopf.classList.toggle('aktiv', an); knopf.setAttribute('aria-pressed', an ? 'true' : 'false'); const lbl = knopf.querySelector('span'); if (lbl) lbl.textContent = an ? 'KI-Bearbeitung beenden' : 'Mit KI bearbeiten'; knopf.dataset.tipp = an ? 'Elementauswahl beenden (Esc)' : 'Wählen Sie direkt auf Ihrer Website einen Text, ein Bild oder einen anderen Bereich aus und beschreiben Sie die gewünschte Änderung.'; }
      vs.hinweis(HINWEIS, an && !auswahl);
      if (an) senden({befehl: 'an', selector: auswahl ? auswahl.kette[auswahl.index].selector : ''}); else { senden({befehl: 'aus'}); schliessen(); }
    };
    let textMerker = '';
    const schliessen = () => { const t = dlg.querySelector('textarea'); if (t && t.value.trim()) textMerker = t.value; dlg.hidden = true; auswahl = null; analyse = null; if (analyseAbbruch) { analyseAbbruch.abort(); analyseAbbruch = null; } if (poller) { clearTimeout(poller); poller = null; } lauf = null; gezogen = false; if (an) vs.hinweis(HINWEIS, true); };

    // ---- Nachrichten aus der Vorschau ----
    window.addEventListener('message', e => {
      const f = vs.iframe(); if (!f || e.origin !== origin || e.source !== f.contentWindow) return;
      const d = e.data; if (!d || d.skaldwerk !== 'inspektor' || typeof d.ereignis !== 'string') return;
      if (d.ereignis === 'bereit') { if (an) senden({befehl: 'an', selector: auswahl ? auswahl.kette[auswahl.index].selector : ''}); return; }
      if (d.ereignis === 'aus') { if (an) senden({befehl: 'an', selector: ''}); return; } // Modus bleibt immer an
      if (d.ereignis === 'abwahl') { if (!lauf) schliessen(); return; }
      if (d.ereignis === 'auswahl') {
        if (!Array.isArray(d.kette) || !d.kette.length) return;
        const vorher = auswahl;
        auswahl = {kette: d.kette.slice(0, 12).map(k => ({tag: String(k.tag || '').slice(0, 30), label: String(k.label || '').slice(0, 40), id: String(k.id || '').slice(0, 80), classes: Array.isArray(k.classes) ? k.classes.slice(0, 20).map(String) : [], text: String(k.text || '').slice(0, 200), selector: String(k.selector || '').slice(0, 300), href: k.href ? String(k.href).slice(0, 500) : undefined, src: k.src ? String(k.src).slice(0, 500) : undefined, rect: k.rect && typeof k.rect === 'object' ? {x: +k.rect.x || 0, y: +k.rect.y || 0, w: +k.rect.w || 0, h: +k.rect.h || 0} : null})),
          index: Math.max(0, Math.min(d.kette.length - 1, d.index | 0)), viewport: d.viewport && typeof d.viewport === 'object' ? {width: +d.viewport.width || 0, height: +d.viewport.height || 0} : {width: 0, height: 0},
          seite: String(d.seite || '/').slice(0, 300), titel: String(d.titel || '').slice(0, 200), html: String(d.html || '').slice(0, 4000), css: d.css && typeof d.css === 'object' ? d.css : {}, gleichartige: Math.max(1, d.gleichartige | 0)};
        if (lauf) return; // während eines Auftrags nur die Markierung aktualisieren
        const gleicheStelle = vorher && vorher.kette[vorher.index].selector === auswahl.kette[auswahl.index].selector && vorher.seite === auswahl.seite;
        if (!gleicheStelle) { analyse = null; zeichnen(); analysieren(); } else { zeichnen(); }
        if (!gezogen) positionieren();
        vs.hinweis(HINWEIS, false);
      }
    });
    document.addEventListener('keydown', e => { if (an && e.key === 'Escape' && !e.defaultPrevented && !dlg.hidden && !lauf) { e.preventDefault(); schliessen(); senden({befehl: 'abwaehlen'}); } }); // Esc schließt nur den Dialog, der Bearbeitungsmodus bleibt

    // ---- Dialog ----
    const feld = () => dlg.querySelector('textarea');
    const zeichnen = () => {
      if (!auswahl) return;
      const k = auswahl.kette, i = auswahl.index, d = k[i], typ = typVon(d);
      const laeuft = !!lauf;
      // Hierarchie (K3 §7.5): verständliche Namen; generische Zwischenebenen (div/span) bleiben wählbar, sind aber hinter „…“ eingeklappt
      const generisch = (x, j) => (x.tag === 'div' || x.tag === 'span') && j !== i && j !== i - 1 && j !== 0;
      let mehrEingefuegt = false;
      const pfad = k.map((x, j) => {
        const g = generisch(x, j);
        let h = '';
        if (g && !mehrEingefuegt) { mehrEingefuegt = true; h += '<button type="button" class="vs-ki-krume mehr" data-krumen-alle data-tipp="Alle Ebenen anzeigen">…</button><span class="vs-ki-trenn">›</span>'; }
        h += '<button type="button" class="vs-ki-krume' + (j === i ? ' aktiv' : '') + (g ? ' generisch' : '') + '" data-index="' + j + '" data-tipp="' + esc(x.tag === 'body' ? 'Gesamte Seite' : 'HTML: <' + x.tag + '>' + (x.id ? ' #' + x.id : '') + (x.classes.length ? ' .' + x.classes.join(' .') : '')) + '"' + (laeuft ? ' disabled' : '') + '>' + esc(j === 0 && x.tag === 'body' ? (auswahl.titel || 'Seite') : x.label) + '</button>';
        return h;
      }).join('<span class="vs-ki-trenn">›</span>').replace(/<\/span><span class="vs-ki-trenn">›<\/span>(<button[^>]*generisch)/g, '</span>$1');
      const aktionen = (AKTIONEN[typ] || []).map(a => '<button type="button" class="vs-ki-chip" data-prompt="' + esc(a[1]) + '"' + (laeuft ? ' disabled' : '') + '>' + esc(a[0]) + '</button>').join('')
        + (typ === 'bild' && d.src ? '<a class="vs-ki-chip" href="/bilder?bild=' + encodeURIComponent(d.src.replace(/^\/+/, '').split('?')[0]) + '" target="_blank" rel="noopener">In Bilderverwaltung öffnen</a>' : '');
      const a = analyse || {};
      const links = [];
      if (a.quelle) links.push('<a href="/dateien?datei=' + encodeURIComponent(a.quelle.datei) + '&zeile=' + (a.quelle.zeile | 0) + '" target="_blank" rel="noopener" data-tipp="' + esc('/' + a.quelle.datei + ', Zeile ' + a.quelle.zeile) + '">' + IK('editor') + (a.quelle.include ? 'Include-Datei öffnen' : 'Im Editor öffnen') + '</a>');
      (a.css || []).slice(0, 3).forEach(c => links.push('<a href="/dateien?datei=' + encodeURIComponent(c.datei) + '&zeile=' + (c.zeile | 0) + '" target="_blank" rel="noopener" data-tipp="' + esc('/' + c.datei + ', Zeile ' + c.zeile + ': ' + c.selektor) + '">' + IK('stift') + 'CSS: ' + esc(c.selektor.length > 28 ? c.selektor.slice(0, 27) + '…' : c.selektor) + '</a>'));
      const umfangWahl = dlg.querySelector('[name=umfang]'), geraetWahl = dlg.querySelector('[name=geraet]');
      const umfangAlt = umfangWahl ? umfangWahl.value : 'element', geraetAlt = geraetWahl ? geraetWahl.value : 'alle', textAlt = feld() ? feld().value : textMerker; textMerker = '';
      const seitenAnz = a.klassen ? Math.max(0, ...Object.values(a.klassen)) : 0;
      const umfangOpt = UMFANG.map(u => '<option value="' + u[0] + '"' + (u[0] === umfangAlt ? ' selected' : '') + (u[0] !== 'element' && d.tag === 'body' ? ' disabled' : '') + '>' + u[1] + (u[0] === 'seite' && auswahl.gleichartige > 1 ? ' (' + auswahl.gleichartige + ')' : '') + (u[0] === 'website' && seitenAnz > 1 ? ' (' + seitenAnz + ' Seiten)' : '') + '</option>').join('');
      const geraetOpt = GERAETE.map(g => '<option value="' + g[0] + '"' + (g[0] === geraetAlt ? ' selected' : '') + '>' + g[1] + '</option>').join('');
      let auswirkung = '';
      if (a.klassen && d.classes.length) { const mehr = Object.entries(a.klassen).filter(x => x[1] > 1); if (mehr.length) auswirkung = 'Die Klasse' + (mehr.length > 1 ? 'n' : '') + ' ' + mehr.map(x => '„' + esc(x[0]) + '“ (' + x[1] + ' Seiten)').join(', ') + ' werden auch auf anderen Seiten verwendet.'; }
      if (a.quelle && a.quelle.include) auswirkung += (auswirkung ? ' ' : '') + 'Das Element stammt aus der eingebundenen Datei /' + esc(a.quelle.datei) + (a.quelle.seiten > 1 ? ' und erscheint auf ' + a.quelle.seiten + ' Seiten.' : ' und erscheint auf jeder Seite, die sie einbindet.');
      const grund = !opt.darf ? 'Dafür fehlt das Recht „ki“.' : (opt.kiAktiv && !lauf ? 'Ein KI-Auftrag wird gerade ausgeführt.' : (!opt.haelt ? 'Sie halten die Bearbeitung nicht – erst „Bearbeitung übernehmen“.' : ''));
      const stufen = (opt.stufen || []);
      dlg.innerHTML =
        '<header class="vs-ki-kopf"><span class="vs-ki-griff" aria-hidden="true">' + IK('mehr') + '</span><h2>' + IK('cursor-ki') + ' Mit KI bearbeiten</h2><button type="button" class="ikon vs-ki-zu" aria-label="Schließen" data-tipp="Schließen">' + IK('zu') + '</button></header>' +
        '<div class="vs-ki-inhalt">' +
          '<nav class="vs-ki-pfad" aria-label="Hierarchie">' + pfad + '</nav>' +
          '<div class="vs-ki-element"><div class="vs-ki-typ">' + esc(d.label) + '<span class="vs-ki-tech" data-tipp="' + esc('HTML-Element <' + d.tag + '>' + (d.id ? ', ID ' + d.id : '') + (d.classes.length ? ', Klassen: ' + d.classes.join(' ') : '')) + '">‹' + esc(d.tag) + '›</span></div>' + (d.text ? '<div class="vs-ki-auszug">„' + esc(d.text.length > 140 ? d.text.slice(0, 139) + '…' : d.text) + '“</div>' : (d.src ? '<div class="vs-ki-auszug mut">' + esc(d.src) + '</div>' : '')) + '</div>' +
          (lauf ? '' :
          '<label class="vs-ki-frage"><span class="vs-ki-frage-kopf">Was möchten Sie ändern?<button type="button" class="ikon vs-ki-gross" data-tipp="Eingabefeld vergrößern" aria-label="Eingabefeld vergrößern" aria-pressed="' + (dlg.classList.contains('gross') ? 'true' : 'false') + '">' + IK(dlg.classList.contains('gross') ? 'einpassen' : 'vollbild') + '</button></span><textarea rows="3" placeholder="Beschreiben Sie Ihren Änderungswunsch …" maxlength="20000">' + esc(textAlt) + '</textarea></label>' +
          '<div class="vs-ki-chips" aria-label="Schnellaktionen">' + aktionen + '</div>' +
          '<div class="vs-ki-felder"><label>Anwenden auf<select name="umfang">' + umfangOpt + '</select></label><label>Geräte<select name="geraet">' + geraetOpt + '</select></label>' + (stufen.length > 1 ? '<label>Modell<select name="stufe">' + stufen.map((s, j) => '<option value="' + esc(s.wert) + '"' + (j === 0 ? ' selected' : '') + '>' + esc(s.name) + '</option>').join('') + '</select></label>' : '') + '</div>' +
          (auswirkung ? '<p class="vs-ki-auswirkung">' + IK('info') + ' ' + auswirkung + '</p>' : '') +
          '<div class="vs-ki-links">' + (analyse ? (links.length ? links.join('') : '<span class="mut">Keine eindeutige Fundstelle im Quellcode – die KI sucht sie selbst.</span>') : '<span class="mut">Fundstellen werden gesucht …</span>') + '</div>') +
          (lauf ? '<div class="vs-ki-lauf"><div class="vs-ki-status"><span class="vs-ki-puls"></span><span class="vs-ki-status-text">Auftrag wird gestartet …</span></div><div class="vs-ki-ergebnis" hidden></div></div>' : '') +
        '</div>' +
        '<footer class="vs-ki-fuss"><div class="vs-ki-verbrauch mut"></div>' +
          (lauf ? '<div class="vs-ki-knoepfe"><button type="button" class="knopf klein vs-ki-weiter" hidden>Weitere Auswahl</button><button type="button" class="knopf klein vs-ki-abbrechen-lauf" data-tipp="Den laufenden Auftrag abbrechen">Auftrag abbrechen</button></div>'
                : '<div class="vs-ki-knoepfe"><button type="button" class="knopf klein vs-ki-abbrechen">Abbrechen</button><button type="button" class="knopf klein primaer vs-ki-start"' + (grund ? ' disabled data-tipp="' + esc(grund) + '"' : '') + '>Auftrag starten</button></div>') +
          (grund && !lauf ? '<p class="vs-ki-grund mut">' + esc(grund) + '</p>' : '') +
        '</footer>';
      dlg.hidden = false;
      verbrauchZeigen();
      // Ereignisse
      dlg.querySelector('.vs-ki-zu').addEventListener('click', () => { if (lauf) { schliessen(); } else { schliessen(); } });
      const alleKrumen = dlg.querySelector('[data-krumen-alle]'); if (alleKrumen) alleKrumen.addEventListener('click', () => { dlg.classList.add('alle-krumen'); alleKrumen.remove(); });
      dlg.querySelectorAll('.vs-ki-krume[data-index]').forEach(b => { b.addEventListener('click', () => senden({befehl: 'waehle', index: b.dataset.index | 0})); b.addEventListener('mouseenter', () => senden({befehl: 'hover', index: b.dataset.index | 0})); b.addEventListener('mouseleave', () => senden({befehl: 'hover', index: -1})); });
      dlg.querySelectorAll('.vs-ki-chip[data-prompt]').forEach(b => b.addEventListener('click', () => { const t = feld(); if (!t) return; t.value = b.dataset.prompt; t.focus(); const p = t.value.indexOf('…'); if (p >= 0) t.setSelectionRange(p, p + 1); }));
      const abbr = dlg.querySelector('.vs-ki-abbrechen'); if (abbr) abbr.addEventListener('click', schliessen);
      const gross = dlg.querySelector('.vs-ki-gross'); if (gross) gross.addEventListener('click', () => { const an2 = dlg.classList.toggle('gross'); gross.setAttribute('aria-pressed', an2 ? 'true' : 'false'); gross.innerHTML = IK(an2 ? 'einpassen' : 'vollbild'); gross.dataset.tipp = an2 ? 'Eingabefeld verkleinern' : 'Eingabefeld vergrößern'; begrenzen(); const t = feld(); if (t) t.focus(); });
      const start = dlg.querySelector('.vs-ki-start'); if (start) start.addEventListener('click', starten);
      const abl = dlg.querySelector('.vs-ki-abbrechen-lauf'); if (abl) abl.addEventListener('click', laufAbbrechen);
      const weiter = dlg.querySelector('.vs-ki-weiter'); if (weiter) weiter.addEventListener('click', () => { lauf = null; opt.kiAktiv = false; analyse = null; zeichnen(); analysieren(); });
      dlg.querySelector('.vs-ki-element').addEventListener('click', () => senden({befehl: 'scroll'}));
      ziehenEinrichten();
      if (!lauf && !textAlt) { const t = feld(); if (t) setTimeout(() => t.focus(), 30); }
    };

    // ---- Verbrauch (§18): bestehender Stand aus /ki/stand ----
    let stand = null, standZeit = 0;
    const verbrauchZeigen = () => {
      const z = dlg.querySelector('.vs-ki-verbrauch'); if (!z) return;
      const male = () => { if (!stand) { z.textContent = ''; return; } const kosten = analyse && analyse.kosten_schnitt ? ' · zuletzt ø ' + analyse.kosten_schnitt + ' je Auftrag' : ''; z.innerHTML = 'KI-Verbrauch ' + esc(stand.monat) + ': <strong>' + esc(stand.verbraucht) + '</strong>' + (stand.limit ? ' von ' + esc(stand.limit) + (stand.prozent != null ? ' <span class="sw-balken klein" role="progressbar" aria-valuenow="' + stand.prozent + '" aria-valuemin="0" aria-valuemax="100"><span class="' + (stand.prozent >= 90 ? 'rot' : stand.prozent >= 75 ? 'orange' : '') + '" style="width:' + stand.prozent + '%"></span></span>' : '') : ' (kein Limit)') + esc(kosten); };
      if (stand && Date.now() - standZeit < 30000) { male(); return; }
      fetch(opt.standUrl || '/ki/stand', {cache: 'no-store', credentials: 'same-origin'}).then(r => r.ok ? r.json() : null).then(d => { if (d) { stand = d; standZeit = Date.now(); } male(); }).catch(() => male());
    };

    // ---- Analyse (§21, §22): Fundstellen serverseitig, nur eindeutige ----
    const kontext = () => { const d = auswahl.kette[auswahl.index]; return {art: 'inspektor', seite: auswahl.seite, element: {tag: d.tag, label: d.label, id: d.id, classes: d.classes, text: d.text, selector: d.selector, href: d.href, src: d.src}, kette: auswahl.kette.map(k => k.tag), viewport: auswahl.viewport, device: vs.modus(), gleichartige: auswahl.gleichartige, titel: auswahl.titel, html: auswahl.html, css: auswahl.css}; };
    const csrfSetzen = c => { if (c && typeof c === 'object') { const k = Object.keys(c)[0]; if (k) csrf = {name: k, hash: c[k]}; } };
    const form = daten => { const fd = new FormData(); if (csrf) fd.append(csrf.name, csrf.hash); Object.entries(daten).forEach(([k, v]) => fd.append(k, v)); return fd; };
    const analysieren = () => {
      if (!auswahl) return; if (analyseAbbruch) analyseAbbruch.abort(); analyseAbbruch = new AbortController();
      const meins = auswahl;
      fetch(opt.analyseUrl || '/ki/inspektor/analyse', {method: 'POST', body: form({kontext: JSON.stringify(kontext())}), headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', signal: analyseAbbruch.signal})
        .then(r => r.json()).then(d => { csrfSetzen(d.csrf); if (auswahl !== meins) return; analyse = d.analyse || {}; zeichnen(); })
        .catch(e => { if (e && e.name === 'AbortError') return; if (auswahl === meins) { analyse = {}; zeichnen(); } });
    };

    // ---- Auftrag (§18): bestehender Mechanismus, nach dem Absenden nur lesen ----
    const starten = () => {
      const t = feld(); const text = t ? t.value.trim() : '';
      if (text.length < 3) { if (window.swMelden) window.swMelden('Bitte beschreiben Sie, was geändert werden soll (mindestens 3 Zeichen).', 'fehler'); if (t) t.focus(); return; }
      const umfang = (dlg.querySelector('[name=umfang]') || {}).value || 'element', geraet = (dlg.querySelector('[name=geraet]') || {}).value || 'alle', stufe = (dlg.querySelector('[name=stufe]') || {}).value || '';
      const kx = kontext(); kx.umfang = umfang; kx.geraet = geraet;
      const start = dlg.querySelector('.vs-ki-start'); if (start) start.disabled = true;
      fetch(opt.startenUrl || '/ki/starten', {method: 'POST', body: form({prompt: text, modus: 'bearbeiten', quelle: 'inspektor', stufe, kontext: JSON.stringify(kx)}), headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
        .then(r => r.json().then(d => ({ok: r.ok, d}))).then(({ok, d}) => {
          csrfSetzen(d.csrf);
          if (!ok || !d.lauf) { if (window.swMelden) window.swMelden(d.meldung || 'Der Auftrag konnte nicht gestartet werden.', 'fehler'); if (start) start.disabled = false; return; }
          lauf = {id: d.lauf, text}; opt.kiAktiv = true; zeichnen(); pollen();
        }).catch(() => { if (window.swMelden) window.swMelden('Der Auftrag konnte nicht gestartet werden (Verbindung).', 'fehler'); if (start) start.disabled = false; });
    };
    const pollen = () => {
      if (!lauf) return;
      fetch((opt.statusUrl || '/ki/status/') + encodeURIComponent(lauf.id), {cache: 'no-store', credentials: 'same-origin'}).then(r => r.ok ? r.json() : null).then(s => {
        if (!lauf) return;
        const st = dlg.querySelector('.vs-ki-status-text'), erg = dlg.querySelector('.vs-ki-ergebnis'), puls = dlg.querySelector('.vs-ki-puls');
        if (!s) { poller = setTimeout(pollen, 3000); return; }
        const fertig = ['fertig', 'fehler', 'abgebrochen'].includes(s.status);
        if (st) st.textContent = fertig ? (s.status === 'fertig' ? 'Fertig' + (s.kosten_vk ? ' · ' + s.kosten_vk : '') : (s.status === 'fehler' ? 'Fehler' : 'Abgebrochen')) : (s.status === 'wartet' ? 'Wartet auf den Start …' : ('Läuft · Schritt ' + (s.schritte || 0) + (s.letzte_aktion ? ' · ' + s.letzte_aktion : '')));
        if (fertig) {
          if (puls) puls.classList.add('aus');
          if (erg) { erg.hidden = false; erg.textContent = s.ergebnis || (s.status === 'fertig' ? 'Der Auftrag ist abgeschlossen.' : 'Der Auftrag wurde beendet, ohne ein Ergebnis zu melden.'); erg.classList.toggle('fehler', s.status !== 'fertig'); }
          const abl = dlg.querySelector('.vs-ki-abbrechen-lauf'), weiter = dlg.querySelector('.vs-ki-weiter'); if (abl) abl.hidden = true; if (weiter) weiter.hidden = false;
          opt.kiAktiv = false; stand = null; verbrauchZeigen();
          if (s.status === 'fertig' && window.swMelden) window.swMelden('KI-Auftrag abgeschlossen – die Vorschau lädt neu.', 'ok');
          return;
        }
        poller = setTimeout(pollen, 2000);
      }).catch(() => { poller = setTimeout(pollen, 4000); });
    };
    const laufAbbrechen = () => {
      if (!lauf) return;
      fetch(opt.abbrechenUrl || '/ki/abbrechen', {method: 'POST', body: form({lauf: lauf.id}), headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'}).then(r => r.json().catch(() => ({}))).then(d => { csrfSetzen(d.csrf); });
    };

    // ---- Position (§18): neben dem Element, innerhalb der Komponente, verschiebbar ----
    const positionieren = () => {
      if (!auswahl || dlg.hidden) return;
      const f = vs.iframe(), g = vs.geraet(); if (!f) return;
      const W = wurzel.getBoundingClientRect(), fr = f.getBoundingClientRect(), s = g ? g.s : 1, r = auswahl.kette[auswahl.index].rect || {x: 0, y: 0, w: 0, h: 0};
      const ex = fr.left - W.left + r.x * s, ey = fr.top - W.top + r.y * s, ew = r.w * s, eh = r.h * s;
      const dw = dlg.offsetWidth || 360, dh = dlg.offsetHeight || 420, rand = 12, oben = (vs.buehne().getBoundingClientRect().top - W.top);
      let x, y;
      if (ex + ew + rand + dw <= W.width - rand) x = ex + ew + rand;            // rechts neben dem Element
      else if (ex - rand - dw >= rand) x = ex - rand - dw;                      // links daneben
      else x = Math.max(rand, Math.min(W.width - dw - rand, ex + ew - dw));     // sonst bündig, ohne das Element zu verdecken …
      if (x === ex + ew + rand || x === ex - rand - dw) y = ey;
      else if (ey + eh + rand + dh <= W.height - rand) y = ey + eh + rand;      // … darunter
      else if (ey - rand - dh >= oben + rand) y = ey - rand - dh;               // … oder darüber
      else { x = W.width - dw - rand; y = W.height - dh - rand; }               // Notlösung: Ecke unten rechts
      y = Math.max(oben + rand, Math.min(W.height - dh - rand, y));
      dlg.style.left = Math.round(x) + 'px'; dlg.style.top = Math.round(y) + 'px';
    };
    const ziehenEinrichten = () => {
      const kopf = dlg.querySelector('.vs-ki-kopf'); if (!kopf) return;
      kopf.addEventListener('pointerdown', e => {
        if (e.target.closest('button')) return;
        const W = wurzel.getBoundingClientRect(), sx = e.clientX - dlg.offsetLeft, sy = e.clientY - dlg.offsetTop;
        const bewegen = ev => { gezogen = true; dlg.style.left = Math.max(0, Math.min(W.width - dlg.offsetWidth, ev.clientX - sx)) + 'px'; dlg.style.top = Math.max(0, Math.min(W.height - dlg.offsetHeight, ev.clientY - sy)) + 'px'; };
        const ende = () => { window.removeEventListener('pointermove', bewegen); window.removeEventListener('pointerup', ende); dlg.classList.remove('zieht'); };
        dlg.classList.add('zieht'); window.addEventListener('pointermove', bewegen); window.addEventListener('pointerup', ende); e.preventDefault();
      });
    };
    const begrenzen = () => {
      if (dlg.hidden) return;
      const W = wurzel.getBoundingClientRect(), rand = 12, dw = dlg.offsetWidth, dh = dlg.offsetHeight;
      dlg.style.maxHeight = Math.max(160, W.height - 2 * rand) + 'px';
      const x = Math.max(rand, Math.min(W.width - dw - rand, dlg.offsetLeft)), y = Math.max(rand, Math.min(W.height - dh - rand, dlg.offsetTop));
      dlg.style.left = Math.round(x) + 'px'; dlg.style.top = Math.round(y) + 'px';
    };
    new ResizeObserver(() => { if (!gezogen) positionieren(); begrenzen(); }).observe(wurzel);
    new ResizeObserver(() => begrenzen()).observe(dlg);

    return {umschalten, aktiv: () => an, schliessen, zerstoeren: () => { umschalten(false); dlg.remove(); }};
  };
})();
