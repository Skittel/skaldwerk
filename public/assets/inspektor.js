// Skaldwerk KI-Inspektor – Teil in der Anwendung (UI-Auftrag Phase 3, 20.12.2026, §15–§23).
// window.swInspektor(vs, opt): hängt sich an eine Vorschau-Komponente (vorschau.js) und zeigt den kompakten Dialog
// „Mit KI bearbeiten“ in der Vorschauseite. Nachrichten aus dem iframe werden nur mit passendem origin und source
// angenommen; sie liefern Daten, lösen aber nie selbst einen Auftrag aus. Der Auftrag läuft über den bestehenden
// Mechanismus POST /ki/starten (Kontextart „inspektor“), die Analyse über POST /ki/inspektor/analyse.
//   opt.darf      Recht „ki“ vorhanden        opt.haelt   Sitzung hält die Bearbeitung    opt.kiAktiv  ein KI-Auftrag läuft
//   opt.direkt    Recht „bearbeiten“: Reiter „Direkt“ (Phase B, 22.12.2026) – Text, Verlinkung, Bild, Tag, Gestaltung ohne KI über POST /visueller-editor/element|speichern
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
    // Reiter (Phase B): „direkt“ oder „ki“ – gemerkt; Direkt-Daten je Auswahl; der Direkt-Bereich ist ein eigener Knoten, damit Eingaben ein Neuzeichnen überleben
    const REITER_KEY = 'sw-ve-reiter';
    let reiter = (opt.direkt && (!opt.darf || (localStorage.getItem(REITER_KEY) || 'direkt') === 'direkt')) ? 'direkt' : 'ki', direkt = null, direktAbbruch = null, dkNode = null, dkSchluessel = '', nachSpeichern = false, bilderListe = null;
    let origin = null; try { origin = new URL(vs.url()).origin; } catch (e) { return null; }
    const wurzel = typeof vs.wurzel === "function" ? vs.wurzel() : vs.wurzel, knopf = typeof vs.kiKnopf === "function" ? vs.kiKnopf() : vs.kiKnopf;
    const dlg = el('section', 'vs-ki-dialog'); dlg.hidden = true; dlg.setAttribute('role', 'dialog'); dlg.setAttribute('aria-label', 'Element bearbeiten'); wurzel.append(dlg);

    // solange das iframe noch about:blank zeigt (contentDocument erreichbar), gibt es keinen Empfänger – „bereit“ holt den Befehl nach
    const senden = msg => { const f = vs.iframe(); if (!f || !f.contentWindow) return; try { if (f.contentDocument) return; } catch (e) {} msg.skaldwerk = 'inspektor'; try { f.contentWindow.postMessage(msg, origin); } catch (e) {} };
    const umschalten = zustand => {
      an = zustand === undefined ? !an : !!zustand;
      if (knopf) { knopf.classList.toggle('aktiv', an); knopf.setAttribute('aria-pressed', an ? 'true' : 'false'); const lbl = knopf.querySelector('span'); if (lbl) lbl.textContent = an ? 'KI-Bearbeitung beenden' : 'Mit KI bearbeiten'; knopf.dataset.tipp = an ? 'Elementauswahl beenden (Esc)' : 'Wählen Sie direkt auf Ihrer Website einen Text, ein Bild oder einen anderen Bereich aus und beschreiben Sie die gewünschte Änderung.'; }
      vs.hinweis(HINWEIS, an && !auswahl);
      if (an) senden({befehl: 'an', selector: auswahl ? auswahl.kette[auswahl.index].selector : ''}); else { senden({befehl: 'aus'}); schliessen(); }
    };
    let textMerker = '';
    const schliessen = () => { const t = feld(); if (t && t.value.trim()) textMerker = t.value; dlg.hidden = true; auswahl = null; analyse = null; direkt = null; dkNode = null; dkSchluessel = ''; if (direktAbbruch) { direktAbbruch.abort(); direktAbbruch = null; } if (analyseAbbruch) { analyseAbbruch.abort(); analyseAbbruch = null; } if (poller) { clearTimeout(poller); poller = null; } lauf = null; gezogen = false; if (an) vs.hinweis(HINWEIS, true); };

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
        if (!gleicheStelle || nachSpeichern) { nachSpeichern = false; analyse = null; direkt = null; dkNode = null; dkSchluessel = ''; zeichnen(); analysieren(); if (opt.direkt) elementLaden(); } else { zeichnen(); }
        if (!gezogen) positionieren();
        vs.hinweis(HINWEIS, false);
      }
    });
    document.addEventListener('keydown', e => { if (an && e.key === 'Escape' && !e.defaultPrevented && !dlg.hidden && !lauf) { e.preventDefault(); schliessen(); senden({befehl: 'abwaehlen'}); } }); // Esc schließt nur den Dialog, der Bearbeitungsmodus bleibt

    // ---- Dialog ----
    const feld = () => dlg.querySelector('.vs-ki-frage textarea'); // nur das KI-Feld, nicht das Textfeld des Reiters „Direkt“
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
        '<header class="vs-ki-kopf"><span class="vs-ki-griff" aria-hidden="true">' + IK('mehr') + '</span><h2>' + IK('visuell') + ' Element bearbeiten</h2><button type="button" class="ikon vs-ki-zu" aria-label="Schließen" data-tipp="Schließen">' + IK('zu') + '</button></header>' +
        '<div class="vs-ki-inhalt">' +
          '<nav class="vs-ki-pfad" aria-label="Hierarchie">' + pfad + '</nav>' +
          '<div class="vs-ki-element"><div class="vs-ki-typ">' + esc(d.label) + '<span class="vs-ki-tech" data-tipp="' + esc('HTML-Element <' + d.tag + '>' + (d.id ? ', ID ' + d.id : '') + (d.classes.length ? ', Klassen: ' + d.classes.join(' ') : '')) + '">‹' + esc(d.tag) + '›</span></div>' + (d.text ? '<div class="vs-ki-auszug">„' + esc(d.text.length > 140 ? d.text.slice(0, 139) + '…' : d.text) + '“</div>' : (d.src ? '<div class="vs-ki-auszug mut">' + esc(d.src) + '</div>' : '')) + '</div>' +
          (opt.direkt && opt.darf && !lauf ? '<div class="vs-ki-reiter" role="tablist"><button type="button" role="tab" data-reiter="direkt" aria-selected="' + (reiter === 'direkt') + '">Direkt</button><button type="button" role="tab" data-reiter="ki" aria-selected="' + (reiter === 'ki') + '">Mit KI</button></div>' : '') +
          (opt.direkt && !lauf ? '<div class="vs-dk-halter nur-direkt"></div>' : '') +
          (lauf || !opt.darf ? '' :
          '<div class="nur-ki">' +
          '<label class="vs-ki-frage"><span class="vs-ki-frage-kopf">Was möchten Sie ändern?<button type="button" class="ikon vs-ki-gross" data-tipp="Eingabefeld vergrößern" aria-label="Eingabefeld vergrößern" aria-pressed="' + (dlg.classList.contains('gross') ? 'true' : 'false') + '">' + IK(dlg.classList.contains('gross') ? 'einpassen' : 'vollbild') + '</button></span><textarea rows="3" placeholder="Beschreiben Sie Ihren Änderungswunsch …" maxlength="20000">' + esc(textAlt) + '</textarea></label>' +
          '<div class="vs-ki-chips" aria-label="Schnellaktionen">' + aktionen + '</div>' +
          '<div class="vs-ki-felder"><label>Anwenden auf<select name="umfang">' + umfangOpt + '</select></label><label>Geräte<select name="geraet">' + geraetOpt + '</select></label>' + (stufen.length > 1 ? '<label>Modell<select name="stufe">' + stufen.map((s, j) => '<option value="' + esc(s.wert) + '"' + (j === 0 ? ' selected' : '') + '>' + esc(s.name) + '</option>').join('') + '</select></label>' : '') + '</div>' +
          '</div>') +
          (lauf ? '' : (auswirkung ? '<p class="vs-ki-auswirkung">' + IK('info') + ' ' + auswirkung + '</p>' : '') +
          '<div class="vs-ki-links">' + (analyse ? (links.length ? links.join('') : '<span class="mut">Keine eindeutige Fundstelle im Quellcode' + (opt.darf ? ' – die KI sucht sie selbst.' : '.') + '</span>') : '<span class="mut">Fundstellen werden gesucht …</span>') + '</div>') +
          (lauf ? '<div class="vs-ki-lauf"><div class="vs-ki-status"><span class="vs-ki-puls"></span><span class="vs-ki-status-text">Auftrag wird gestartet …</span></div><div class="vs-ki-ergebnis" hidden></div></div>' : '') +
        '</div>' +
        '<footer class="vs-ki-fuss"><div class="vs-ki-verbrauch mut nur-ki"></div>' +
          (!lauf && opt.direkt ? '<div class="vs-ki-knoepfe nur-direkt"><button type="button" class="knopf klein vs-dk-abbrechen">Abbrechen</button><button type="button" class="knopf klein primaer vs-dk-speichern"' + (direktGrund() ? ' disabled data-tipp="' + esc(direktGrund()) + '"' : '') + '>Speichern</button></div>' + (direktGrund() ? '<p class="vs-ki-grund mut nur-direkt">' + esc(direktGrund()) + '</p>' : '') : '') +
          (lauf ? '<div class="vs-ki-knoepfe"><button type="button" class="knopf klein vs-ki-weiter" hidden>Weitere Auswahl</button><button type="button" class="knopf klein vs-ki-abbrechen-lauf" data-tipp="Den laufenden Auftrag abbrechen">Auftrag abbrechen</button></div>'
                : (opt.darf ? '<div class="vs-ki-knoepfe nur-ki"><button type="button" class="knopf klein vs-ki-abbrechen">Abbrechen</button><button type="button" class="knopf klein primaer vs-ki-start"' + (grund ? ' disabled data-tipp="' + esc(grund) + '"' : '') + '>Auftrag starten</button></div>' : '')) +
          (grund && !lauf && opt.darf ? '<p class="vs-ki-grund mut nur-ki">' + esc(grund) + '</p>' : '') +
        '</footer>';
      dlg.hidden = false;
      reiterAnwenden();
      verbrauchZeigen();
      const halter = dlg.querySelector('.vs-dk-halter');
      if (halter) { const schl = auswahl.seite + '|' + d.selector; if (!dkNode || dkSchluessel !== schl) { dkSchluessel = schl; dkNode = el('div', 'vs-dk'); direktZeichnen(); } halter.append(dkNode); }
      dlg.querySelectorAll('[data-reiter]').forEach(b => b.addEventListener('click', () => { reiter = b.dataset.reiter; try { localStorage.setItem(REITER_KEY, reiter); } catch (e) {} reiterAnwenden(); }));
      const dkAbbr = dlg.querySelector('.vs-dk-abbrechen'); if (dkAbbr) dkAbbr.addEventListener('click', () => { schliessen(); senden({befehl: 'abwaehlen'}); });
      const dkSp = dlg.querySelector('.vs-dk-speichern'); if (dkSp) dkSp.addEventListener('click', direktSpeichern);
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
      if (!lauf && !textAlt && reiter === 'ki') { const t = feld(); if (t) setTimeout(() => t.focus(), 30); }
    };
    const reiterAnwenden = () => { const dk = reiter === 'direkt' && opt.direkt && !lauf; dlg.classList.toggle('reiter-direkt', dk); dlg.classList.toggle('reiter-ki', !dk); dlg.querySelectorAll('[data-reiter]').forEach(b => b.setAttribute('aria-selected', b.dataset.reiter === (dk ? 'direkt' : 'ki') ? 'true' : 'false')); if (!gezogen) positionieren(); };
    const direktGrund = () => !opt.direkt ? 'Dafür fehlt das Recht „bearbeiten“.' : (opt.kiAktiv && !lauf ? 'Ein KI-Auftrag wird gerade ausgeführt.' : (!opt.haelt ? 'Sie halten die Bearbeitung nicht – erst „Bearbeitung übernehmen“.' : (direkt && direkt.fertig && !direkt.element ? 'Keine eindeutige Fundstelle im Quellcode.' : '')));

    // ---- Reiter „Direkt“ (Phase B, 22.12.2026): Ist-Werte laden, Felder zeigen, Änderung speichern ----
    const kompaktKontext = () => { const d = auswahl.kette[auswahl.index]; return {art: 'inspektor', seite: auswahl.seite, element: {tag: d.tag, label: d.label, id: d.id, classes: d.classes, text: d.text, selector: d.selector, href: d.href, src: d.src}}; };
    const elementLaden = () => {
      if (!auswahl) return; if (direktAbbruch) direktAbbruch.abort(); direktAbbruch = new AbortController();
      const meins = auswahl; direkt = {fertig: false};
      fetch(opt.elementUrl || '/visueller-editor/element', {method: 'POST', body: form({kontext: JSON.stringify(kompaktKontext())}), headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', signal: direktAbbruch.signal})
        .then(r => r.json()).then(d => { csrfSetzen(d.csrf); if (auswahl !== meins) return; direkt = {fertig: true, element: d.element || null, quelle: d.quelle || null, sha256: d.sha256 || '', tags: d.tags || null, fehler: d.ok === false ? (d.meldung || 'Fehler') : ''}; direktZeichnen(); fussAktualisieren(); })
        .catch(e => { if (e && e.name === 'AbortError') return; if (auswahl === meins) { direkt = {fertig: true, element: null, fehler: 'Verbindung fehlgeschlagen.'}; direktZeichnen(); fussAktualisieren(); } });
    };
    const fussAktualisieren = () => { const b = dlg.querySelector('.vs-dk-speichern'); if (!b) return; const g = direktGrund(); b.disabled = !!g; if (g) b.dataset.tipp = g; else delete b.dataset.tipp; const p = dlg.querySelector('.vs-ki-grund.nur-direkt'); if (p) p.textContent = g; };
    const hex = v => { const m = /^rgba?\((\d+)[,\s]+(\d+)[,\s]+(\d+)(?:[,\s\/]+([\d.]+))?\)$/.exec(String(v || '').trim()); if (!m) return /^#[0-9a-f]{6}$/i.test(v) ? v : ''; if (m[4] !== undefined && parseFloat(m[4]) === 0) return ''; return '#' + [m[1], m[2], m[3]].map(n => (+n).toString(16).padStart(2, '0')).join(''); };
    const direktZeichnen = () => {
      if (!dkNode || !auswahl) return;
      const d = auswahl.kette[auswahl.index], css = auswahl.css || {};
      if (!direkt || !direkt.fertig) { dkNode.innerHTML = '<p class="mut">Element wird im Quellcode gesucht …</p>'; return; }
      const e = direkt.element;
      if (!e) { dkNode.innerHTML = '<p class="vs-ki-auswirkung">' + IK('info') + ' ' + esc(direkt.fehler || (d.tag === 'body' ? 'Die ganze Seite lässt sich hier nicht direkt ändern – wählen Sie ein einzelnes Element.' : 'Dieses Element ist im Quellcode nicht eindeutig zu finden. Ändern Sie es ' + (opt.darf ? 'über „Mit KI“ oder ' : '') + 'im Editor.')) + '</p>'; return; }
      const stilIst = e.stil || {}, farbe = stilIst.color || hex(css.color), hinter = stilIst['background-color'] || hex(css['background-color']), groesse = stilIst['font-size'] || (css['font-size'] ? Math.round(parseFloat(css['font-size'])) + 'px' : ''), schrift = stilIst['font-family'] || String(css['font-family'] || '').split(',')[0].replace(/["']/g, '').trim(), fett = stilIst['font-weight'] || (parseInt(css['font-weight'], 10) >= 600 ? 'bold' : 'normal'), ausr = stilIst['text-align'] || (['left', 'center', 'right', 'justify'].includes(css['text-align']) ? css['text-align'] : 'left');
      const gross = !e.einfach && e.innen.length > 1500, nurBild = e.tag !== 'img' && !!e.bild && e.innen.replace(/<img\b[^>]*>/i, '').trim() === ''; // Link/Bereich, der nur ein Bild enthält: kein HTML-Textfeld
      let h = '';
      if (e.tag !== 'img' && !gross && !nurBild) h += '<label class="vs-dk-feld"><span>Text' + (e.einfach ? '' : ' <em class="mut">(enthält Formatierung – HTML)</em>') + '</span><textarea name="text" rows="' + (e.einfach ? 3 : 5) + '" data-modus="' + (e.einfach ? 'text' : 'html') + '" data-ist="' + esc(e.einfach ? e.text : e.innen) + '">' + esc(e.einfach ? e.text : e.innen) + '</textarea></label>';
      else if (gross) h += '<p class="mut">Dieser Bereich enthält viel Inhalt – ändern Sie Texte bitte am einzelnen Element darin.</p>';
      if (e.tag === 'a') h += '<label class="vs-dk-feld"><span>Verlinkung (Ziel)</span><input type="text" name="href" value="' + esc(e.href) + '" data-ist="' + esc(e.href) + '" placeholder="/seite.html oder https://…"></label><label class="vs-dk-kreuz"><input type="checkbox" name="target"' + (e.target === '_blank' ? ' checked' : '') + ' data-ist="' + (e.target === '_blank' ? '1' : '0') + '"> In neuem Tab öffnen</label>';
      const bild = e.tag === 'img' ? {src: e.src, alt: e.alt} : (e.bild || null); // auch das einzige Bild in einem Link/Bereich ist austauschbar
      if (bild) { h += '<div class="vs-dk-feld"><span>Bild' + (e.tag !== 'img' ? ' <em class="mut">(im Element)</em>' : '') + '</span><div class="vs-dk-bild"><img class="vs-dk-vorschau" alt="" src="' + esc(bildUrl(bild.src)) + '"><div class="vs-dk-bild-rechts">' + (window.swGalerie ? '<button type="button" class="knopf klein vs-dk-bildwahl">' + IK('bilder') + ' Anderes Bild wählen …</button>' : '') + '<input type="text" name="src" value="' + esc(bild.src) + '" data-ist="' + esc(bild.src) + '" placeholder="/bilder/name.jpg" aria-label="Bilddatei"></div></div></div><label class="vs-dk-feld"><span>Alternativtext</span><input type="text" name="alt" value="' + esc(bild.alt) + '" data-ist="' + esc(bild.alt) + '"></label>'; }
      if (e.wechselbar && direkt.tags) h += '<label class="vs-dk-feld"><span>HTML-Element</span><select name="tag" data-ist="' + esc(e.tag) + '">' + Object.entries(direkt.tags).map(([k, v]) => '<option value="' + k + '"' + (k === e.tag ? ' selected' : '') + '>' + esc(v) + ' ‹' + k + '›</option>').join('') + '</select></label>';
      // Gestaltung nur mit dem, was zum Element passt (Stefan, 22.12.2026): Text → Schrift, Bild → Breite/Ecken, Bereich → Hintergrund/Abstand
      const artBild = /^(img|picture|svg|video|canvas|iframe)$/.test(e.tag), artBereich = /^(div|section|header|footer|nav|main|article|aside|ul|ol|form|figure|table|tr|body|hr)$/.test(e.tag) && !(e.einfach && e.text);
      const farbFeld = (name, titel, wert, leer) => '<label><span>' + titel + '</span><span class="vs-dk-farbe"><input type="color" name="' + name + '" value="' + esc(hex(wert) || leer) + '" data-ist="' + esc(hex(wert) || leer) + '"><button type="button" class="vs-dk-leer" data-feld="' + name + '" data-tipp="Eigene Farbe entfernen (wie Vorlage)">×</button></span></label>';
      const textFeld = (name, titel, wert, platzhalter) => '<label><span>' + titel + '</span><input type="text" name="' + name + '" value="' + esc(wert) + '" data-ist="' + esc(wert) + '" placeholder="' + esc(platzhalter) + '"></label>';
      const wahlFeld = (name, titel, wert, optionen) => '<label><span>' + titel + '</span><select name="' + name + '" data-ist="' + esc(wert) + '">' + optionen.map(o => '<option value="' + o[0] + '"' + (o[0] === wert ? ' selected' : '') + '>' + o[1] + '</option>').join('') + '</select></label>';
      const AUSR = [['left', 'Links'], ['center', 'Zentriert'], ['right', 'Rechts'], ['justify', 'Blocksatz']];
      let felder = [];
      if (artBild) {
        felder = [textFeld('width', 'Breite', stilIst.width || '', css.width ? 'derzeit ' + Math.round(parseFloat(css.width)) + 'px' : 'z. B. 50% oder 320px'), textFeld('border-radius', 'Eckenrundung', stilIst['border-radius'] || '', css['border-radius'] && parseFloat(css['border-radius']) ? 'derzeit ' + css['border-radius'] : 'z. B. 12px')];
      } else if (artBereich) {
        felder = [farbFeld('background-color', 'Hintergrund', hinter, '#ffffff'), farbFeld('color', 'Textfarbe', farbe, '#000000'), textFeld('padding', 'Innenabstand', stilIst.padding || '', css.padding ? 'derzeit ' + css.padding : 'z. B. 24px'), wahlFeld('text-align', 'Ausrichtung', ausr, AUSR)];
      } else {
        felder = [farbFeld('color', 'Textfarbe', farbe, '#000000'), farbFeld('background-color', 'Hintergrund', hinter, '#ffffff'), textFeld('font-size', 'Schriftgröße', groesse, 'z. B. 18px'), textFeld('font-family', 'Schriftart', schrift, 'z. B. Georgia'), wahlFeld('font-weight', 'Schriftstärke', fett === '700' ? 'bold' : fett, [['normal', 'Normal'], ['bold', 'Fett']]), wahlFeld('text-align', 'Ausrichtung', ausr, AUSR)];
        if (e.tag === 'a' || e.tag === 'button') felder.push(textFeld('border-radius', 'Eckenrundung', stilIst['border-radius'] || '', css['border-radius'] && parseFloat(css['border-radius']) ? 'derzeit ' + css['border-radius'] : 'z. B. 8px'));
      }
      h += '<details class="vs-dk-gestaltung"' + (Object.keys(stilIst).length ? ' open' : '') + '><summary>Gestaltung <span class="mut">(nur dieses Element)</span></summary><div class="vs-dk-raster">' + felder.join('') +
        '</div><p class="mut vs-dk-hinweis">Nur geänderte Felder werden übernommen; Gestaltung landet als Inline-Stil an diesem Element' + (opt.darf ? ' – für alle gleichartigen Elemente nutzen Sie „Mit KI“.' : '.') + '</p></details>';
      dkNode.innerHTML = h;
      dkNode.querySelectorAll('.vs-dk-leer').forEach(b => b.addEventListener('click', () => { const i = dkNode.querySelector('[name="' + b.dataset.feld + '"]'); if (i) { i.dataset.leer = '1'; i.value = b.dataset.feld === 'color' ? '#000000' : '#ffffff'; i.classList.add('leer'); } }));
      dkNode.querySelectorAll('input[type=color]').forEach(i => i.addEventListener('input', () => { delete i.dataset.leer; i.classList.remove('leer'); }));
      const srcFeld = dkNode.querySelector('[name=src]'), vorschauBild = dkNode.querySelector('.vs-dk-vorschau'), bildwahl = dkNode.querySelector('.vs-dk-bildwahl');
      if (srcFeld && vorschauBild) srcFeld.addEventListener('change', () => { vorschauBild.src = bildUrl(srcFeld.value.trim()); });
      if (bildwahl) bildwahl.addEventListener('click', () => bildwahlOeffnen(pfad => { srcFeld.value = '/' + pfad; vorschauBild.src = bildUrl(srcFeld.value); }));
      const t = dkNode.querySelector('textarea'); if (t && reiter === 'direkt') setTimeout(() => t.focus(), 30);
    };
    // Bild-URL für die kleine Vorschau: eigene Dateien über /datei/laden (Editor-Host), fremde Adressen direkt
    const bildUrl = src => { src = String(src || '').trim(); if (!src) return ''; if (/^(https?:|data:)/i.test(src)) return src; let p = src; try { p = new URL(src, 'https://x/' + String(auswahl ? auswahl.seite : '/').replace(/^\/+/, '')).pathname; } catch (e) {} return '/datei/laden?pfad=' + encodeURIComponent(p.replace(/^\/+/, '').split('?')[0]); };
    let bildDialog = null, bildGalerie = null, bildFertig = null;
    const bildwahlOeffnen = fertig => {
      if (!window.swGalerie) return; bildFertig = fertig;
      if (!bildDialog) {
        bildDialog = document.createElement('dialog'); bildDialog.className = 'bl-dialog dialog-bilder vs-dk-dialog';
        bildDialog.innerHTML = '<div class="dialog-bilder-kopf"><h4>Bild auswählen</h4><label class="bl-suche">' + IK('suche') + '<input type="search" placeholder="Suchen …" aria-label="Bilder suchen"></label></div><div class="bl-galerie-flaeche dialog-bilder-galerie"><div class="bk-leer">Lädt …</div></div><div class="dialog-bilder-fuss"><span class="mut vs-dk-bw-text">Klicken Sie auf ein Bild.</span><button type="button" class="knopf klein vs-dk-bw-abbrechen">Abbrechen</button><button type="button" class="knopf klein primaer vs-dk-bw-ok" disabled>Übernehmen</button></div>';
        document.body.append(bildDialog);
        const ok = bildDialog.querySelector('.vs-dk-bw-ok'), txt = bildDialog.querySelector('.vs-dk-bw-text');
        bildGalerie = window.swGalerie(bildDialog.querySelector('.dialog-bilder-galerie'), {auswahl: true, nurAuswahl: true, aktionen: false, leer: 'Noch keine Bilder. In der Bilderverwaltung lassen sich Bilder hochladen oder erstellen.', auswahlGeaendert: a => { ok.disabled = a.length === 0; txt.textContent = a.length > 1 ? 'Das zuletzt angeklickte Bild wird übernommen.' : (a.length ? a[0] : 'Klicken Sie auf ein Bild.'); }});
        bildDialog.querySelector('.bl-suche input').addEventListener('input', function () { bildGalerie.suchen(this.value); });
        bildDialog.querySelector('.vs-dk-bw-abbrechen').addEventListener('click', () => bildDialog.close());
        ok.addEventListener('click', () => { const a = bildGalerie.auswahl(); bildDialog.close(); if (a.length && bildFertig) bildFertig(a[a.length - 1]); });
        bildDialog.addEventListener('keydown', e => e.stopPropagation()); // Esc schließt nur die Bildauswahl, nicht den Elementdialog
      }
      bildGalerie.auswahlLeeren();
      fetch('/bilder/liste', {cache: 'no-store', credentials: 'same-origin'}).then(r => r.json()).then(d => bildGalerie.setzen((d.bilder || []).filter(b => !b.entwurf))).catch(() => { bildDialog.querySelector('.dialog-bilder-galerie').innerHTML = '<div class="bk-leer">Die Bilder konnten nicht geladen werden.</div>'; });
      bildDialog.showModal();
    };
    const direktAenderungen = () => {
      const a = {}, stil = {};
      dkNode.querySelectorAll('[name]').forEach(f => {
        const n = f.getAttribute('name'), ist = f.dataset.ist !== undefined ? f.dataset.ist : null;
        if (n === 'target') { const w = f.checked ? '1' : '0'; if (w !== ist) a.target = f.checked ? '_blank' : ''; return; }
        if (f.type === 'color' && f.dataset.leer === '1') { stil[n] = ''; return; }
        const w = f.value; if (ist !== null && w === ist) return;
        if (n === 'text') a.text = {modus: f.dataset.modus || 'text', wert: w};
        else if (['href', 'src', 'alt', 'tag'].includes(n)) a[n] = w;
        else stil[n] = w.trim();
      });
      if (Object.keys(stil).length) a.stil = stil;
      return a;
    };
    const direktSpeichern = () => {
      if (!auswahl || !direkt || !direkt.element || direktGrund()) return;
      const a = direktAenderungen();
      if (!Object.keys(a).length) { if (window.swMelden) window.swMelden('Nichts geändert.', 'ok'); return; }
      const b = dlg.querySelector('.vs-dk-speichern'); if (b) b.disabled = true;
      const tagWechsel = !!a.tag;
      fetch(opt.speichernUrl || '/visueller-editor/speichern', {method: 'POST', body: form({kontext: JSON.stringify(kompaktKontext()), aenderungen: JSON.stringify(a), sha256: direkt.sha256 || ''}), headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
        .then(r => r.json().then(d => ({ok: r.ok, d}))).then(({ok, d}) => {
          csrfSetzen(d.csrf);
          if (!ok || !d.ok) { if (window.swMelden) window.swMelden(d.meldung || 'Speichern fehlgeschlagen.', 'fehler'); if (b) b.disabled = false; if (d.konflikt) { direkt = null; elementLaden(); } return; }
          if (window.swMelden) window.swMelden(d.meldung || 'Gespeichert.', 'ok');
          if (d.unveraendert) { if (b) b.disabled = false; return; }
          if (tagWechsel) { schliessen(); senden({befehl: 'abwaehlen'}); } else nachSpeichern = true;
          vs.aktualisieren();
        }).catch(() => { if (window.swMelden) window.swMelden('Speichern fehlgeschlagen (Verbindung).', 'fehler'); if (b) b.disabled = false; });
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
