// Editor (Modernisierung, Auftrag Stefan 20.12.2026): Dateibaum, Tabs, CodeMirror 5, Speichern mit Versionsabgleich,
// Suche in der Datei, SSI-/Verweis-Vorschau, Farbfelder, Statuszeile, Dark Mode, Tastenkürzel, Werkzeugbereich.
// Aufbau: Hilfen → Layout → Dialoge/Menü → Baum → Tabs → Code → Suche → Einblendungen → Farben → Speichern → Hochladen → Seite → Tasten.
(() => {
  'use strict';
  const raum = document.getElementById('raum'); if (!raum || !raum.classList.contains('ed')) return;
  const $ = id => document.getElementById(id);
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const D = raum.dataset;
  const KANN = {schreiben: D.schreiben === '1', hochladen: D.hochladen === '1', ki: D.ki === '1'};
  const daten = JSON.parse(($('ed-daten') || {}).textContent || '{}');
  const KEY = 'sw-ed-' + (D.webseite || '') + '-' + (D.benutzer || '');
  const Speicher = {
    lese(k, std) { try { const v = localStorage.getItem(k); return v === null ? std : JSON.parse(v); } catch (e) { return std; } },
    schreibe(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} },
    weg(k) { try { localStorage.removeItem(k); } catch (e) {} }
  };
  const groesse = b => b < 1024 ? b + ' B' : b < 1048576 ? (b / 1024).toFixed(1).replace('.', ',') + ' KB' : (b / 1048576).toFixed(1).replace('.', ',') + ' MB';
  const endung = p => { const n = p.split('/').pop(), i = n.lastIndexOf('.'); return i > 0 ? n.slice(i + 1).toLowerCase() : ''; };
  const ordnerVon = p => p.includes('/') ? p.slice(0, p.lastIndexOf('/')) : '';
  const nameVon = p => p.split('/').pop();
  const BILD = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'bmp'];
  const typVon = (pfad, ordner) => {
    if (ordner) return 'ordner';
    const e = endung(pfad);
    if (e === 'html' || e === 'htm') return 'html';
    if (e === 'css') return 'css';
    if (e === 'js' || e === 'mjs') return 'js';
    if (e === 'json' || e === 'webmanifest' || e === 'map') return 'json';
    if (e === 'svg') return 'svg';
    if (BILD.includes(e)) return 'bild';
    if (e === 'xml' || e === 'rss' || e === 'atom') return 'xml';
    return 'text';
  };
  // Sprache für CodeMirror und die Farberkennung
  const sprachen = {html: 'htmlmixed', htm: 'htmlmixed', xml: 'xml', svg: 'xml', rss: 'xml', atom: 'xml', css: 'css', js: 'javascript', mjs: 'javascript', json: {name: 'javascript', json: true}, map: {name: 'javascript', json: true}, webmanifest: {name: 'javascript', json: true}, md: 'markdown', yml: 'yaml', yaml: 'yaml', toml: 'toml', ini: 'properties', htaccess: 'properties', txt: 'text/plain'};
  const modusVon = pfad => sprachen[endung(pfad)] || 'text/plain';
  const sprachName = pfad => ({html: 'HTML', htm: 'HTML', css: 'CSS', js: 'JavaScript', mjs: 'JavaScript', json: 'JSON', webmanifest: 'JSON', map: 'JSON', xml: 'XML', svg: 'SVG', rss: 'RSS', atom: 'Atom', md: 'Markdown', yml: 'YAML', yaml: 'YAML', toml: 'TOML', txt: 'Text', csv: 'CSV', ini: 'INI', htaccess: 'htaccess', vtt: 'WebVTT', srt: 'SRT'})[endung(pfad)] || (endung(pfad) ? endung(pfad).toUpperCase() : 'Text');
  // Typ-Icons (farbige Strich-Icons, Auftrag: Ordner ockergelb, HTML orange, CSS blau, JS dunkelgelb, JSON violett, Bilder grün, SVG türkis, XML orangebraun, Text grau)
  const FARBE = {ordner: '#C9A227', html: '#E8590C', css: '#1C7ED6', js: '#B8860B', json: '#7048E8', bild: '#2F9E44', svg: '#0CA678', xml: '#B45309', text: '#868E96'};
  const PFADE = {
    ordner: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
    'ordner-auf': '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v1H7l-3 8"/><path d="M3 7v11a2 2 0 0 0 2 2h12l4-9H8"/>',
    html: '<path d="m4 3 1.5 16L12 21l6.5-2L20 3z"/><path d="M8 7h8l-.5 6H9l.2 2.5 2.8.8 2.8-.8.2-2"/>',
    css: '<path d="m4 3 1.5 16L12 21l6.5-2L20 3z"/><path d="M8 7h8l-.4 4H9.5l.3 3 2.2.6 2.2-.6"/>',
    js: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M10 9v6a2 2 0 0 1-2 2"/><path d="M13.5 16c.5.6 1.1 1 1.9 1 1.2 0 1.9-.6 1.9-1.4 0-1.9-3.8-.9-3.8-3 0-.9.8-1.6 1.9-1.6.8 0 1.4.3 1.8.9"/>',
    json: '<path d="M8 4c-2 0-3 1-3 3v2c0 1.5-.7 2.5-2 3 1.3.5 2 1.5 2 3v2c0 2 1 3 3 3"/><path d="M16 4c2 0 3 1 3 3v2c0 1.5.7 2.5 2 3-1.3.5-2 1.5-2 3v2c0 2-1 3-3 3"/>',
    bild: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
    svg: '<circle cx="12" cy="12" r="3"/><path d="M12 3v6M12 15v6M3 12h6M15 12h6"/><path d="m5.6 5.6 2.2 2.2M16.2 16.2l2.2 2.2M5.6 18.4l2.2-2.2M16.2 7.8l2.2-2.2"/>',
    xml: '<path d="m8 8-4 4 4 4"/><path d="m16 8 4 4-4 4"/><path d="m14 5-4 14"/>',
    text: '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>'
  };
  const ikon = (typ, g, extra) => '<svg class="typ-ikon" viewBox="0 0 24 24" width="' + (g || 16) + '" height="' + (g || 16) + '" fill="none" stroke="' + (FARBE[typ === 'ordner-auf' ? 'ordner' : typ] || FARBE.text) + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' + (extra || '') + '>' + (PFADE[typ] || PFADE.text) + '</svg>';
  const uiIkon = {kopie: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>', liste: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h10"/></svg>', 
    zu: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>',
    mehr: '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="19" cy="12" r="1.7"/></svg>',
    pfeil: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>'
  };

  // ---- CSRF und fetch ----
  let csrf = {name: D.csrfName, hash: D.csrfHash};
  const csrfSetzen = c => { if (!c) return; Object.entries(c).forEach(([n, v]) => { csrf = {name: n, hash: v}; document.querySelectorAll('input[name="' + n + '"]').forEach(i => { i.value = v; }); }); };
  const api = {
    async get(url) {
      let r, d = null;
      try { r = await fetch(url, {cache: 'no-store', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}); try { d = await r.json(); } catch (e) {} } catch (e) { return {r: null, d: {ok: false, meldung: 'Keine Verbindung zum Server.'}}; }
      if (d && d.csrf) csrfSetzen(d.csrf);
      return {r, d: d || {ok: false, meldung: 'Keine Antwort vom Server.'}};
    },
    async post(url, felder, init) {
      const fd = felder instanceof FormData ? felder : new FormData();
      if (!(felder instanceof FormData)) Object.entries(felder || {}).forEach(([k, v]) => { if (Array.isArray(v)) v.forEach(x => fd.append(k, x)); else if (v !== undefined && v !== null) fd.append(k, v); });
      fd.set(csrf.name, csrf.hash);
      let r, d = null;
      try { r = await fetch(url, Object.assign({method: 'POST', body: fd, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}, init || {})); try { d = await r.json(); } catch (e) {} } catch (e) { if (e && e.name === 'AbortError') return {r: null, d: {ok: false, abgebrochen: true}}; return {r: null, d: {ok: false, meldung: 'Keine Verbindung zum Server – bitte erneut versuchen.'}}; }
      if (d && d.csrf) csrfSetzen(d.csrf);
      if (!d && r && r.status === 403) d = {ok: false, meldung: 'Die Sitzung ist abgelaufen oder das Formular veraltet. Bitte Seite neu laden.'};
      return {r, d: d || {ok: false, meldung: 'Keine Antwort vom Server.'}};
    }
  };

  // ---- Meldungen (kurz unten links) ----
  const statusLinks = $('ed-status-links'), statusRechts = $('ed-status-rechts');
  let meldungTimer = null;
  const melden = (text, art) => {
    let t = $('ed-toast'); if (!t) { t = document.createElement('div'); t.id = 'ed-toast'; t.className = 'ed-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.textContent = text; t.className = 'ed-toast ' + (art || 'ok') + ' da';
    clearTimeout(meldungTimer); meldungTimer = setTimeout(() => t.classList.remove('da'), art === 'fehler' ? 6000 : 3200);
  };

  // ---- Layout: drei Spalten, Griffe, Ein-/Ausblenden, Maximieren ----
  const Layout = (() => {
    const MIN_BAUM = 180, MIN_CODE = 400, MIN_SEITE = 360, STD_BAUM = 240;
    const layout = Object.assign({baum: true, seite: true, maxi: false}, Speicher.lese(KEY + '-layout', {}));
    const anwenden = () => {
      raum.classList.toggle('ohne-baum', !layout.baum || layout.maxi);
      raum.classList.toggle('ohne-seite', !layout.seite || layout.maxi);
      raum.classList.toggle('maxi', layout.maxi);
      const kb = document.querySelector('[data-befehl="baum"]'), ks = document.querySelector('[data-befehl="seite"]'), km = document.querySelector('[data-befehl="maximieren"]');
      if (kb) kb.setAttribute('aria-pressed', layout.baum && !layout.maxi ? 'true' : 'false');
      if (ks) ks.setAttribute('aria-pressed', layout.seite && !layout.maxi ? 'true' : 'false');
      if (km) { km.querySelector('.an').hidden = layout.maxi; km.querySelector('.aus').hidden = !layout.maxi; km.dataset.tipp = layout.maxi ? 'Editor wieder verkleinern' : 'Editor maximieren'; }
      Speicher.schreibe(KEY + '-layout', layout);
      nachher();
    };
    const nachher = () => { if (window.swRahmenPassen) window.swRahmenPassen(); if (window.swEditorRefresh) window.swEditorRefresh(); };
    const b1 = () => parseFloat(raum.style.getPropertyValue('--b1')) || STD_BAUM;
    const setzeB1 = px => { raum.style.setProperty('--b1', Math.round(px) + 'px'); };
    const setzeAnteil = a => { a = Number.isFinite(a) ? Math.min(0.85, Math.max(0.2, a)) : 0.55; raum.style.setProperty('--b2', a.toFixed(3) + 'fr'); raum.style.setProperty('--b3', (1 - a).toFixed(3) + 'fr'); };
    document.querySelectorAll('.griff[data-griff]').forEach(g => {
      g.addEventListener('pointerdown', e => {
        e.preventDefault(); g.setPointerCapture(e.pointerId); raum.classList.add('zieht');
        const r = raum.getBoundingClientRect(), blatt = $('blatt'), seite = $('seite');
        const bewegen = ev => {
          if (g.dataset.griff === '1') {
            const seiteB = raum.classList.contains('ohne-seite') ? 0 : seite.getBoundingClientRect().width + 6;
            const max = Math.max(MIN_BAUM, r.width - seiteB - MIN_CODE - 6);
            setzeB1(Math.max(MIN_BAUM, Math.min(ev.clientX - r.left, max)));
          } else {
            const links = blatt.getBoundingClientRect().left, rechts = seite.getBoundingClientRect().right, breite = rechts - links - 6;
            if (!(breite > MIN_CODE)) return;
            const minA = MIN_CODE / breite, maxA = 1 - MIN_SEITE / breite;
            setzeAnteil(Math.max(Math.min(minA, 0.9), Math.min(Math.max(maxA, 0.1), (ev.clientX - links) / breite)));
          }
          nachher();
        };
        const ende = () => {
          g.removeEventListener('pointermove', bewegen); g.removeEventListener('pointerup', ende); g.removeEventListener('pointercancel', ende); raum.classList.remove('zieht');
          if (g.dataset.griff === '1') Speicher.schreibe(KEY + '-b1', Math.min(900, Math.max(MIN_BAUM, b1()))); else Speicher.schreibe(KEY + '-b2', Math.min(0.85, Math.max(0.2, parseFloat(raum.style.getPropertyValue('--b2')) || 0.55)));
          nachher();
        };
        g.addEventListener('pointermove', bewegen); g.addEventListener('pointerup', ende); g.addEventListener('pointercancel', ende);
      });
      g.addEventListener('dblclick', () => {
        if (g.dataset.griff === '1') { setzeB1(STD_BAUM); Speicher.weg(KEY + '-b1'); } else { setzeAnteil(0.55); Speicher.weg(KEY + '-b2'); }
        nachher();
      });
    });
    const zuKlein = () => { // kein horizontales Scrollen: bei wenig Platz den Baum schmaler ziehen
      const r = raum.getBoundingClientRect(); if (!r.width) return;
      const seiteB = raum.classList.contains('ohne-seite') ? 0 : MIN_SEITE + 6;
      const max = r.width - seiteB - MIN_CODE - 6;
      if (!raum.classList.contains('ohne-baum') && b1() > max) setzeB1(Math.max(MIN_BAUM, max));
    };
    addEventListener('resize', () => { zuKlein(); nachher(); });
    zuKlein();
    return {
      baum: an => { if (an === undefined && layout.maxi) { layout.maxi = false; layout.baum = true; } else { layout.baum = an === undefined ? !layout.baum : !!an; if (layout.maxi && layout.baum) layout.maxi = false; } anwenden(); },
      seite: an => { if (an === undefined && layout.maxi) { layout.maxi = false; layout.seite = true; } else { layout.seite = an === undefined ? !layout.seite : !!an; if (layout.maxi && layout.seite) layout.maxi = false; } anwenden(); },
      maxi: an => { layout.maxi = an === undefined ? !layout.maxi : !!an; anwenden(); },
      stand: () => layout, anwenden
    };
  })();

  // ---- Dialoge: Frage mit Knöpfen, Eingabe, generische Schließer ----
  const Dialog = (() => {
    const frage = $('dialog-frage'), eingabe = $('dialog-eingabe');
    document.querySelectorAll('[data-schliessen]').forEach(b => b.addEventListener('click', () => { const d = b.closest('dialog'); if (d) d.close('cancel'); }));
    document.querySelectorAll('[data-dialog]').forEach(b => b.addEventListener('click', () => {
      const d = $('dialog-' + b.dataset.dialog); if (!d) return;
      if (b.dataset.dialog === 'hochladen') { const o = $('hochladen-ordner'); if (o) o.value = Baum.zielOrdner(); }
      d.showModal(); const e = d.querySelector('input:not([type=hidden])'); if (e) e.focus();
    }));
    // Frage: knoepfe = [{text, wert, klasse}], löst mit wert auf; Escape → 'abbrechen'
    const fragen = ({titel, text, knoepfe}) => new Promise(resolve => {
      $('dialog-frage-titel').textContent = titel || '';
      const t = $('dialog-frage-text'); t.innerHTML = text || ''; t.hidden = !text;
      const menu = $('dialog-frage-knoepfe'); menu.innerHTML = '';
      knoepfe.forEach(k => { const b = document.createElement('button'); b.type = 'button'; b.className = 'knopf ' + (k.klasse || ''); b.textContent = k.text; b.addEventListener('click', () => { frage.close(k.wert); }); menu.appendChild(b); });
      const zu = () => { frage.removeEventListener('close', zu); resolve(frage.returnValue || 'abbrechen'); frage.returnValue = ''; };
      frage.addEventListener('close', zu); frage.showModal();
      const erst = menu.querySelector('.primaer') || menu.querySelector('button'); if (erst) erst.focus();
    });
    // Eingabe: löst mit String oder null auf; pruefen(wert) → Fehlertext oder ''
    const eingeben = ({titel, text, label, wert, platzhalter, pruefen, ok}) => new Promise(resolve => {
      $('dialog-eingabe-titel').textContent = titel || '';
      const t = $('dialog-eingabe-text'); t.textContent = text || ''; t.hidden = !text;
      $('dialog-eingabe-label').textContent = label || 'Pfad';
      const f = $('dialog-eingabe-feld'), fehler = $('dialog-eingabe-fehler'), okKnopf = $('dialog-eingabe-ok');
      f.value = wert || ''; f.placeholder = platzhalter || ''; fehler.hidden = true; okKnopf.textContent = ok || 'OK';
      const form = eingabe.querySelector('form');
      const senden = ev => {
        ev.preventDefault();
        const v = f.value.trim(), p = pruefen ? pruefen(v) : '';
        if (p) { fehler.textContent = p; fehler.hidden = false; f.focus(); return; }
        eingabe.close('ok');
      };
      form.addEventListener('submit', senden);
      const zu = () => { eingabe.removeEventListener('close', zu); form.removeEventListener('submit', senden); const rv = eingabe.returnValue; eingabe.returnValue = ''; resolve(rv === 'ok' ? f.value.trim() : null); };
      eingabe.addEventListener('close', zu); eingabe.showModal();
      f.focus(); const punkt = f.value.lastIndexOf('.'); const schraeg = f.value.lastIndexOf('/') + 1; f.setSelectionRange(schraeg, punkt > schraeg ? punkt : f.value.length);
    });
    return {fragen, eingeben};
  })();

  // ---- Kontextmenü (Baum, Tabs, Editor) ----
  const Menue = (() => {
    const el = $('ed-menue'); let offen = false;
    const schliessen = () => { if (!offen) return; el.hidden = true; el.innerHTML = ''; offen = false; };
    // eintraege: [{text, aktion(), gefahr, aus, trenner, ikon}]
    const zeigen = (x, y, eintraege) => {
      schliessen(); el.innerHTML = '';
      eintraege.forEach(e => {
        if (e.trenner) { const t = document.createElement('div'); t.className = 'ed-menue-trenner'; el.appendChild(t); return; }
        const b = document.createElement('button'); b.type = 'button'; b.className = 'ed-menue-eintrag' + (e.gefahr ? ' gefahr' : ''); b.setAttribute('role', 'menuitem');
        b.innerHTML = (e.ikon || '') + '<span>' + esc(e.text) + '</span>' + (e.kuerzel ? '<kbd>' + esc(e.kuerzel) + '</kbd>' : '');
        if (e.aus) b.disabled = true;
        b.addEventListener('click', () => { schliessen(); e.aktion && e.aktion(); });
        el.appendChild(b);
      });
      el.hidden = false; offen = true;
      const b = el.getBoundingClientRect();
      el.style.left = Math.max(4, Math.min(x, innerWidth - b.width - 6)) + 'px';
      el.style.top = Math.max(4, Math.min(y, innerHeight - b.height - 6)) + 'px';
      const erst = el.querySelector('button:not(:disabled)'); if (erst) erst.focus();
    };
    document.addEventListener('pointerdown', e => { if (offen && !el.contains(e.target)) schliessen(); });
    document.addEventListener('keydown', e => {
      if (!offen) return;
      if (e.key === 'Escape') { e.preventDefault(); schliessen(); }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); const k = Array.from(el.querySelectorAll('button:not(:disabled)')), i = k.indexOf(document.activeElement); const n = k[(i + (e.key === 'ArrowDown' ? 1 : -1) + k.length) % k.length]; if (n) n.focus(); }
    });
    addEventListener('blur', schliessen); addEventListener('resize', schliessen);
    return {zeigen, schliessen, offen: () => offen};
  })();

  // ---- Dateibaum ----
  const Baum = (() => {
    const liste = $('baum-liste'), filterBox = $('baum-filter'), filterInp = $('baum-suche');
    let knoten = daten.baum || [], filter = '', aktiv = '';
    let systemZeigen = Speicher.lese(KEY + '-system', false);
    const gemerkt = Speicher.lese(KEY + '-offen', null);
    const offen = new Set(gemerkt || []);
    if (gemerkt === null) knoten.forEach(k => { if (k.typ === 'ordner') offen.add(k.pfad); }); // erster Start: oberste Ordner auf
    const merkeOffen = () => Speicher.schreibe(KEY + '-offen', Array.from(offen));
    const alleDateien = (k, erg) => { (k || knoten).forEach(n => { if (n.typ === 'ordner') alleDateien(n.kinder, erg); else erg.push(n); }); return erg; };
    const alleOrdner = (k, erg) => { (k || knoten).forEach(n => { if (n.typ === 'ordner') { erg.push(n.pfad); alleOrdner(n.kinder, erg); } }); return erg; };
    const finden = pfad => alleDateien(null, []).find(d => d.pfad === pfad) || null;
    const sichtbar = n => systemZeigen || !n.system;
    const zeile = (n, tiefe, mitPfad) => {
      const typ = typVon(n.pfad, n.typ === 'ordner'), auf = n.typ === 'ordner' && offen.has(n.pfad);
      return '<div class="bz ' + (n.typ === 'ordner' ? 'ordner' + (auf ? ' auf' : '') : 'datei' + (n.pfad === aktiv ? ' aktiv' : '') + (n.system ? ' system' : '')) + '" role="treeitem" tabindex="-1" data-pfad="' + esc(n.pfad) + '" data-typ="' + typ + '"' +
        (n.typ === 'ordner' ? ' aria-expanded="' + (auf ? 'true' : 'false') + '"' : ' data-bytes="' + (n.bytes || 0) + '" title="' + esc('/' + n.pfad + ' · ' + groesse(n.bytes || 0)) + '"') +
        (KANN.schreiben ? ' draggable="true"' : '') + ' style="--t:' + tiefe + '">' +
        '<span class="bz-pfeil' + (n.typ === 'ordner' ? '' : ' leer') + '">' + (n.typ === 'ordner' ? uiIkon.pfeil : '') + '</span>' +
        '<span class="bz-ikon">' + ikon(auf ? 'ordner-auf' : typ) + '</span>' +
        '<span class="bz-name">' + esc(n.name) + (mitPfad && ordnerVon(n.pfad) ? '<small class="bz-pfad">' + esc(ordnerVon(n.pfad)) + '/</small>' : '') + '</span>' +
        '<button type="button" class="bz-mehr ikon" data-mehr aria-label="Aktionen für ' + esc(n.name) + '" tabindex="-1">' + uiIkon.mehr + '</button></div>';
    };
    const zweig = (k, tiefe) => k.filter(sichtbar).map(n => n.typ === 'ordner'
      ? zeile(n, tiefe) + '<div class="bz-kinder" data-fuer="' + esc(n.pfad) + '"' + (offen.has(n.pfad) ? '' : ' hidden') + ' role="group">' + (n.kinder.length ? zweig(n.kinder, tiefe + 1) : '<div class="bz-leer mut" style="--t:' + (tiefe + 1) + '">leer</div>') + '</div>'
      : zeile(n, tiefe)).join('');
    const render = () => {
      if (!knoten.length) { liste.innerHTML = '<p class="mut bz-nichts">Noch keine Dateien.</p>'; return; }
      if (filter) {
        const f = filter.toLowerCase(), treffer = alleDateien(null, []).filter(d => sichtbar(d) && (d.name.toLowerCase().includes(f) || d.pfad.toLowerCase().includes(f)));
        liste.innerHTML = treffer.length ? treffer.map(d => zeile(d, 0, true)).join('') : '<p class="mut bz-nichts">Keine Datei passt zu „' + esc(filter) + '“.</p>';
        return;
      }
      liste.innerHTML = zweig(knoten, 0);
    };
    const setzen = k => { knoten = k || []; render(); };
    const laden = async () => { const {d} = await api.get('/datei/baum'); if (d && d.baum) setzen(d.baum); return d && d.baum ? d.baum : null; };
    const aktivSetzen = pfad => {
      aktiv = pfad || '';
      liste.querySelectorAll('.bz.datei.aktiv').forEach(z => z.classList.remove('aktiv'));
      if (!aktiv) return;
      // Elternordner aufklappen, damit die aktive Datei sichtbar ist (Auftrag: automatische Markierung beim Tabwechsel)
      let o = ordnerVon(aktiv), neu = false;
      while (o) { if (!offen.has(o)) { offen.add(o); neu = true; } o = ordnerVon(o); }
      if (neu) { merkeOffen(); render(); }
      const z = liste.querySelector('.bz.datei[data-pfad="' + CSS.escape(aktiv) + '"]');
      if (z) { z.classList.add('aktiv'); if (typeof z.scrollIntoView === 'function') z.scrollIntoView({block: 'nearest'}); }
    };
    const ordnerUmschalten = (pfad, an) => {
      const z = liste.querySelector('.bz.ordner[data-pfad="' + CSS.escape(pfad) + '"]'), kinder = liste.querySelector('.bz-kinder[data-fuer="' + CSS.escape(pfad) + '"]');
      const auf = an === undefined ? !offen.has(pfad) : an;
      if (auf) offen.add(pfad); else offen.delete(pfad);
      merkeOffen();
      if (z) { z.classList.toggle('auf', auf); z.setAttribute('aria-expanded', auf ? 'true' : 'false'); z.querySelector('.bz-ikon').innerHTML = ikon(auf ? 'ordner-auf' : 'ordner'); }
      if (kinder) kinder.hidden = !auf;
    };
    // Zielordner für „Neue Datei“/„Hochladen“: Ordner der aktiven Datei
    const zielOrdner = () => ordnerVon(aktiv);

    // Klick: Ordner auf/zu, Datei öffnen; Doppelklick auf den Namen: umbenennen; Rechtsklick/⋯: Menü
    let klickTimer = null;
    liste.addEventListener('click', e => {
      const mehr = e.target.closest('[data-mehr]');
      if (mehr) { e.preventDefault(); e.stopPropagation(); const z = mehr.closest('.bz'); const r = mehr.getBoundingClientRect(); kontextMenue(z, r.left, r.bottom + 2); return; }
      const z = e.target.closest('.bz'); if (!z || z.querySelector('input')) return;
      if (z.classList.contains('ordner')) { ordnerUmschalten(z.dataset.pfad); return; }
      if (e.ctrlKey || e.metaKey) { open('/dateien?datei=' + encodeURIComponent(z.dataset.pfad), '_blank'); return; }
      // Der erste Klick eines Doppelklicks (Umbenennen) soll nicht zusätzlich stören: öffnen ist billig (Tab), daher sofort
      Tabs.oeffnen(z.dataset.pfad);
    });
    liste.addEventListener('dblclick', e => {
      const name = e.target.closest('.bz-name'); if (!name || !KANN.schreiben) return;
      e.preventDefault(); umbenennenInline(name.closest('.bz'));
    });
    liste.addEventListener('contextmenu', e => { const z = e.target.closest('.bz'); if (!z) return; e.preventDefault(); kontextMenue(z, e.clientX, e.clientY); });
    liste.addEventListener('keydown', e => {
      const z = e.target.closest('.bz'); if (!z) return;
      if (e.key === 'Enter') { e.preventDefault(); z.classList.contains('ordner') ? ordnerUmschalten(z.dataset.pfad) : Tabs.oeffnen(z.dataset.pfad); }
      if (e.key === 'F2' && KANN.schreiben) { e.preventDefault(); umbenennenInline(z); }
      if (e.key === 'Delete' && KANN.schreiben) { e.preventDefault(); loeschen(z.dataset.pfad, z.classList.contains('ordner')); }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); const alle = Array.from(liste.querySelectorAll('.bz')).filter(x => x.offsetParent !== null); const i = alle.indexOf(z); const n = alle[i + (e.key === 'ArrowDown' ? 1 : -1)]; if (n) n.focus(); }
      if (e.key === 'ArrowRight' && z.classList.contains('ordner')) { e.preventDefault(); ordnerUmschalten(z.dataset.pfad, true); }
      if (e.key === 'ArrowLeft') { e.preventDefault(); if (z.classList.contains('ordner') && offen.has(z.dataset.pfad)) ordnerUmschalten(z.dataset.pfad, false); else { const o = ordnerVon(z.dataset.pfad); const el = o && liste.querySelector('.bz.ordner[data-pfad="' + CSS.escape(o) + '"]'); if (el) el.focus(); } }
    });
    liste.addEventListener('focusin', e => { const z = e.target.closest('.bz'); if (z) z.tabIndex = 0; });

    // Umbenennen in der Zeile (Doppelklick, F2, Menü): Eingabe ohne Pfad, Enter/OK sendet, Escape bricht ab
    const umbenennenInline = z => {
      if (!z || z.querySelector('input')) return;
      const pfad = z.dataset.pfad, name = nameVon(pfad), ordner = ordnerVon(pfad), nameEl = z.querySelector('.bz-name'), alt = nameEl.innerHTML;
      const inp = document.createElement('input'); inp.value = name; inp.spellcheck = false; inp.className = 'bz-umbenennen'; inp.setAttribute('aria-label', 'Neuer Name');
      nameEl.innerHTML = ''; nameEl.appendChild(inp); z.draggable = false;
      inp.focus(); const punkt = name.lastIndexOf('.'); inp.setSelectionRange(0, punkt > 0 && !z.classList.contains('ordner') ? punkt : name.length);
      let fertig = false;
      const ende = () => { if (fertig) return; fertig = true; nameEl.innerHTML = alt; if (KANN.schreiben) z.draggable = true; };
      const senden = async () => {
        const neu = inp.value.trim();
        if (fertig) return;
        if (neu === '' || neu === name || neu.includes('/') || neu.includes('\\')) { ende(); return; }
        fertig = true;
        await verschieben(pfad, (ordner ? ordner + '/' : '') + neu);
      };
      inp.addEventListener('keydown', e => { e.stopPropagation(); if (e.key === 'Enter') { e.preventDefault(); senden(); } if (e.key === 'Escape') { e.preventDefault(); ende(); } });
      inp.addEventListener('blur', () => setTimeout(() => { if (!fertig) senden(); }, 120));
      inp.addEventListener('click', e => e.stopPropagation());
      inp.addEventListener('dblclick', e => e.stopPropagation());
    };
    const verschieben = async (von, nach) => {
      if (von === nach) { render(); return false; }
      const {r, d} = await api.post('/datei/umbenennen', {von, nach});
      if (!d.ok) { melden(d.meldung || 'Umbenennen fehlgeschlagen.', 'fehler'); render(); return false; }
      melden(d.meldung || (von + ' → ' + nach), 'ok');
      Tabs.umbenannt(von, nach);
      await laden();
      if (aktiv) aktivSetzen(aktiv);
      Seite.aktualisieren();
      return true;
    };
    const loeschen = async (pfad, istOrdner) => {
      const offenTabs = Tabs.alle().filter(t => t.pfad === pfad || t.pfad.startsWith(pfad + '/'));
      if (offenTabs.some(t => t.dirty)) {
        const w = await Dialog.fragen({titel: 'Ungespeicherte Änderungen', text: 'Mindestens eine geöffnete Datei unter <code>' + esc('/' + pfad) + '</code> hat ungespeicherte Änderungen. Beim Löschen gehen sie verloren.', knoepfe: [{text: 'Trotzdem löschen', wert: 'ja', klasse: 'warnung'}, {text: 'Abbrechen', wert: 'abbrechen', klasse: 'still'}]});
        if (w !== 'ja') return;
      } else {
        const w = await Dialog.fragen({titel: (istOrdner ? 'Ordner' : 'Datei') + ' löschen', text: '<code>' + esc('/' + pfad) + '</code>' + (istOrdner ? ' samt Inhalt' : '') + ' löschen? Der vorige Stand bleibt im Verlauf.', knoepfe: [{text: 'Löschen', wert: 'ja', klasse: 'warnung'}, {text: 'Abbrechen', wert: 'abbrechen', klasse: 'still'}]});
        if (w !== 'ja') return;
      }
      const {d} = await api.post('/datei/loeschen', {pfad});
      if (!d.ok) { melden(d.meldung || 'Löschen fehlgeschlagen.', 'fehler'); return; }
      melden(d.meldung || (pfad + ' gelöscht.'), 'ok');
      offenTabs.forEach(t => Tabs.schliessen(t, true));
      await laden(); Seite.aktualisieren();
    };
    const pruefName = v => v === '' ? 'Bitte einen Namen angeben.' : /[\\:*?"<>|]/.test(v) ? 'Unerlaubte Zeichen im Namen.' : (v.split('/').some(t => t === '.' || t === '..' || t === '') ? 'Ungültiger Pfad.' : '');
    const neueDatei = async ordner => {
      const v = await Dialog.eingeben({titel: 'Neue Datei', text: 'Legt eine leere Textdatei an (html, css, js, json, txt, md, xml, svg …) und öffnet sie. Ordner im Pfad werden angelegt.', label: 'Pfad', wert: ordner ? ordner + '/' : '', platzhalter: 'z. B. impressum.html oder css/extra.css', pruefen: pruefName, ok: 'Anlegen'});
      if (v === null) return;
      const {d} = await api.post('/datei/anlegen', {pfad: v});
      if (!d.ok) { melden(d.meldung || 'Anlegen fehlgeschlagen.', 'fehler'); return; }
      melden(d.meldung || (v + ' angelegt.'), 'ok'); await laden(); if (d.datei) Tabs.oeffnen(d.datei);
    };
    const neuerOrdner = async ordner => {
      const v = await Dialog.eingeben({titel: 'Neuer Ordner', label: 'Pfad', wert: ordner ? ordner + '/' : '', platzhalter: 'z. B. bilder oder css/schriften', pruefen: pruefName, ok: 'Anlegen'});
      if (v === null) return;
      const {d} = await api.post('/datei/ordner', {pfad: v});
      if (!d.ok) { melden(d.meldung || 'Anlegen fehlgeschlagen.', 'fehler'); return; }
      melden(d.meldung || ('Ordner ' + v + ' angelegt.'), 'ok'); await laden(); let o = v; while (o) { offen.add(o); o = ordnerVon(o); } merkeOffen(); render();
    };
    const duplizieren = async pfad => {
      const {d} = await api.post('/datei/duplizieren', {pfad});
      if (!d.ok) { melden(d.meldung || 'Duplizieren fehlgeschlagen.', 'fehler'); return; }
      melden(d.meldung, 'ok'); await laden(); if (d.pfad) Tabs.oeffnen(d.pfad);
    };
    const verschiebenDialog = async (pfad, istOrdner) => {
      const ordner = alleOrdner(null, []).filter(o => o !== pfad && !o.startsWith(pfad + '/'));
      const v = await Dialog.eingeben({titel: (istOrdner ? 'Ordner' : 'Datei') + ' verschieben', text: 'Zielordner (leer = Wurzel). Vorhandene Ordner: ' + (ordner.length ? ordner.map(o => '/' + o).join(', ') : 'keine') + '.', label: 'Zielordner', wert: ordnerVon(pfad), platzhalter: 'leer = Wurzel', pruefen: v => v === '' ? '' : pruefName(v), ok: 'Verschieben'});
      if (v === null) return;
      const ziel = v.replace(/^\/+|\/+$/g, '');
      await verschieben(pfad, (ziel ? ziel + '/' : '') + nameVon(pfad));
    };
    const kopieren = text => navigator.clipboard.writeText(text).then(() => melden('Kopiert: ' + text, 'ok'), () => melden('Kopieren nicht möglich.', 'fehler'));
    const kontextMenue = (z, x, y) => {
      const pfad = z.dataset.pfad, istOrdner = z.classList.contains('ordner'), typ = z.dataset.typ, e = [];
      if (istOrdner) {
        if (KANN.schreiben) e.push({text: 'Neue Datei hier', aktion: () => neueDatei(pfad)}, {text: 'Neuer Ordner hier', aktion: () => neuerOrdner(pfad)}, {trenner: true});
        if (KANN.hochladen) e.push({text: 'Dateien hierher hochladen', aktion: () => { const o = $('hochladen-ordner'); if (o) o.value = pfad; $('dialog-hochladen').showModal(); }});
        if (KANN.schreiben) e.push({text: 'Umbenennen', aktion: () => umbenennenInline(z), kuerzel: 'F2'}, {text: 'Verschieben …', aktion: () => verschiebenDialog(pfad, true)});
        e.push({text: 'Pfad kopieren', aktion: () => kopieren('/' + pfad)});
        if (KANN.schreiben) e.push({trenner: true}, {text: 'Löschen', gefahr: true, aktion: () => loeschen(pfad, true), kuerzel: 'Entf'});
      } else {
        e.push({text: 'Öffnen', aktion: () => Tabs.oeffnen(pfad)}, {text: 'In neuem Browser-Tab öffnen', aktion: () => open('/dateien?datei=' + encodeURIComponent(pfad), '_blank')}, {trenner: true});
        if (KANN.schreiben) e.push({text: 'Umbenennen', aktion: () => umbenennenInline(z), kuerzel: 'F2'}, {text: 'Duplizieren', aktion: () => duplizieren(pfad)}, {text: 'Verschieben …', aktion: () => verschiebenDialog(pfad, false)});
        e.push({text: 'Pfad kopieren', aktion: () => kopieren('/' + pfad)}, {text: 'Herunterladen', aktion: () => { location.href = '/datei/laden?pfad=' + encodeURIComponent(pfad) + '&download=1'; }});
        if (typ === 'bild' || typ === 'svg') e.push({trenner: true}, {text: 'In Bilderverwaltung öffnen', aktion: () => { location.href = '/bilder?bild=' + encodeURIComponent(pfad); }});
        if (typ === 'bild' && KANN.ki) e.push({text: 'Auf Website verwenden (KI)', aktion: () => Seite.ki({bilder: [{pfad, name: nameVon(pfad)}]})});
        if (KANN.ki && typ !== 'bild') e.push({trenner: true}, {text: 'Mit KI bearbeiten', aktion: () => Seite.ki({modus: 'bearbeiten', kontext: {art: 'dateien', dateien: [pfad]}})}, {text: 'KI fragen …', aktion: () => Seite.ki({modus: 'fragen', kontext: {art: 'dateien', dateien: [pfad]}})});
        e.push({text: 'Versionsverlauf', aktion: () => { location.href = '/verlauf'; }});
        if (KANN.schreiben) e.push({trenner: true}, {text: 'Löschen', gefahr: true, aktion: () => loeschen(pfad, false), kuerzel: 'Entf'});
      }
      Menue.zeigen(x, y, e);
    };
    // Leiste über dem Baum
    document.querySelectorAll('.baum-knoepfe [data-aktion]').forEach(b => b.addEventListener('click', e => {
      const a = b.dataset.aktion;
      if (a === 'neu') neueDatei(zielOrdner());
      else if (a === 'ordner') neuerOrdner(zielOrdner());
      else if (a === 'filtern') filterUmschalten();
      else if (a === 'baum-mehr') {
        const r = b.getBoundingClientRect(), e2 = [{text: 'Alle Dateien als ZIP herunterladen', aktion: () => { location.href = '/arbeitsstand.zip'; }}];
        if (KANN.hochladen) e2.push({text: 'ZIP importieren (Arbeitsstand ersetzen) …', aktion: () => $('dialog-zip').showModal()});
        e2.push({trenner: true}, {text: 'Alle Ordner einklappen', aktion: () => { offen.clear(); merkeOffen(); render(); }}, {text: 'Baum aktualisieren', aktion: async () => { await laden(); melden('Dateibaum aktualisiert.', 'ok'); }}, {trenner: true},
          {text: (systemZeigen ? '✓ ' : '') + 'Systemdateien anzeigen', aktion: () => { systemZeigen = !systemZeigen; Speicher.schreibe(KEY + '-system', systemZeigen); render(); }});
        Menue.zeigen(r.left, r.bottom + 2, e2);
      }
    }));
    const filterUmschalten = an => {
      const zeigen = an === undefined ? filterBox.hidden : an;
      filterBox.hidden = !zeigen;
      if (zeigen) { filterInp.focus(); filterInp.select(); } else { filterInp.value = ''; filter = ''; render(); }
    };
    let filterTimer = null;
    filterInp.addEventListener('input', () => { clearTimeout(filterTimer); filterTimer = setTimeout(() => { filter = filterInp.value.trim(); render(); }, 120); });
    filterInp.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); filterUmschalten(false); } if (e.key === 'Enter') { const z = liste.querySelector('.bz.datei'); if (z) Tabs.oeffnen(z.dataset.pfad); } });

    // Ziehen: Datei/Ordner auf einen Ordner oder die Liste (Wurzel) verschiebt; Dateien vom Rechner laden hoch
    if (KANN.schreiben || KANN.hochladen) {
      let von = null;
      const zielVon = e => { const z = e.target.closest('.bz'); if (z && z.classList.contains('ordner')) return z.dataset.pfad; if (z && !z.classList.contains('ordner')) return ordnerVon(z.dataset.pfad); return ''; };
      const vonAussen = e => von === null && e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files');
      liste.addEventListener('dragstart', e => { const z = e.target.closest('.bz'); if (!z || !KANN.schreiben) return; von = z.dataset.pfad; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', von); z.classList.add('zieht'); });
      liste.addEventListener('dragend', () => { von = null; liste.querySelectorAll('.zieht,.ziel-aktiv').forEach(z => z.classList.remove('zieht', 'ziel-aktiv')); liste.classList.remove('ziel-aktiv'); });
      liste.addEventListener('dragover', e => {
        if (von === null && !vonAussen(e)) return;
        if (vonAussen(e) && !KANN.hochladen) return;
        e.preventDefault(); e.dataTransfer.dropEffect = von === null ? 'copy' : 'move';
        liste.querySelectorAll('.ziel-aktiv').forEach(z => z.classList.remove('ziel-aktiv'));
        const z = e.target.closest('.bz.ordner'); if (z) z.classList.add('ziel-aktiv'); else liste.classList.add('ziel-aktiv');
      });
      liste.addEventListener('dragleave', e => { if (!liste.contains(e.relatedTarget)) { liste.classList.remove('ziel-aktiv'); liste.querySelectorAll('.ziel-aktiv').forEach(z => z.classList.remove('ziel-aktiv')); } });
      liste.addEventListener('drop', e => {
        const ziel = zielVon(e);
        liste.classList.remove('ziel-aktiv'); liste.querySelectorAll('.ziel-aktiv').forEach(z => z.classList.remove('ziel-aktiv'));
        if (von === null && vonAussen(e) && e.dataTransfer.files.length) { e.preventDefault(); Hochladen.dateien(Array.from(e.dataTransfer.files), ziel); return; }
        if (von === null) return;
        e.preventDefault();
        const nach = (ziel ? ziel + '/' : '') + nameVon(von), alterOrdner = ordnerVon(von);
        const v = von; von = null;
        if (nach === v || alterOrdner === ziel || (ziel + '/').startsWith(v + '/')) return;
        verschieben(v, nach);
      });
    }
    render();
    return {render, laden, setzen, aktiv: aktivSetzen, finden, dateien: () => alleDateien(null, []), ordner: () => alleOrdner(null, []), zielOrdner, filterUmschalten, neueDatei, neuerOrdner, loeschen, duplizieren, umbenennenInline, zeigen: pfad => { aktivSetzen(pfad); const z = liste.querySelector('.bz.datei[data-pfad="' + CSS.escape(pfad) + '"]'); if (z) z.focus(); }, existiert: pfad => !!finden(pfad)};
  })();

  // ---- Tabs: geöffnete Dateien, je Tab ein CodeMirror-Dokument (Inhalt, Cursor, Auswahl, Scroll, Undo, Faltungen) ----
  const Tabs = (() => {
    const leiste = $('tabs'); const liste = []; let aktiv = null; let startFertig = false;
    const finden = pfad => liste.find(t => t.pfad === pfad) || null;
    const merken = () => { if (startFertig) Speicher.schreibe(KEY + '-tabs', {offen: liste.filter(t => !t.virtuell).map(t => t.pfad), aktiv: aktiv && !aktiv.virtuell ? aktiv.pfad : null}); };
    const istDirty = t => t.art === 'text' && t.doc && !t.doc.isClean(t.sauber);
    const render = () => {
      const namen = {}; liste.forEach(t => { namen[t.name] = (namen[t.name] || 0) + 1; });
      leiste.innerHTML = liste.map(t => {
        const dirty = istDirty(t), typ = typVon(t.pfad, false);
        return '<div class="tab' + (t === aktiv ? ' aktiv' : '') + (dirty ? ' dirty' : '') + '" role="tab" aria-selected="' + (t === aktiv ? 'true' : 'false') + '" data-pfad="' + esc(t.pfad) + '" title="' + esc(t.virtuell ? t.name : '/' + t.pfad) + '" draggable="true" tabindex="' + (t === aktiv ? '0' : '-1') + '">' +
          '<span class="tab-ikon">' + (t.virtuell ? (window.swIkon ? window.swIkon('vergleich', 15) : '') : ikon(typ, 15)) + '</span><span class="tab-name">' + esc(t.name) + '</span>' +
          (namen[t.name] > 1 && ordnerVon(t.pfad) ? '<span class="tab-zusatz">' + esc(ordnerVon(t.pfad)) + '/</span>' : '') +
          '<button type="button" class="tab-zu" aria-label="' + esc(t.name + ' schließen') + '" tabindex="-1"><span class="tab-punkt" aria-hidden="true"></span>' + uiIkon.zu + '</button></div>';
      }).join('');
      const a = leiste.querySelector('.tab.aktiv'); if (a && typeof a.scrollIntoView === 'function') a.scrollIntoView({block: 'nearest', inline: 'nearest'});
      merken();
    };
    const markieren = t => { // nur den Dirty-Zustand eines Tabs nachführen (bei jeder Eingabe)
      const el = leiste.querySelector('.tab[data-pfad="' + CSS.escape(t.pfad) + '"]'); if (!el) return;
      const d = istDirty(t); if (el.classList.contains('dirty') !== d) { el.classList.toggle('dirty', d); }
      t.dirty = d;
    };
    const laden = async t => {
      if (t.geladen) return true;
      let d = t.start || null;
      if (!d) { const a = await api.get('/datei/inhalt?pfad=' + encodeURIComponent(t.pfad)); if (!a.d || !a.d.ok) { melden(a.d && a.d.meldung ? a.d.meldung : 'Datei konnte nicht geladen werden.', 'fehler'); return false; } d = a.d; }
      t.start = null; daten.start = null; t.art = d.art; t.bytes = d.bytes; t.sha = d.sha256; t.masse = d.masse || null; t.begleit = d.begleit || null; t.system = !!d.system; t.crlf = !!d.crlf;
      if (t.art === 'text') { t.doc = CodeMirror.Doc(d.inhalt || '', modusVon(t.pfad)); t.sauber = t.doc.changeGeneration(true); t.gespeichert = d.inhalt || ''; }
      t.geladen = true;
      return true;
    };
    // Inhalt vom Server neu übernehmen (nach KI-Auftrag oder Konflikt), Undo bleibt erhalten
    const neuLaden = async (t, erzwingen) => {
      const a = await api.get('/datei/inhalt?pfad=' + encodeURIComponent(t.pfad));
      if (!a.d || !a.d.ok) return false;
      if (a.d.sha256 === t.sha && !erzwingen) return false;
      if (t.art === 'text' && a.d.art === 'text' && t.doc) {
        const dirty = istDirty(t);
        if (dirty && !erzwingen) return 'konflikt';
        const cur = t.doc.getCursor(), scroll = t === aktiv ? Code.cm().getScrollInfo() : null;
        t.doc.setValue(a.d.inhalt || ''); t.doc.setCursor(cur);
        if (scroll) Code.cm().scrollTo(scroll.left, scroll.top);
        t.sauber = t.doc.changeGeneration(true); t.gespeichert = a.d.inhalt || '';
      } else { t.art = a.d.art; t.masse = a.d.masse || null; t.begleit = a.d.begleit || null; if (t.bildEl) { t.bildEl.remove(); t.bildEl = null; } }
      t.sha = a.d.sha256; t.bytes = a.d.bytes; t.crlf = !!a.d.crlf;
      markieren(t); if (t === aktiv) { Code.zeigen(t); } render();
      return true;
    };
    const oeffnen = async (pfad, opt) => {
      opt = opt || {};
      let t = finden(pfad);
      if (!t) {
        t = {pfad, name: nameVon(pfad), art: 'text', geladen: false, start: daten.start && daten.start.pfad === pfad ? daten.start : null, doc: null, bildEl: null, dirty: false};
        if (opt.nachAktiv && aktiv) liste.splice(liste.indexOf(aktiv) + 1, 0, t); else liste.push(t);
        render();
      }
      if (!opt.hintergrund) await aktivieren(t, opt);
      return t;
    };
    const aktivieren = async (t, opt) => {
      opt = opt || {};
      if (!(await laden(t))) { entfernen(t); return; }
      aktiv = t; render();
      Code.zeigen(t);
      if (opt.zeile !== undefined && t.doc) { Code.springe(opt.zeile, opt.spalte || 0, opt.bis); if (opt.markieren) Code.markieren(opt.zeile, opt.markieren); }
      if (!t.virtuell) { Baum.aktiv(t.pfad); try { history.replaceState(null, '', '/dateien?datei=' + encodeURIComponent(t.pfad)); } catch (e) {} }
      Seite.datei(t.virtuell ? null : t);
      Status.aktualisieren();
    };
    // Virtueller Tab (Vergleich, Farbersetzung): kein Dateiinhalt, eigener Bereich in der Fläche; wird nicht gemerkt (Phase 4)
    const virtuell = ({schluessel, titel}) => {
      const pfad = '@' + schluessel; let t = finden(pfad);
      if (!t) {
        t = {pfad, name: titel || 'Vergleich', art: 'virtuell', virtuell: true, geladen: true, doc: null, bildEl: null, dirty: false, el: document.createElement('div')};
        t.el.className = 'vg-tab'; t.el.hidden = true; $('ed-flaeche').appendChild(t.el);
        if (aktiv) liste.splice(liste.indexOf(aktiv) + 1, 0, t); else liste.push(t);
      } else if (titel) { t.name = titel; }
      render();
      return t;
    };
    const entfernen = t => {
      const i = liste.indexOf(t); if (i < 0) return;
      liste.splice(i, 1);
      if (t.bildEl) { t.bildEl.remove(); t.bildEl = null; }
      if (t.el) { t.el.remove(); t.el = null; }
      if (aktiv === t) { aktiv = liste[Math.min(i, liste.length - 1)] || null; if (aktiv) aktivieren(aktiv); else { Code.leer(); Baum.aktiv(''); Seite.datei(null); try { history.replaceState(null, '', '/dateien?datei='); } catch (e) {} Status.aktualisieren(); } }
      render();
    };
    const schliessen = async (t, erzwingen) => {
      if (!t) return false;
      if (!erzwingen && istDirty(t)) {
        if (t !== aktiv) await aktivieren(t);
        const w = await Dialog.fragen({titel: 'Ungespeicherte Änderungen', text: '<code>' + esc('/' + t.pfad) + '</code> hat ungespeicherte Änderungen.', knoepfe: [{text: 'Speichern', wert: 'speichern', klasse: 'primaer'}, {text: 'Verwerfen', wert: 'verwerfen', klasse: 'warnung'}, {text: 'Abbrechen', wert: 'abbrechen', klasse: 'still'}]});
        if (w === 'abbrechen') return false;
        if (w === 'speichern' && !(await Speichern.datei(t))) return false;
      }
      entfernen(t); return true;
    };
    const schliesseMehrere = async ts => { for (const t of ts) { if (!(await schliessen(t))) return false; } return true; };
    const umbenannt = (von, nach) => {
      liste.forEach(t => {
        if (t.pfad === von || t.pfad.startsWith(von + '/')) {
          t.pfad = nach + t.pfad.slice(von.length); t.name = nameVon(t.pfad);
          if (t.bildEl) { t.bildEl.remove(); t.bildEl = null; }
        }
      });
      if (aktiv) { if (aktiv.doc) Code.cm().setOption('mode', modusVon(aktiv.pfad)); Code.zeigen(aktiv); try { history.replaceState(null, '', '/dateien?datei=' + encodeURIComponent(aktiv.pfad)); } catch (e) {} }
      render(); Status.aktualisieren();
    };
    // Nach einem KI-Auftrag: geöffnete Dateien prüfen und ohne lokale Änderungen neu laden
    const nachKi = async geaendert => {
      const betroffen = liste.filter(t => !t.virtuell && ((geaendert || []).includes(t.pfad) || !Baum.existiert(t.pfad)));
      const konflikte = [];
      for (const t of liste) {
        if (t.virtuell) continue;
        if (!Baum.existiert(t.pfad)) { if (!istDirty(t)) entfernen(t); else konflikte.push(t.pfad + ' (gelöscht)'); continue; }
        if (!t.geladen) continue;
        const erg = await neuLaden(t, false);
        if (erg === 'konflikt') konflikte.push(t.pfad);
      }
      if (konflikte.length) melden('Die KI hat Dateien geändert, die hier ungespeicherte Änderungen haben: ' + konflikte.join(', ') + '. Ihre Fassung bleibt im Editor; beim Speichern wird der Konflikt gemeldet.', 'fehler');
      else if (betroffen.length) melden('Geöffnete Dateien wurden nach dem KI-Auftrag neu geladen.', 'ok');
    };
    // Leiste: Klick, Mittelklick, Rechtsklick, Ziehen zum Umsortieren, horizontales Scrollen mit dem Rad
    leiste.addEventListener('click', e => {
      const el = e.target.closest('.tab'); if (!el) return; const t = finden(el.dataset.pfad); if (!t) return;
      if (e.target.closest('.tab-zu')) { schliessen(t); return; }
      if (t !== aktiv) aktivieren(t);
    });
    leiste.addEventListener('auxclick', e => { if (e.button !== 1) return; const el = e.target.closest('.tab'); if (!el) return; e.preventDefault(); const t = finden(el.dataset.pfad); if (t) schliessen(t); });
    leiste.addEventListener('mousedown', e => { if (e.button === 1) e.preventDefault(); });
    leiste.addEventListener('wheel', e => { if (e.deltaY && !e.deltaX) { leiste.scrollLeft += e.deltaY; e.preventDefault(); } }, {passive: false});
    leiste.addEventListener('contextmenu', e => {
      const el = e.target.closest('.tab'); if (!el) return; e.preventDefault(); const t = finden(el.dataset.pfad); if (!t) return;
      Menue.zeigen(e.clientX, e.clientY, [
        {text: 'Schließen', aktion: () => schliessen(t), kuerzel: 'Mittelklick'},
        {text: 'Andere schließen', aktion: () => schliesseMehrere(liste.filter(x => x !== t)), aus: liste.length < 2},
        {text: 'Alle schließen', aktion: () => schliesseMehrere(liste.slice())},
        {text: 'Gespeicherte schließen', aktion: () => schliesseMehrere(liste.filter(x => !istDirty(x))), aus: !liste.some(x => !istDirty(x))},
        {trenner: true},
        {text: 'Pfad kopieren', aktion: () => navigator.clipboard.writeText('/' + t.pfad).then(() => melden('Kopiert: /' + t.pfad, 'ok'))},
        {text: 'Im Dateibaum anzeigen', aktion: () => { Layout.baum(true); Baum.zeigen(t.pfad); }},
        {text: 'Versionsverlauf', aktion: () => { location.href = '/verlauf'; }}
      ]);
    });
    leiste.addEventListener('keydown', e => {
      const el = e.target.closest('.tab'); if (!el) return;
      if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); const i = liste.indexOf(aktiv); const n = liste[(i + (e.key === 'ArrowRight' ? 1 : -1) + liste.length) % liste.length]; if (n) aktivieren(n).then(() => { const a = leiste.querySelector('.tab.aktiv'); if (a) a.focus(); }); }
      if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); const t = finden(el.dataset.pfad); if (t) schliessen(t); }
      if (e.key === 'Enter') { e.preventDefault(); Code.fokus(); }
    });
    let ziehe = null;
    leiste.addEventListener('dragstart', e => { const el = e.target.closest('.tab'); if (!el) return; ziehe = el.dataset.pfad; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ziehe); el.classList.add('zieht'); });
    leiste.addEventListener('dragover', e => { if (!ziehe) return; e.preventDefault(); e.dataTransfer.dropEffect = 'move'; const el = e.target.closest('.tab'); leiste.querySelectorAll('.tab.ziel-links,.tab.ziel-rechts').forEach(x => x.classList.remove('ziel-links', 'ziel-rechts')); if (el && el.dataset.pfad !== ziehe) { const r = el.getBoundingClientRect(); el.classList.add(e.clientX < r.left + r.width / 2 ? 'ziel-links' : 'ziel-rechts'); } });
    leiste.addEventListener('drop', e => {
      if (!ziehe) return; e.preventDefault();
      const el = e.target.closest('.tab'), von = finden(ziehe); leiste.querySelectorAll('.tab.ziel-links,.tab.ziel-rechts').forEach(x => x.classList.remove('ziel-links', 'ziel-rechts'));
      if (!von) return;
      let ziel = el ? liste.indexOf(finden(el.dataset.pfad)) : liste.length - 1;
      if (el) { const r = el.getBoundingClientRect(); if (e.clientX >= r.left + r.width / 2) ziel++; }
      const i = liste.indexOf(von); liste.splice(i, 1); if (ziel > i) ziel--; liste.splice(Math.max(0, Math.min(ziel, liste.length)), 0, von);
      ziehe = null; render();
    });
    leiste.addEventListener('dragend', () => { ziehe = null; leiste.querySelectorAll('.tab.zieht,.tab.ziel-links,.tab.ziel-rechts').forEach(x => x.classList.remove('zieht', 'ziel-links', 'ziel-rechts')); });

    return {virtuell, oeffnen, aktivieren, schliessen, schliesseMehrere, entfernen, finden, umbenannt, nachKi, neuLaden, markieren, render,
      aktiv: () => aktiv, alle: () => liste.slice(), dirty: () => liste.filter(istDirty), istDirty,
      naechster: richtung => { if (liste.length < 2) return; const i = liste.indexOf(aktiv); aktivieren(liste[(i + richtung + liste.length) % liste.length]); },
      startFertig: () => { startFertig = true; merken(); }, gemerkt: () => Speicher.lese(KEY + '-tabs', null)};
  })();

  // ---- Code: eine CodeMirror-Instanz, Dokumente werden getauscht; Bild- und Binäransichten daneben ----
  const Code = (() => {
    const wrap = $('ed-code'), leer = $('ed-leer'), bilder = $('ed-bilder');
    const einstellungen = Object.assign({umbruch: false, dunkel: false, schrift: 13, leerzeichen: false}, Speicher.lese(KEY + '-code', {}));
    const merken = () => Speicher.schreibe(KEY + '-code', einstellungen);
    let gesperrt = false; // während eines Bearbeiten-Laufs der KI: Code schreibgeschützt (§33)
    const leerDoc = CodeMirror.Doc('', 'text/plain');
    let cm = null;
    const befehle = {
      duplizieren: c => c.operation(() => { c.listSelections().forEach(s => { if (CodeMirror.cmpPos(s.anchor, s.head) === 0) { const z = c.getLine(s.head.line); c.replaceRange(z + '\n', {line: s.head.line, ch: 0}, {line: s.head.line, ch: 0}, '+dupl'); } else { const von = CodeMirror.cmpPos(s.anchor, s.head) < 0 ? s.anchor : s.head, bis = CodeMirror.cmpPos(s.anchor, s.head) < 0 ? s.head : s.anchor; c.replaceRange(c.getRange(von, bis), bis, bis, '+dupl'); } }); }),
      kommentar: c => { if (CodeMirror.commands.toggleComment) CodeMirror.commands.toggleComment(c); },
      zeileLoeschen: c => CodeMirror.commands.deleteLine(c),
      hoch: c => CodeMirror.commands.swapLineUp ? CodeMirror.commands.swapLineUp(c) : null,
      runter: c => CodeMirror.commands.swapLineDown ? CodeMirror.commands.swapLineDown(c) : null
    };
    const tasten = {
      'Ctrl-S': () => Speichern.aktiv(), 'Cmd-S': () => Speichern.aktiv(), 'Shift-Ctrl-S': () => Speichern.alle(), 'Shift-Cmd-S': () => Speichern.alle(),
      'Ctrl-F': () => Suche.oeffnen(false), 'Cmd-F': () => Suche.oeffnen(false), 'Ctrl-H': () => Suche.oeffnen(true), 'Cmd-Alt-F': () => Suche.oeffnen(true),
      'Shift-Ctrl-F': () => Seite.projektsuche(), 'Shift-Cmd-F': () => Seite.projektsuche(),
      'F3': () => Suche.weiter(1), 'Shift-F3': () => Suche.weiter(-1), 'Ctrl-G': () => Code.zeileDialog(), 'Cmd-G': () => Code.zeileDialog(),
      'Ctrl-Z': 'undo', 'Cmd-Z': 'undo', 'Ctrl-Y': 'redo', 'Shift-Ctrl-Z': 'redo', 'Shift-Cmd-Z': 'redo',
      'Ctrl-D': befehle.duplizieren, 'Cmd-D': befehle.duplizieren, 'Ctrl-Q': befehle.kommentar, 'Cmd-Q': befehle.kommentar, 'Ctrl-/': befehle.kommentar, 'Cmd-/': befehle.kommentar,
      'Ctrl-P': () => Schnell.oeffnen(), 'Cmd-P': () => Schnell.oeffnen(), 'Ctrl-B': () => Layout.baum(), 'Cmd-B': () => Layout.baum(),
      'Alt-Z': () => Code.umbruch(), 'Alt-Up': befehle.hoch, 'Alt-Down': befehle.runter, 'Shift-Ctrl-K': befehle.zeileLoeschen, 'Shift-Cmd-K': befehle.zeileLoeschen,
      'Tab': c => { if (c.somethingSelected()) c.indentSelection('add'); else c.execCommand('insertSoftTab'); }, 'Shift-Tab': 'indentLess',
      'Esc': () => Tasten.escape(), 'Ctrl-Enter': () => Seite.kiFokus(), 'Cmd-Enter': () => Seite.kiFokus(),
      'Shift-Ctrl-L': 'splitSelectionByLine', 'Ctrl-M': 'goToBracket', 'Shift-Ctrl-D': 'selectNextOccurrence'
    };
    const init = () => {
      cm = CodeMirror(wrap, {
        value: leerDoc, lineNumbers: true, lineWrapping: einstellungen.umbruch, styleActiveLine: true, matchBrackets: true, matchTags: {bothTags: true},
        foldGutter: true, gutters: ['CodeMirror-linenumbers', 'sw-inc', 'CodeMirror-foldgutter'], indentUnit: 2, tabSize: 2, indentWithTabs: false,
        readOnly: gesperrt || !KANN.schreiben, cursorBlinkRate: 530, theme: einstellungen.dunkel ? 'sw-dunkel' : 'sw-hell', keyMap: 'sublime', extraKeys: tasten,
        highlightSelectionMatches: {annotateScrollbar: true, minChars: 2, trim: true}, scrollbarStyle: 'native', viewportMargin: 20, dragDrop: false, placeholder: ''
      });
      // SSI-Includes hervorheben (Token-Klasse cm-include; die Farbe kam früher aus dem highlight.js-Editor und fehlte seit CodeMirror, Stefan 20.12.2026)
      cm.addOverlay({token: st => { if (st.match(/<!--\s*#include\s+(?:file|virtual)\s*=\s*"[^"\n]+"\s*-->/i)) return 'include'; while (st.next() != null && !st.match('<!--', false)) {} return null; }});
      cm.on('change', (c, aenderung) => { const t = Tabs.aktiv(); if (!t || c.getDoc() !== t.doc) return; Tabs.markieren(t); Status.aktualisieren(); Einblendungen.geplant(t); Farben.geplant(t); Suche.geplant(); });
      cm.on('cursorActivity', () => { Status.cursor(); Seite.kiAktualisieren(); });
      cm.on('contextmenu', (c, e) => { const t = Tabs.aktiv(); if (!t) return; e.preventDefault(); kontext(e.clientX, e.clientY); });
      cm.on('mousedown', (c, e) => { if ((e.ctrlKey || e.metaKey) && e.button === 0) { const pos = c.coordsChar({left: e.clientX, top: e.clientY}); const ziel = Einblendungen.verweisAn(pos); if (ziel) { e.preventDefault(); e.codemirrorIgnore = true; Einblendungen.oeffnen(ziel); } } });
      raum.classList.toggle('dunkel', einstellungen.dunkel);
      wrap.style.setProperty('--ed-schrift', einstellungen.schrift + 'px');
      leerzeichen(einstellungen.leerzeichen);
      const kb = document.querySelector('[data-befehl="umbruch"]'); if (kb) kb.setAttribute('aria-pressed', einstellungen.umbruch ? 'true' : 'false');
      const kd = document.querySelector('[data-befehl="dunkel"]'); if (kd) kd.setAttribute('aria-pressed', einstellungen.dunkel ? 'true' : 'false');
      window.swEditorRefresh = () => { if (cm) cm.refresh(); };
    };
    const kontext = (x, y) => {
      const t = Tabs.aktiv(); if (!t || t.art !== 'text') return;
      const hatAuswahl = cm.somethingSelected(), e = [];
      if (KANN.schreiben) e.push({text: 'Ausschneiden', aktion: () => document.execCommand('cut'), aus: !hatAuswahl, kuerzel: 'Strg+X'});
      e.push({text: 'Kopieren', aktion: () => document.execCommand('copy'), aus: !hatAuswahl, kuerzel: 'Strg+C'});
      if (KANN.schreiben) e.push({text: 'Einfügen', aktion: () => navigator.clipboard.readText().then(tx => cm.replaceSelection(tx), () => melden('Einfügen bitte mit Strg + V.', 'fehler')), kuerzel: 'Strg+V'});
      e.push({trenner: true}, {text: 'Alles auswählen', aktion: () => cm.execCommand('selectAll'), kuerzel: 'Strg+A'}, {text: 'Suchen', aktion: () => Suche.oeffnen(false), kuerzel: 'Strg+F'}, {text: 'Zu Zeile …', aktion: () => Code.zeileDialog(), kuerzel: 'Strg+G'});
      if (KANN.schreiben) e.push({trenner: true}, {text: 'Zeile duplizieren', aktion: () => befehle.duplizieren(cm), kuerzel: 'Strg+D'}, {text: 'Kommentar umschalten', aktion: () => befehle.kommentar(cm), kuerzel: 'Strg+Q'}, {text: 'Formatieren', aktion: () => Format.anwenden()});
      const ziel = Einblendungen.verweisAn(cm.coordsChar({left: x, top: y}));
      if (ziel) e.push({trenner: true}, {text: 'Verweis öffnen: ' + ziel, aktion: () => Einblendungen.oeffnen(ziel), kuerzel: 'Strg+Klick'});
      if (KANN.ki) { // §21: Aktionen zur Markierung – nur vorbelegen, nie starten
        e.push({trenner: true});
        if (hatAuswahl) {
          const k = (modus, text) => () => Seite.ki({modus, kontext: 'auswahl', text});
          e.push({text: 'Mit KI bearbeiten', aktion: k('bearbeiten', '')}, {text: 'Code erklären', aktion: k('fragen', 'Erkläre mir den markierten Quellcode.')}, {text: 'Fehler analysieren', aktion: k('fragen', 'Analysiere den markierten Quellcode auf Fehler und erkläre, was ich ändern sollte.')}, {text: 'Verbesserungsvorschläge', aktion: k('fragen', 'Welche Verbesserungen schlägst du für den markierten Quellcode vor?')}, {text: 'Code optimieren', aktion: k('bearbeiten', 'Optimiere den markierten Quellcode, ohne sein Verhalten zu ändern.')}, {text: 'Kommentare ergänzen', aktion: k('bearbeiten', 'Ergänze hilfreiche Kommentare im markierten Quellcode.')});
        } else e.push({text: 'Mit KI bearbeiten', aktion: () => Seite.ki({modus: 'bearbeiten', kontext: 'datei'})}, {text: 'KI zu dieser Datei fragen …', aktion: () => Seite.ki({modus: 'fragen', kontext: 'datei'})});
      }
      Menue.zeigen(x, y, e);
    };
    const virtuelleVerstecken = ausser => { $('ed-flaeche').querySelectorAll('.vg-tab').forEach(v => { v.hidden = v !== ausser; }); };
    const zeigen = t => {
      Menue.schliessen();
      leer.hidden = true;
      if (t.virtuell) { wrap.hidden = true; if (cm && cm.getDoc() !== leerDoc) cm.swapDoc(leerDoc); bilder.querySelectorAll('.bild-ansicht,.ed-binaer').forEach(b => { b.hidden = true; }); virtuelleVerstecken(t.el); Status.aktualisieren(); return; }
      virtuelleVerstecken(null);
      if (t.art === 'text' && t.doc) {
        wrap.hidden = false; bilder.querySelectorAll('.bild-ansicht,.ed-binaer').forEach(b => { b.hidden = true; });
        if (cm.getDoc() !== t.doc) cm.swapDoc(t.doc);
        cm.setOption('mode', modusVon(t.pfad));
        cm.setOption('readOnly', gesperrt || !KANN.schreiben);
        cm.refresh();
        Einblendungen.aktualisieren(t); Farben.aktualisieren(t); Suche.neuesDokument();
        setTimeout(() => cm.refresh(), 30);
      } else {
        wrap.hidden = true; if (cm.getDoc() !== leerDoc) cm.swapDoc(leerDoc);
        bilder.querySelectorAll('.bild-ansicht,.ed-binaer').forEach(b => { b.hidden = true; });
        if (!t.bildEl) t.bildEl = t.art === 'bild' ? Bild.erzeugen(t) : Bild.binaer(t);
        t.bildEl.hidden = false; if (t.art === 'bild' && t.bildEl.swZoom) t.bildEl.swZoom.einpassen && setTimeout(() => t.bildEl.swZoom.einpassen(), 20);
      }
      Status.aktualisieren();
    };
    const leerZeigen = () => { virtuelleVerstecken(null); wrap.hidden = true; if (cm && cm.getDoc() !== leerDoc) cm.swapDoc(leerDoc); bilder.querySelectorAll('.bild-ansicht,.ed-binaer').forEach(b => { b.hidden = true; }); leer.hidden = false; };
    const springe = (zeile, spalte, bis) => {
      const l = Math.max(0, Math.min((zeile | 0) - 1, cm.lineCount() - 1)), von = {line: l, ch: spalte | 0};
      if (bis) cm.setSelection(von, {line: Math.max(0, (bis.zeile | 0) - 1), ch: bis.spalte | 0}); else cm.setCursor(von);
      cm.scrollIntoView(von, 120); cm.focus();
    };
    // Zeile oder Bereich dezent hervorheben (K5 §5.3): Hintergrundklasse, klingt nach 4 s ab; Text bleibt normal bearbeitbar
    let markierung = [];
    const markierungWeg = () => { markierung.forEach(h => { try { cm.removeLineClass(h, 'background', 'cm-sprung'); } catch (e) {} }); markierung = []; };
    const markieren = (von, bis) => {
      markierungWeg();
      const a = Math.max(0, Math.min((von | 0) - 1, cm.lineCount() - 1)), b = Math.max(a, Math.min((bis | 0) - 1, cm.lineCount() - 1));
      for (let i = a; i <= b; i++) markierung.push(cm.addLineClass(i, 'background', 'cm-sprung'));
      clearTimeout(markieren.t); markieren.t = setTimeout(markierungWeg, 4000);
    };
    const zeileDialog = async () => {
      const t = Tabs.aktiv(); if (!t || t.art !== 'text') return;
      const v = await Dialog.eingeben({titel: 'Zu Zeile springen', label: 'Zeile (optional Zeile:Spalte)', wert: String(cm.getCursor().line + 1), platzhalter: '1 bis ' + cm.lineCount(), pruefen: x => /^\d+(:\d+)?$/.test(x) ? '' : 'Bitte eine Zeilennummer eingeben.', ok: 'Springen'});
      if (v === null) { cm.focus(); return; }
      const [z, s] = v.split(':'); springe(parseInt(z, 10), s ? Math.max(0, parseInt(s, 10) - 1) : 0);
    };
    const umbruch = an => { einstellungen.umbruch = an === undefined ? !einstellungen.umbruch : !!an; cm.setOption('lineWrapping', einstellungen.umbruch); merken(); const k = document.querySelector('[data-befehl="umbruch"]'); if (k) k.setAttribute('aria-pressed', einstellungen.umbruch ? 'true' : 'false'); melden('Zeilenumbruch ' + (einstellungen.umbruch ? 'ein' : 'aus') + '.', 'ok'); };
    const dunkel = an => { einstellungen.dunkel = an === undefined ? !einstellungen.dunkel : !!an; cm.setOption('theme', einstellungen.dunkel ? 'sw-dunkel' : 'sw-hell'); raum.classList.toggle('dunkel', einstellungen.dunkel); merken(); const k = document.querySelector('[data-befehl="dunkel"]'); if (k) k.setAttribute('aria-pressed', einstellungen.dunkel ? 'true' : 'false'); };
    const schrift = delta => { einstellungen.schrift = Math.max(10, Math.min(22, einstellungen.schrift + delta)); wrap.style.setProperty('--ed-schrift', einstellungen.schrift + 'px'); merken(); cm.refresh(); melden('Schriftgröße ' + einstellungen.schrift + ' px', 'ok'); };
    let wsOverlay = null;
    const leerzeichen = an => {
      einstellungen.leerzeichen = an === undefined ? !einstellungen.leerzeichen : !!an; merken();
      if (wsOverlay) { cm.removeOverlay(wsOverlay); wsOverlay = null; }
      if (einstellungen.leerzeichen) { wsOverlay = {token: s => { if (s.match(/^ +/)) return 'ws-leer'; if (s.match(/^\t+/)) return 'ws-tab'; s.match(/^[^ \t]+/); return null; }}; cm.addOverlay(wsOverlay); }
      raum.classList.toggle('zeigt-leerzeichen', einstellungen.leerzeichen);
    };
    const sperren = an => { gesperrt = !!an; if (cm) cm.setOption('readOnly', gesperrt || !KANN.schreiben); raum.classList.toggle('ki-sperre', gesperrt); document.querySelectorAll('[data-befehl="speichern"],[data-befehl="alle-speichern"],[data-befehl="formatieren"]').forEach(b => { b.disabled = gesperrt; }); Status.aktualisieren(); };
    return {init, cm: () => cm, zeigen, leer: leerZeigen, springe, markieren, zeileDialog, umbruch, dunkel, schrift, leerzeichen, sperren, gesperrt: () => gesperrt, fokus: () => { if (cm && !wrap.hidden) cm.focus(); }, einstellungen: () => einstellungen, befehle};
  })();

  // ---- Bild- und Binäransicht in einem Tab (gemeinsamer Zoom wie in der Bilderverwaltung) ----
  const Bild = (() => {
    const bilder = $('ed-bilder');
    const zIkon = d => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
    const erzeugen = t => {
      const el = document.createElement('div'); el.className = 'bild-ansicht'; const e = endung(t.pfad), schach = ['png', 'webp', 'gif', 'avif'].includes(e);
      const b = t.begleit || {};
      el.innerHTML = '<div class="ki-werkzeuge bl-werkzeuge"><span class="bl-vorschau-name" title="' + esc('/' + t.pfad) + '">/' + esc(t.pfad) + '</span><div class="ki-werkzeuge-rechts">' +
        '<button type="button" class="ikon" data-zoom="aus" data-tipp="Bild verkleinern" aria-label="Bild verkleinern">' + zIkon('<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/>') + '</button>' +
        '<button type="button" class="bl-zoom-wert" data-zoom-wert data-tipp="Bild in Originalgröße anzeigen">100 %</button>' +
        '<button type="button" class="ikon" data-zoom="ein" data-tipp="Bild vergrößern" aria-label="Bild vergrößern">' + zIkon('<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/><path d="M11 8v6"/>') + '</button>' +
        '<button type="button" class="ikon" data-zoom="original" data-tipp="Bild in Originalgröße anzeigen" aria-label="Originalgröße">' + zIkon('<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 12h8"/><path d="M12 8v8"/>') + '</button>' +
        '<button type="button" class="ikon" data-zoom="einpassen" data-tipp="Bild auf die verfügbare Fläche vergrößern oder verkleinern" aria-label="Einpassen">' + zIkon('<path d="M15 3h6v6"/><path d="M9 21H3v-6"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/>') + '</button>' +
        '<button type="button" class="ikon" data-kopieren="/' + esc(t.pfad) + '" data-tipp="Dateipfad kopieren" aria-label="Dateipfad kopieren">' + zIkon('<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>') + '</button>' +
        '<a class="ikon" href="/datei/laden?pfad=' + encodeURIComponent(t.pfad) + '&download=1" data-tipp="Bild herunterladen" aria-label="Bild herunterladen">' + zIkon('<path d="M12 4v12"/><path d="m6 10 6 6 6-6"/><path d="M4 20h16"/>') + '</a>' +
        '<a class="knopf klein" href="/bilder?bild=' + encodeURIComponent(t.pfad) + '" data-tipp="Mit KI bearbeiten, Größe und Format ändern, umbenennen">In Bilderverwaltung öffnen</a>' +
        (KANN.ki ? '<button type="button" class="knopf klein primaer" data-ki-bild="' + esc(t.pfad) + '" data-tipp="Dieses Bild dem nächsten KI-Auftrag beigeben">' + zIkon('<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/>') + ' Auf Website verwenden</button>' : '') +
        '</div></div>' +
        '<div class="bl-buehne"><div class="bl-leinwand"><img class="' + (schach ? 'schach' : '') + '" src="/datei/laden?pfad=' + encodeURIComponent(t.pfad) + '&v=' + encodeURIComponent((t.sha || '').slice(0, 8)) + '" alt="' + esc(t.pfad) + '" draggable="false"' + (t.masse && t.masse[0] ? ' data-breite="' + t.masse[0] + '" data-hoehe="' + t.masse[1] + '"' : '') + '></div></div>' +
        '<div class="bild-werkzeuge bild-zeile"><span>' + esc(t.name) + '</span>' + (t.masse && t.masse[0] ? '<span class="mut">' + t.masse[0] + ' × ' + t.masse[1] + ' px</span>' : '') + '<span class="mut">' + esc(groesse(t.bytes || 0)) + '</span><span class="mut">' + esc(e.toUpperCase()) + '</span>' +
        (t.begleit ? '<span class="mut">KI-Bild' + (b.modell ? ' · ' + esc(b.modell) : '') + (b.prompt ? ' · „' + esc(String(b.prompt).slice(0, 120)) + '“' : '') + (b.anweisung ? ' · Anweisung „' + esc(String(b.anweisung).slice(0, 120)) + '“' : '') + '</span>' : '') + '</div>';
      bilder.appendChild(el);
      const img = el.querySelector('img'), buehne = el.querySelector('.bl-buehne');
      if (window.swBildZoom) el.swZoom = window.swBildZoom(buehne, img, el, {speicher: 'sw-bl-zoom'});
      const kiKnopf = el.querySelector('[data-ki-bild]'); if (kiKnopf) kiKnopf.addEventListener('click', () => Seite.ki({bilder: [{pfad: t.pfad, name: t.name}]}));
      el.querySelectorAll('[data-kopieren]').forEach(k => k.addEventListener('click', () => navigator.clipboard.writeText(k.dataset.kopieren).then(() => { k.classList.add('ok'); setTimeout(() => k.classList.remove('ok'), 1200); })));
      return el;
    };
    const binaer = t => {
      const el = document.createElement('div'); el.className = 'ed-binaer leer';
      el.innerHTML = '<div><p><strong>/' + esc(t.pfad) + '</strong></p><p class="mut">Diese Datei lässt sich hier nicht anzeigen (' + esc(groesse(t.bytes || 0)) + '). Sie können sie herunterladen oder ersetzen, indem Sie eine gleichnamige Datei hochladen.</p><p><a class="knopf" href="/datei/laden?pfad=' + encodeURIComponent(t.pfad) + '&download=1">Herunterladen</a></p></div>';
      bilder.appendChild(el); return el;
    };
    return {erzeugen, binaer};
  })();

  // ---- Statuszeile: links Speicherzustand, rechts Zeile/Spalte · Sprache · UTF-8 · Zeilenende · Größe (nur, was sicher bekannt ist) ----
  const Status = (() => {
    const links = $('ed-status-links'), rechts = $('ed-status-rechts');
    const einrueckung = doc => {
      let tabs = 0, zwei = 0, vier = 0, n = Math.min(doc.lineCount(), 300);
      for (let i = 0; i < n; i++) { const m = /^(\t+| +)\S/.exec(doc.getLine(i)); if (!m) continue; if (m[1].charAt(0) === '\t') tabs++; else { const l = m[1].length; if (l % 4 === 0) vier++; else if (l % 2 === 0) zwei++; } }
      if (tabs > zwei + vier) return 'Tabulatoren';
      if (zwei + vier === 0) return '';
      return 'Leerzeichen: ' + (zwei > vier ? 2 : 4);
    };
    const cursor = () => {
      const t = Tabs.aktiv(); if (!t || t.art !== 'text') return;
      const cm = Code.cm(), pos = cm.getCursor(), teile = ['Zeile ' + (pos.line + 1) + ', Spalte ' + (pos.ch + 1)];
      if (cm.somethingSelected()) { const s = cm.getSelection(), z = cm.listSelections().reduce((a, r) => a + Math.abs(r.head.line - r.anchor.line) + 1, 0); teile.push(s.length + (s.length === 1 ? ' Zeichen' : ' Zeichen') + (z > 1 ? ' in ' + z + ' Zeilen' : '') + ' markiert'); }
      if (t.bytesAnzeige === undefined) t.bytesAnzeige = new Blob([cm.getValue()]).size;
      teile.push(sprachName(t.pfad), 'UTF-8', t.crlf ? 'CRLF' : 'LF', groesse(t.bytesAnzeige));
      const e = einrueckung(cm.getDoc()); if (e) teile.push(e);
      rechts.textContent = teile.join(' · ');
    };
    const aktualisieren = () => {
      const t = Tabs.aktiv();
      if (!t) { rechts.textContent = ''; links.textContent = KANN.schreiben ? '' : D.lesehinweis; return; }
      const ak = document.querySelector('[data-befehl="aenderungen"]'); if (ak) ak.disabled = !(t && t.art === 'text' && Tabs.istDirty(t));
      if (t.virtuell) { rechts.textContent = 'Vergleich · schreibgeschützt'; links.textContent = ''; return; }
      if (t.art !== 'text') { rechts.textContent = [sprachName(t.pfad), groesse(t.bytes || 0)].join(' · '); links.textContent = KANN.schreiben ? '' : D.lesehinweis; return; }
      t.bytesAnzeige = new Blob([Code.cm().getValue()]).size;
      cursor();
      const n = Tabs.dirty().length;
      links.innerHTML = Code.gesperrt() ? 'KI arbeitet – Dateien sind bis zum Ende des Auftrags schreibgeschützt.' : !KANN.schreiben ? esc(D.lesehinweis) : Tabs.istDirty(t) ? 'Ungespeicherte Änderungen – Strg + S speichert.' + (n > 1 ? ' (' + n + ' Dateien geändert)' : '') + ' <button type="button" class="le-link" data-aenderungen>Änderungen anzeigen</button>' : (n ? n + (n === 1 ? ' andere Datei' : ' andere Dateien') + ' mit ungespeicherten Änderungen.' : 'Gespeichert.');
      document.querySelectorAll('[data-befehl="rueckgaengig"],[data-befehl="wiederholen"]').forEach(k => { const h = Code.cm().historySize(); k.disabled = k.dataset.befehl === 'rueckgaengig' ? h.undo === 0 : h.redo === 0; });
    };
    links.addEventListener('click', e => { if (e.target.closest('[data-aenderungen]')) Vergleich.lokal(Tabs.aktiv()); });
    return {aktualisieren, cursor};
  })();

  // ---- Suche in der Datei: eigenes Feld über dem Code, alle Treffer markiert, „3 von 17“, Optionen, Ersetzen, Bildlaufleisten-Marken ----
  const Suche = (() => {
    const box = $('ed-suche'), feld = $('ed-such-begriff'), zahl = $('ed-such-zahl'), ersetzenBox = $('ed-ersetzen'), ersatz = $('ed-ersatz');
    const opt = {gross: false, wort: false, regex: false, auswahl: false};
    let marken = [], treffer = [], aktuell = -1, scrollMarken = null, bereich = null, timer = null, letzterBegriff = '';
    const cm = () => Code.cm();
    const abfrage = () => {
      const q = feld.value; if (!q) return null;
      if (opt.regex) { try { return new RegExp(q, opt.gross ? 'g' : 'gi'); } catch (e) { zahl.textContent = 'Ungültiger Ausdruck'; zahl.classList.add('fehler'); return null; } }
      const t = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      return opt.wort ? new RegExp('\\b' + t + '\\b', opt.gross ? 'g' : 'gi') : new RegExp(t, opt.gross ? 'g' : 'gi');
    };
    const leeren = () => { marken.forEach(m => m.clear()); marken = []; treffer = []; aktuell = -1; if (scrollMarken) { scrollMarken.update([]); } zahl.textContent = ''; zahl.classList.remove('fehler'); };
    const inBereich = (von, bis) => !bereich || (CodeMirror.cmpPos(von, bereich.find().from) >= 0 && CodeMirror.cmpPos(bis, bereich.find().to) <= 0);
    const suchen = (behalten) => {
      const c = cm(); if (!c || !Tabs.aktiv() || Tabs.aktiv().art !== 'text') return;
      const alt = aktuell >= 0 && treffer[aktuell] ? treffer[aktuell].from : c.getCursor('from');
      leeren();
      const re = abfrage(); if (!re) return;
      const cur = c.getSearchCursor(re, {line: 0, ch: 0}, {caseFold: !opt.gross});
      let n = 0;
      while (cur.findNext()) {
        const von = cur.from(), bis = cur.to();
        if (CodeMirror.cmpPos(von, bis) === 0) { if (!cur.findNext()) break; continue; } // leere Treffer überspringen
        if (!inBereich(von, bis)) continue;
        treffer.push({from: von, to: bis});
        if (n < 5000) marken.push(c.markText(von, bis, {className: 'cm-such-treffer'}));
        n++; if (n > 20000) break;
      }
      if (!scrollMarken && c.annotateScrollbar) scrollMarken = c.annotateScrollbar('cm-such-marke');
      if (scrollMarken) scrollMarken.update(treffer.slice(0, 5000));
      if (!treffer.length) { zahl.textContent = 'Keine Treffer'; return; }
      // aktueller Treffer: der erste ab der alten Position
      let i = treffer.findIndex(t => CodeMirror.cmpPos(t.from, alt) >= 0); if (i < 0) i = 0;
      if (behalten && aktuell >= 0) i = Math.min(aktuell, treffer.length - 1);
      setzen(i, !behalten);
    };
    const setzen = (i, scrollen) => {
      const c = cm(); if (!treffer.length) return;
      if (aktuell >= 0 && marken[aktuell]) { const t = treffer[aktuell]; marken[aktuell].clear(); marken[aktuell] = c.markText(t.from, t.to, {className: 'cm-such-treffer'}); }
      aktuell = (i + treffer.length) % treffer.length;
      const t = treffer[aktuell];
      if (marken[aktuell]) { marken[aktuell].clear(); marken[aktuell] = c.markText(t.from, t.to, {className: 'cm-such-treffer aktuell'}); }
      zahl.textContent = (aktuell + 1) + ' von ' + treffer.length;
      if (scrollen !== false) { c.setSelection(t.from, t.to); c.scrollIntoView({from: t.from, to: t.to}, 80); }
    };
    const weiter = richtung => {
      if (box.hidden) { if (!letzterBegriff) { oeffnen(false); return; } feld.value = letzterBegriff; box.hidden = false; }
      if (!treffer.length) { suchen(); if (!treffer.length) return; }
      else setzen(aktuell + richtung, true);
    };
    const oeffnen = mitErsetzen => {
      const t = Tabs.aktiv(); if (!t || t.art !== 'text') return;
      const c = cm();
      box.hidden = false;
      if (ersetzenBox) ersetzenBox.hidden = !mitErsetzen || !KANN.schreiben;
      if (c.somethingSelected()) { const s = c.getSelection(); if (!s.includes('\n') && s.length < 200) feld.value = s; }
      // „in Auswahl“: mehrzeilige Auswahl als Suchbereich anbieten
      if (c.somethingSelected() && c.getSelection().includes('\n')) { bereichSetzen(c.getCursor('from'), c.getCursor('to')); opt.auswahl = true; } else if (opt.auswahl) { opt.auswahl = false; bereichSetzen(null); }
      knoepfe();
      feld.focus(); feld.select();
      suchen();
    };
    const schliessen = () => { if (box.hidden) return; letzterBegriff = feld.value; box.hidden = true; leeren(); bereichSetzen(null); opt.auswahl = false; knoepfe(); Code.fokus(); };
    const bereichSetzen = (von, bis) => { if (bereich) { bereich.clear(); bereich = null; } if (von) bereich = cm().markText(von, bis, {className: 'cm-such-bereich'}); };
    const knoepfe = () => box.querySelectorAll('[data-such-opt]').forEach(b => b.setAttribute('aria-pressed', opt[b.dataset.suchOpt] ? 'true' : 'false'));
    box.querySelectorAll('[data-such-opt]').forEach(b => b.addEventListener('click', () => {
      const o = b.dataset.suchOpt; opt[o] = !opt[o];
      if (o === 'auswahl') { if (opt.auswahl) { const c = cm(); if (c.somethingSelected()) bereichSetzen(c.getCursor('from'), c.getCursor('to')); else { opt.auswahl = false; melden('Bitte zuerst einen Bereich markieren.', 'fehler'); } } else bereichSetzen(null); }
      knoepfe(); suchen(); feld.focus();
    }));
    box.querySelectorAll('[data-such]').forEach(b => b.addEventListener('click', () => {
      const a = b.dataset.such;
      if (a === 'weiter') weiter(1); else if (a === 'zurueck') weiter(-1); else if (a === 'zu') schliessen();
      else if (a === 'ersetzen') ersetzen(false); else if (a === 'alle-ersetzen') ersetzen(true);
    }));
    feld.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => suchen(), 150); });
    const tasten = e => {
      if (e.key === 'Enter') { e.preventDefault(); if (e.target === ersatz) ersetzen(e.ctrlKey || e.altKey); else weiter(e.shiftKey ? -1 : 1); }
      if (e.key === 'Escape') { e.preventDefault(); schliessen(); }
      if (e.key === 'F3') { e.preventDefault(); weiter(e.shiftKey ? -1 : 1); }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'h' && KANN.schreiben) { e.preventDefault(); ersetzenBox.hidden = false; ersatz.focus(); }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'f') { e.preventDefault(); feld.focus(); feld.select(); }
      e.stopPropagation();
    };
    feld.addEventListener('keydown', tasten); if (ersatz) ersatz.addEventListener('keydown', tasten);
    const ersetzen = alle => {
      if (!KANN.schreiben) return;
      const c = cm(), re = abfrage(); if (!re || !treffer.length) return;
      const neu = ersatz.value, regex = opt.regex;
      const text = (von, bis) => { const alt = c.getRange(von, bis); if (!regex) return neu; re.lastIndex = 0; return alt.replace(new RegExp(re.source, re.flags.replace('g', '')), neu); };
      if (alle) {
        c.operation(() => { for (let i = treffer.length - 1; i >= 0; i--) c.replaceRange(text(treffer[i].from, treffer[i].to), treffer[i].from, treffer[i].to, '+ersetzen'); });
        melden(treffer.length + ' Treffer ersetzt (Rückgängig mit Strg + Z).', 'ok');
        suchen();
        return;
      }
      const t = treffer[aktuell < 0 ? 0 : aktuell]; const i = aktuell < 0 ? 0 : aktuell;
      c.replaceRange(text(t.from, t.to), t.from, t.to, '+ersetzen');
      suchen(true); if (treffer.length) setzen(Math.min(i, treffer.length - 1));
    };
    return {oeffnen, schliessen, weiter, offen: () => !box.hidden, geplant: () => { if (!box.hidden) { clearTimeout(timer); timer = setTimeout(() => suchen(true), 200); } }, neuesDokument: () => { if (scrollMarken) { scrollMarken.clear(); scrollMarken = null; } if (!box.hidden) { marken = []; treffer = []; aktuell = -1; bereich = null; suchen(); } }};
  })();

  // ---- Einblendungen: SSI-Includes und lokale Verweise (CSS, JS, Bilder, SVG, HTML) als Pfeil in der Randspalte; Tafel unter der Zeile; Strg+Klick öffnet ----
  const Einblendungen = (() => {
    const SSI = /<!--\s*#include\s+(file|virtual)\s*=\s*"([^"\n]+)"\s*-->/i;
    const VERWEIS = /(?:\b(?:href|src|poster|data)\s*=\s*["']([^"'#?][^"']*)["']|url\(\s*["']?([^"')]+?)["']?\s*\)|@import\s+["']([^"']+)["'])/gi;
    const timer = new WeakMap();
    const aufloesen = (ziel, eigenerPfad, virtual) => {
      let p = ziel.trim().replace(/\\/g, '/').split(/[?#]/)[0];
      if (!p || /^(https?:|mailto:|tel:|data:|javascript:|\/\/)/i.test(p)) return null;
      if (virtual || p.startsWith('/')) return p.replace(/^\/+/, '') || null;
      const ordner = ordnerVon(eigenerPfad), teile = [];
      (ordner ? ordner + '/' + p : p).split('/').forEach(t => { if (t === '..') teile.pop(); else if (t && t !== '.') teile.push(t); });
      return teile.join('/') || null;
    };
    // Verweise einer Zeile: [{ziel, von, bis, include}]
    const inZeile = (zeile, eigenerPfad) => {
      const erg = [], m = SSI.exec(zeile);
      if (m) { const z = aufloesen(m[2], eigenerPfad, m[1].toLowerCase() === 'virtual'); if (z) erg.push({ziel: z, von: m.index, bis: m.index + m[0].length, include: true}); }
      VERWEIS.lastIndex = 0; let v;
      while ((v = VERWEIS.exec(zeile))) { const roh = v[1] || v[2] || v[3]; const z = aufloesen(roh, eigenerPfad, false); if (z && z !== eigenerPfad) erg.push({ziel: z, von: v.index + v[0].indexOf(roh), bis: v.index + v[0].indexOf(roh) + roh.length, include: false}); }
      return erg;
    };
    const marke = (eintraege, offen) => {
      const inc = eintraege.some(e => e.include), fehlt = eintraege.every(e => !Baum.existiert(e.ziel));
      const el = document.createElement('button'); el.type = 'button'; el.className = 'sw-inc-marke' + (inc ? ' include' : '') + (offen ? ' auf' : '') + (fehlt ? ' fehlt' : '');
      el.setAttribute('aria-label', 'Eingebundene Datei anzeigen'); el.dataset.tipp = fehlt ? 'Eingebundene Datei fehlt: ' + eintraege.map(e => '/' + e.ziel).join(', ') : 'Eingebundene Datei anzeigen: ' + eintraege.map(e => '/' + e.ziel).join(', ');
      el.innerHTML = uiIkon.pfeil; return el;
    };
    const aktualisieren = t => {
      if (!t || t.art !== 'text' || !t.doc) return;
      const cm = Code.cm(), doc = t.doc; if (cm.getDoc() !== doc) return;
      t.inc = t.inc || {offen: new Map()};
      cm.operation(() => {
        cm.clearGutter('sw-inc');
        const n = doc.lineCount();
        for (let i = 0; i < n; i++) {
          const e = inZeile(doc.getLine(i), t.pfad); if (!e.length) continue;
          const offen = t.inc.offen.has(doc.getLineHandle(i));
          cm.setGutterMarker(i, 'sw-inc', marke(e, offen));
        }
      });
    };
    const geplant = t => { clearTimeout(timer.get(t)); timer.set(t, setTimeout(() => aktualisieren(t), 250)); };
    const tafel = async (t, zeile, eintraege) => {
      const cm = Code.cm(), doc = t.doc, handle = doc.getLineHandle(zeile);
      if (t.inc.offen.has(handle)) { t.inc.offen.get(handle).forEach(w => w.clear()); t.inc.offen.delete(handle); aktualisieren(t); return; }
      const widgets = [];
      for (const e of eintraege) {
        const node = document.createElement('div'); node.className = 'inc-tafel' + (e.include ? ' include' : '');
        node.innerHTML = '<div class="inc-kopf"><span class="inc-pfad" title="' + esc('/' + e.ziel) + '">/' + esc(e.ziel) + '</span><span class="inc-info mut"></span><button type="button" class="le-link" data-oeffnen>Öffnen</button><button type="button" class="ikon inc-zu" data-tipp="Schließen (Escape)" aria-label="Schließen">' + uiIkon.zu + '</button></div><div class="inc-inhalt"><span class="mut">Lädt …</span></div>';
        const w = cm.addLineWidget(zeile, node, {noHScroll: true, above: false});
        widgets.push(w);
        node.querySelector('[data-oeffnen]').addEventListener('click', () => oeffnen(e.ziel));
        node.querySelector('.inc-zu').addEventListener('click', () => { w.clear(); const l = t.inc.offen.get(handle) || []; const rest = l.filter(x => x !== w); if (rest.length) t.inc.offen.set(handle, rest); else t.inc.offen.delete(handle); aktualisieren(t); });
        const inhalt = node.querySelector('.inc-inhalt'), info = node.querySelector('.inc-info');
        const {d} = await api.get('/datei/inhalt?pfad=' + encodeURIComponent(e.ziel));
        if (!d || !d.ok) { inhalt.innerHTML = '<span class="fehler">Datei nicht gefunden: /' + esc(e.ziel) + '</span>'; node.classList.add('fehlt'); w.changed(); continue; }
        info.textContent = [sprachName(e.ziel), groesse(d.bytes || 0), d.masse && d.masse[0] ? d.masse[0] + ' × ' + d.masse[1] + ' px' : ''].filter(Boolean).join(' · ');
        if (d.art === 'bild' || endung(e.ziel) === 'svg') {
          inhalt.innerHTML = '<img class="inc-bild schach" src="/datei/laden?pfad=' + encodeURIComponent(e.ziel) + '" alt="' + esc(e.ziel) + '">';
          inhalt.querySelector('img').addEventListener('load', () => w.changed());
        } else if (d.art === 'text') {
          inhalt.innerHTML = '';
          const mini = CodeMirror(inhalt, {value: d.inhalt || '', mode: modusVon(e.ziel), readOnly: true, lineNumbers: false, lineWrapping: false, theme: Code.einstellungen().dunkel ? 'sw-dunkel' : 'sw-hell', viewportMargin: 50, cursorBlinkRate: -1});
          mini.setSize('100%', Math.min(320, Math.max(60, (d.inhalt || '').split('\n').length * 20 + 12)));
          node.swMini = mini;
          setTimeout(() => { mini.refresh(); w.changed(); }, 20);
        } else { inhalt.innerHTML = '<span class="mut">Binärdatei (' + esc(groesse(d.bytes || 0)) + ').</span>'; }
        w.changed();
      }
      t.inc.offen.set(handle, widgets);
      handle.on('delete', () => { widgets.forEach(w => w.clear()); t.inc.offen.delete(handle); });
      aktualisieren(t);
    };
    const oeffnen = ziel => { if (!Baum.existiert(ziel)) { melden('Datei nicht gefunden: /' + ziel, 'fehler'); return; } Tabs.oeffnen(ziel, {nachAktiv: true}); };
    const verweisAn = pos => { const t = Tabs.aktiv(); if (!t || t.art !== 'text') return null; const e = inZeile(t.doc.getLine(pos.line), t.pfad).find(x => pos.ch >= x.von && pos.ch <= x.bis); return e ? e.ziel : null; };
    const schliesseAlle = t => { if (!t || !t.inc) return false; let n = 0; t.inc.offen.forEach(ws => { ws.forEach(w => w.clear()); n++; }); t.inc.offen.clear(); if (n) aktualisieren(t); return n > 0; };
    // Klick auf die Marke in der Randspalte
    const init = () => Code.cm().on('gutterClick', (cm, zeile, gutter, e) => {
      if (gutter !== 'sw-inc') return; const t = Tabs.aktiv(); if (!t) return;
      const eintraege = inZeile(t.doc.getLine(zeile), t.pfad); if (!eintraege.length) return;
      e.preventDefault(); tafel(t, zeile, eintraege);
    });
    return {init, aktualisieren, geplant, oeffnen, verweisAn, schliesseAlle, inZeile};
  })();

  // ---- Farbfelder: kleine Quadrate vor Farbwerten (CSS, style-Attribute, <style>, SVG-Attribute); Klick öffnet den Farbwähler ----
  const Farben = (() => {
    const F = window.swFarben, popover = $('ed-farbe'); const timer = new WeakMap();
    const spracheVon = pfad => { const e = endung(pfad); return e === 'css' ? 'css' : (e === 'html' || e === 'htm') ? 'html' : e === 'svg' ? 'svg' : e === 'xml' ? 'xml' : null; };
    const aktualisieren = t => {
      if (!F || !t || t.art !== 'text' || !t.doc) return;
      const sprache = spracheVon(t.pfad); const cm = Code.cm(); if (cm.getDoc() !== t.doc) return;
      (t.farbMarken || []).forEach(m => m.clear()); t.farbMarken = [];
      if (!sprache) return;
      const text = t.doc.getValue(); if (text.length > 400000) return;
      const treffer = F.finden(text, sprache); if (!treffer.length) return;
      cm.operation(() => {
        treffer.slice(0, 1500).forEach(tr => {
          const von = t.doc.posFromIndex(tr.von), bis = t.doc.posFromIndex(tr.bis);
          const el = document.createElement('span'); el.className = 'cm-farbfeld' + (F.hell(tr.farbe) > 0.85 ? ' hell' : '') + (tr.farbe.a < 1 ? ' alpha' : '');
          el.innerHTML = '<i style="background:' + tr.hex + '"></i>'; el.dataset.tipp = tr.hex.toUpperCase() + (tr.farbe.a < 1 ? ' · Deckkraft ' + Math.round(tr.farbe.a * 100) + ' %' : '') + ' – klicken zum Ändern';
          const bm = t.doc.setBookmark(von, {widget: el, insertLeft: true});
          const tm = t.doc.markText(von, bis, {className: 'cm-farbwert', inclusiveLeft: false, inclusiveRight: false});
          t.farbMarken.push(bm, tm);
          el.addEventListener('mousedown', e => { e.preventDefault(); e.stopPropagation(); });
          el.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); oeffnen(t, tm, tr, el); });
        });
      });
    };
    const geplant = t => { clearTimeout(timer.get(t)); timer.set(t, setTimeout(() => aktualisieren(t), 400)); };
    let aktuell = null;
    const oeffnen = (t, marke, tr, anker) => {
      schliessen();
      const pos = marke.find(); if (!pos) return;
      const c = Object.assign({}, tr.farbe), start = Object.assign({}, tr.farbe);
      aktuell = {t, marke, tr};
      popover.innerHTML = '<div class="ed-farbe-kopf"><span class="ed-farbe-probe"><i></i></span><code class="ed-farbe-wert"></code><button type="button" class="ikon" data-f="zu" aria-label="Schließen">' + uiIkon.zu + '</button></div>' +
        '<div class="ed-farbe-zeile"><label>Farbe <input type="color" data-f="picker"></label><label class="ed-farbe-alpha">Deckkraft <input type="range" min="0" max="100" data-f="alpha"><output></output></label></div>' +
        '<div class="ed-farbe-zeile ed-farbe-felder"><label>HEX <input data-f="hex" spellcheck="false"></label><label>R <input type="number" min="0" max="255" data-f="r"></label><label>G <input type="number" min="0" max="255" data-f="g"></label><label>B <input type="number" min="0" max="255" data-f="b"></label></div>' +
        '<div class="ed-farbe-zeile ed-farbe-felder"><label>H <input type="number" min="0" max="360" data-f="h"></label><label>S <input type="number" min="0" max="100" data-f="s"></label><label>L <input type="number" min="0" max="100" data-f="l"></label><span class="mut klein">Schreibweise bleibt: ' + esc({hex: 'Hexadezimal', rgb: 'rgb()', hsl: 'hsl()', name: 'Name → Hex'}[tr.art] || tr.art) + '</span></div>' +
        '<div class="ed-farbe-fuss"><button type="button" class="knopf klein" data-f="kopieren">HEX kopieren</button><button type="button" class="knopf klein" data-f="kopieren-rgb">RGB kopieren</button><span class="ed-farbe-platz"></span><button type="button" class="knopf klein still" data-f="abbrechen">Abbrechen</button>' + (KANN.schreiben ? '<button type="button" class="knopf klein primaer" data-f="uebernehmen">Übernehmen</button>' : '') + '</div>';
      popover.hidden = false;
      const q = s => popover.querySelector('[data-f="' + s + '"]');
      const zeichnen = () => {
        const h = F.hex(c), rein = F.hex(Object.assign({}, c, {a: 1}));
        popover.querySelector('.ed-farbe-probe i').style.background = h; popover.querySelector('.ed-farbe-wert').textContent = F.schreiben(c, tr.art, tr.roh);
        q('picker').value = rein; q('alpha').value = Math.round(c.a * 100); popover.querySelector('output').textContent = Math.round(c.a * 100) + ' %';
        if (document.activeElement !== q('hex')) q('hex').value = h;
        ['r', 'g', 'b'].forEach(k => { if (document.activeElement !== q(k)) q(k).value = Math.round(c[k]); });
        const hsl = F.rgbZuHsl(c.r, c.g, c.b); ['h', 's', 'l'].forEach((k, i) => { if (document.activeElement !== q(k)) q(k).value = Math.round(hsl[i]); });
      };
      zeichnen();
      q('picker').addEventListener('input', () => { const p = F.parse(q('picker').value); if (p) { c.r = p.r; c.g = p.g; c.b = p.b; zeichnen(); } });
      q('alpha').addEventListener('input', () => { c.a = q('alpha').value / 100; zeichnen(); });
      q('hex').addEventListener('input', () => { const p = F.parse(q('hex').value.trim()); if (p) { c.r = p.r; c.g = p.g; c.b = p.b; c.a = p.a; zeichnen(); } });
      ['r', 'g', 'b'].forEach(k => q(k).addEventListener('input', () => { const v = parseFloat(q(k).value); if (!isNaN(v)) { c[k] = Math.max(0, Math.min(255, v)); zeichnen(); } }));
      const hslEingabe = () => { const h = parseFloat(q('h').value), s = parseFloat(q('s').value), l = parseFloat(q('l').value); if ([h, s, l].some(isNaN)) return; const rgb = F.hslZuRgb(((h % 360) + 360) % 360, Math.max(0, Math.min(1, s / 100)), Math.max(0, Math.min(1, l / 100))); c.r = rgb[0]; c.g = rgb[1]; c.b = rgb[2]; zeichnen(); };
      ['h', 's', 'l'].forEach(k => q(k).addEventListener('input', hslEingabe));
      q('kopieren').addEventListener('click', () => navigator.clipboard.writeText(F.hex(c).toUpperCase()).then(() => melden('Kopiert: ' + F.hex(c).toUpperCase(), 'ok')));
      q('kopieren-rgb').addEventListener('click', () => navigator.clipboard.writeText(F.schreiben(c, 'rgb')).then(() => melden('Kopiert: ' + F.schreiben(c, 'rgb'), 'ok')));
      q('zu').addEventListener('click', schliessen); q('abbrechen').addEventListener('click', schliessen);
      if (q('uebernehmen')) q('uebernehmen').addEventListener('click', () => {
        const p = marke.find(); if (!p) { schliessen(); return; }
        const neu = F.schreiben(c, tr.art, tr.roh);
        if (neu !== t.doc.getRange(p.from, p.to)) { t.doc.replaceRange(neu, p.from, p.to, '+farbe'); melden('Farbe geändert: ' + neu + ' (noch nicht gespeichert).', 'ok'); }
        schliessen();
      });
      popover.onkeydown = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); schliessen(); } if (e.key === 'Enter' && e.target.tagName === 'INPUT' && q('uebernehmen')) { e.preventDefault(); q('uebernehmen').click(); } };
      const r = anker.getBoundingClientRect(), pb = popover.getBoundingClientRect();
      popover.style.left = Math.max(6, Math.min(r.left, innerWidth - pb.width - 8)) + 'px';
      popover.style.top = (r.bottom + 6 + pb.height > innerHeight ? Math.max(6, r.top - pb.height - 6) : r.bottom + 6) + 'px';
      q('hex').focus();
      void start;
    };
    const schliessen = () => { if (popover.hidden) return; popover.hidden = true; popover.innerHTML = ''; aktuell = null; };
    document.addEventListener('pointerdown', e => { if (!popover.hidden && !popover.contains(e.target) && !e.target.closest('.cm-farbfeld')) schliessen(); });
    return {aktualisieren, geplant, schliessen, offen: () => !popover.hidden};
  })();

  // ---- Formatieren mit js-beautify (lokal): HTML, CSS, JavaScript, JSON – eine rückgängig machbare Änderung ----
  const Format = (() => {
    const anwenden = () => {
      const t = Tabs.aktiv(); if (!t || t.art !== 'text' || !KANN.schreiben) return;
      const cm = Code.cm(), e = endung(t.pfad), alt = cm.getValue(); let neu = null;
      const ind = {indent_size: 2, indent_char: ' ', preserve_newlines: true, max_preserve_newlines: 2, end_with_newline: alt.endsWith('\n')};
      const einr = /^\t/m.test(alt) && !/^ {2,}\S/m.test(alt); if (einr) { ind.indent_size = 1; ind.indent_char = '\t'; ind.indent_with_tabs = true; }
      try {
        if ((e === 'html' || e === 'htm') && window.html_beautify) neu = window.html_beautify(alt, Object.assign({}, ind, {unformatted: ['code', 'pre', 'textarea', 'svg', 'script', 'style'], content_unformatted: ['pre', 'textarea', 'svg', 'script', 'style'], wrap_line_length: 0, extra_liners: [], indent_inner_html: false, indent_scripts: 'keep'}));
        else if (e === 'css' && window.css_beautify) neu = window.css_beautify(alt, Object.assign({}, ind, {newline_between_rules: true, selector_separator_newline: true}));
        else if ((e === 'js' || e === 'mjs') && window.js_beautify) neu = window.js_beautify(alt, Object.assign({}, ind, {brace_style: 'collapse,preserve-inline', keep_array_indentation: true}));
        else if ((e === 'json' || e === 'webmanifest' || e === 'map')) { try { neu = JSON.stringify(JSON.parse(alt), null, einr ? '\t' : 2) + (alt.endsWith('\n') ? '\n' : ''); } catch (err) { melden('Kein gültiges JSON: ' + err.message, 'fehler'); return; } }
        else if (e === 'svg' || e === 'xml') { if (window.html_beautify) neu = window.html_beautify(alt, Object.assign({}, ind, {unformatted: [], content_unformatted: [], wrap_line_length: 0, extra_liners: []})); }
        else { melden('Für ' + sprachName(t.pfad) + ' gibt es keinen Formatierer.', 'fehler'); return; }
      } catch (err) { melden('Formatieren fehlgeschlagen: ' + err.message, 'fehler'); return; }
      if (neu === null) { melden('Formatierer nicht geladen.', 'fehler'); return; }
      if (neu === alt) { melden('Bereits formatiert.', 'ok'); return; }
      const scroll = cm.getScrollInfo(), cur = cm.getCursor();
      cm.operation(() => { cm.replaceRange(neu, {line: 0, ch: 0}, {line: cm.lastLine(), ch: cm.getLine(cm.lastLine()).length}, '+format'); });
      cm.setCursor(Math.min(cur.line, cm.lastLine()), 0); cm.scrollTo(scroll.left, scroll.top);
      melden('Formatiert (Rückgängig mit Strg + Z).', 'ok');
    };
    return {anwenden};
  })();

  // ---- Speichern: nur ausdrücklich, mit Versionsabgleich (basis = SHA der geladenen Fassung); Konflikt → Dialog ----
  const Speichern = (() => {
    let laeuft = false;
    const datei = async t => {
      if (!t || t.art !== 'text' || !t.doc || !KANN.schreiben) return false;
      if (Code.gesperrt()) { melden('Während des KI-Auftrags ist Speichern nicht möglich.', 'fehler'); return false; }
      if (!Tabs.istDirty(t)) { melden('Keine Änderung in ' + t.name + '.', 'ok'); return true; }
      if (laeuft) return false; laeuft = true;
      const inhalt = t.doc.getValue();
      try {
        const {r, d} = await api.post('/datei/speichern', {pfad: t.pfad, inhalt, basis: t.sha || ''});
        if (r && r.status === 409 && d.konflikt) { laeuft = false; return konflikt(t, d, inhalt); }
        if (!d.ok) { melden(d.meldung || 'Speichern fehlgeschlagen.', 'fehler'); return false; }
        // Erst nach der Bestätigung des Servers als gespeichert markieren
        if (t.doc.getValue() === inhalt) { t.sauber = t.doc.changeGeneration(true); } else { t.sauber = -1; } // währenddessen weitergetippt → bleibt ungespeichert
        t.gespeichert = inhalt; t.sha = d.sha256 || t.sha; t.bytes = d.bytes || inhalt.length; t.crlf = false;
        Tabs.markieren(t); Tabs.render(); Status.aktualisieren();
        melden(d.meldung || (t.name + ' gespeichert.'), 'ok');
        Seite.aktualisieren();
        return true;
      } finally { laeuft = false; }
    };
    const konflikt = async (t, d, lokal) => {
      const w = await Dialog.fragen({titel: 'Datei inzwischen geändert', text: '<code>' + esc('/' + t.pfad) + '</code> wurde seit dem Öffnen von jemand anderem (oder der KI) gespeichert. Ihre Fassung wurde <strong>nicht</strong> gespeichert.<br><br>Was möchten Sie tun?',
        knoepfe: [{text: 'Meine Fassung behalten und überschreiben', wert: 'behalten', klasse: 'warnung'}, {text: 'Serverstand laden (meine Änderungen per Rückgängig erreichbar)', wert: 'laden'}, {text: 'Abbrechen', wert: 'abbrechen', klasse: 'still'}]});
      if (w === 'behalten') { t.sha = d.sha256 || ''; return datei(t); }
      if (w === 'laden') {
        if (t.doc.getValue() === lokal) { t.doc.setValue(d.inhalt || ''); t.sauber = t.doc.changeGeneration(true); t.gespeichert = d.inhalt || ''; t.sha = d.sha256 || ''; t.bytes = d.bytes || 0; Tabs.markieren(t); Tabs.render(); Status.aktualisieren(); melden('Serverstand geladen. Ihre vorige Fassung erreichen Sie mit Strg + Z.', 'ok'); }
        return false;
      }
      return false;
    };
    const aktiv = () => datei(Tabs.aktiv());
    const alle = async () => { const ds = Tabs.dirty(); if (!ds.length) { melden('Alles gespeichert.', 'ok'); return true; } for (const t of ds) { if (!(await datei(t))) return false; } return true; };
    // Vor Aktionen, die den Arbeitsstand ändern (KI-Auftrag, ZIP-Import, Wiederherstellen): ungespeicherte Dateien klären
    const vorher = async was => {
      const ds = Tabs.dirty(); if (!ds.length) return true;
      const w = await Dialog.fragen({titel: 'Ungespeicherte Änderungen', text: ds.length + (ds.length === 1 ? ' Datei hat' : ' Dateien haben') + ' ungespeicherte Änderungen: ' + ds.map(t => '<code>' + esc(t.name) + '</code>').join(', ') + '.<br>' + (was || 'Vor dem Fortfahren speichern?'), knoepfe: [{text: 'Speichern und fortfahren', wert: 'speichern', klasse: 'primaer'}, {text: 'Abbrechen', wert: 'abbrechen', klasse: 'still'}]});
      if (w !== 'speichern') return false;
      return alle();
    };
    return {datei, aktiv, alle, vorher};
  })();

  // ---- Hochladen: Dialog und Ablage per Ziehen über dem Baum ----
  const Hochladen = (() => {
    const ablage = $('baum-ablage'), form = $('form-hochladen');
    const dateien = async (liste, ordner) => {
      if (!KANN.hochladen || !liste.length) return;
      const fd = new FormData(); fd.append('ordner', ordner || ''); liste.forEach(f => fd.append('dateien[]', f, f.name));
      document.body.classList.add('laedt-hoch'); melden(liste.length + (liste.length === 1 ? ' Datei wird' : ' Dateien werden') + ' hochgeladen …', 'ok');
      const {d} = await api.post('/datei/hochladen', fd);
      document.body.classList.remove('laedt-hoch');
      if (!d.ok && !(d.pfade && d.pfade.length)) { melden(d.meldung || 'Hochladen fehlgeschlagen.', 'fehler'); return; }
      melden(d.meldung || 'Hochgeladen.', d.abgelehnt && d.abgelehnt.length ? 'fehler' : 'ok');
      await Baum.laden();
      // Geöffnete Dateien, die ersetzt wurden, neu laden
      for (const p of (d.pfade || [])) { const t = Tabs.finden(p); if (t && t.geladen) await Tabs.neuLaden(t, true); }
      if (d.pfade && d.pfade.length === 1) Tabs.oeffnen(d.pfade[0]);
      Seite.aktualisieren();
    };
    if (form) form.addEventListener('submit', async e => {
      e.preventDefault();
      const inp = form.querySelector('input[type=file]'); const liste = Array.from(inp.files || []); if (!liste.length) return;
      $('dialog-hochladen').close();
      await dateien(liste, form.querySelector('[name=ordner]').value.trim().replace(/^\/+|\/+$/g, ''));
      inp.value = '';
    });
    const zip = $('form-zip');
    if (zip) zip.addEventListener('submit', async e => {
      if (zip.dataset.ok === '1') { zip.dataset.ok = ''; return; }
      e.preventDefault();
      if (!(await Speichern.vorher('Der Import ersetzt alle Dateien.'))) return;
      const w = await Dialog.fragen({titel: 'Arbeitsstand ersetzen', text: 'Alle Dateien durch den Inhalt des ZIP ersetzen? Der jetzige Stand bleibt im Verlauf.', knoepfe: [{text: 'Ersetzen', wert: 'ja', klasse: 'warnung'}, {text: 'Abbrechen', wert: 'abbrechen', klasse: 'still'}]});
      if (w !== 'ja') return;
      Speicher.weg(KEY + '-tabs'); zip.dataset.ok = '1'; zip.requestSubmit();
    });
    // Ablagefläche über dem Baum, wenn Dateien vom Rechner über die Seite gezogen werden
    if (ablage) {
      let tiefe = 0;
      const baum = $('baum');
      const vonAussen = e => e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files');
      // Korrektur K1 §6.1: Fläche nur bei Dateien vom Rechner, und sie verschwindet bei Drop, Abbruch, Fensterwechsel, Escape
      const verstecken = () => { tiefe = 0; ablage.hidden = true; };
      baum.addEventListener('dragenter', e => { if (!vonAussen(e)) return; tiefe++; ablage.hidden = false; const n = e.dataTransfer.items ? Array.from(e.dataTransfer.items).filter(i => i.kind === 'file').length : 0; const z = ablage.querySelector('.bl-ablage-zaehler'); if (z) { z.hidden = !n; z.textContent = n ? n + (n === 1 ? ' Datei' : ' Dateien') + ' zum Hochladen ablegen' : ''; } });
      baum.addEventListener('dragleave', e => { if (!vonAussen(e)) return; tiefe = Math.max(0, tiefe - 1); if (!tiefe) ablage.hidden = true; });
      baum.addEventListener('dragover', e => { if (!vonAussen(e)) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
      baum.addEventListener('drop', e => { if (!vonAussen(e)) { verstecken(); return; } e.preventDefault(); verstecken(); if (e.dataTransfer.files.length) dateien(Array.from(e.dataTransfer.files), Baum.zielOrdner()); });
      document.addEventListener('dragover', e => { if (vonAussen(e)) e.preventDefault(); });
      document.addEventListener('drop', e => { if (vonAussen(e)) e.preventDefault(); verstecken(); });
      document.addEventListener('dragleave', e => { if (!e.relatedTarget && (e.clientX <= 0 || e.clientY <= 0 || e.clientX >= window.innerWidth || e.clientY >= window.innerHeight)) verstecken(); });
      document.addEventListener('dragend', verstecken);
      document.addEventListener('keydown', e => { if (e.key === 'Escape' && !ablage.hidden) verstecken(); });
      window.addEventListener('blur', verstecken);
    }
    return {dateien};
  })();

  // ---- Werkzeugbereich rechts (§15–§17): Vorschau | KI-Assistent | Beides | Suche; Teilung ziehbar; KI-Komponente aus ki.js ----
  const Seite = (() => {
    const seite = $('seite'), griffH = $('seite-griff'), koerper = $('seite-koerper'), vorschauWurzel = $('seite-vorschau');
    // Vorschau: gemeinsame Komponente (UI-Auftrag Phase 2), Kontext „editor“, Standard Desktop; Zusatzknopf „Bearbeitete Seite anzeigen“
    const dieseKnopf = {ikon: 'seiten', tipp: 'Bearbeitete Seite in der Vorschau anzeigen (nur bei HTML-Seiten)', fn: () => { if (!istSeite(aktuellerTab)) return; zeigeSeite(aktuellerTab.pfad); if (ansicht === 'ki' || ansicht === 'suche') ansichtSetzen('beides'); }};
    const vs = vorschauWurzel && window.swVorschau ? window.swVorschau(vorschauWurzel, {url: vorschauWurzel.dataset.url, kontext: 'editor', kennung: vorschauWurzel.dataset.kennung, geraete: JSON.parse(vorschauWurzel.dataset.geraete || '{}'), standard: JSON.parse(vorschauWurzel.dataset.standard || '{}'),
      modi: ['flexibel', 'desktop', 'tablet', 'mobil'], startModus: 'desktop', kompakt: true, grossUrl: '/vorschau', knoepfe: [dieseKnopf]}) : null;
    const diese = dieseKnopf.el || null;
    let vorschauPfad = '', aktuellerTab = null, ki = null, kiTimer = null;
    const ANSICHTEN = ['vorschau', 'ki', 'beides', 'suche'];
    let ansicht = Speicher.lese(KEY + '-werkzeug') || 'beides'; if (!ANSICHTEN.includes(ansicht)) ansicht = 'beides';
    let hoehe = parseFloat(Speicher.lese(KEY + '-h1')) || 55;
    const hoeheAnwenden = () => { seite.style.setProperty('--h1', hoehe + 'fr'); seite.style.setProperty('--h2', (100 - hoehe) + 'fr'); if (window.swRahmenPassen) requestAnimationFrame(window.swRahmenPassen); };
    const ansichtSetzen = (a, merken) => {
      ansicht = a; ANSICHTEN.forEach(x => seite.classList.toggle('w-' + x, x === a));
      document.querySelectorAll('#seite-werkzeuge [data-werkzeug]').forEach(b => { const an = b.dataset.werkzeug === a; b.classList.toggle('aktiv', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
      const su = $('seite-suche-block'); if (su) { su.hidden = a !== 'suche'; if (a === 'suche') Projekt.gezeigt(); }
      if (merken !== false) Speicher.schreibe(KEY + '-werkzeug', a);
      hoeheAnwenden(); if (ki) requestAnimationFrame(() => { ki.eingabe(); ki.kuerzen(); });
    };
    document.querySelectorAll('#seite-werkzeuge [data-werkzeug]').forEach(b => b.addEventListener('click', () => ansichtSetzen(b.dataset.werkzeug)));
    // Teilung ziehen („Beides“): Vorschau mindestens 160 px, Assistent mindestens 220 px; Doppelklick: 55/45
    if (griffH) {
      griffH.addEventListener('pointerdown', e => {
        e.preventDefault(); griffH.setPointerCapture(e.pointerId); raum.classList.add('zieht'); seite.classList.add('zieht');
        const r = koerper.getBoundingClientRect();
        const bewegen = ev => { const ges = r.height - 6; const px = Math.max(160, Math.min(ges - 220, ev.clientY - r.top)); hoehe = Math.round(px / ges * 1000) / 10; hoeheAnwenden(); };
        const ende = () => { griffH.removeEventListener('pointermove', bewegen); griffH.removeEventListener('pointerup', ende); raum.classList.remove('zieht'); seite.classList.remove('zieht'); Speicher.schreibe(KEY + '-h1', String(hoehe)); if (ki) ki.eingabe(); };
        griffH.addEventListener('pointermove', bewegen); griffH.addEventListener('pointerup', ende);
      });
      griffH.addEventListener('dblclick', () => { hoehe = 55; Speicher.weg(KEY + '-h1'); hoeheAnwenden(); });
    }
    // Vorschau (§16): bleibt auf der zuletzt gezeigten Seite; „Diese Seite“ schaltet auf die bearbeitete HTML-Seite um
    const istSeite = t => !!(t && t.art === 'text' && /^html?$/.test(endung(t.pfad)) && !t.pfad.startsWith('teile/'));
    const zeigeSeite = pfad => { if (!vs) return; vorschauPfad = pfad === 'index.html' ? '' : pfad; vs.setzeSeite(vorschauPfad); };
    const datei = t => {
      aktuellerTab = t || null;
      if (diese) { diese.disabled = !istSeite(t); diese.dataset.tipp = istSeite(t) ? 'Vorschau auf /' + t.pfad + ' umschalten' : 'Bearbeitete Seite in der Vorschau anzeigen (nur bei HTML-Seiten)'; }
      kiAktualisieren();
    };
    const aktualisieren = () => { if (vs) vs.aktualisieren(); };
    // KI-Assistent (§18–§20): die gemeinsame Komponente bekommt den Editorzustand als Kontextquelle
    const kontextQuelle = () => {
      const t = Tabs.aktiv(), cm = Code.cm();
      const d = t && t.art === 'text' ? t.pfad : null; let auswahl = null;
      if (d && cm && cm.somethingSelected()) { const von = cm.getCursor('from'), bis = cm.getCursor('to'); let bz = bis.line; if (bis.ch === 0 && bz > von.line) bz--; auswahl = {datei: d, von: von.line + 1, bis: bz + 1, gen: t.doc.changeGeneration(), zeichen: cm.getSelection().length}; }
      return {datei: d, sha: t ? t.sha : null, auswahl, offene: Tabs.alle().filter(x => x.art === 'text').map(x => ({pfad: x.pfad, sha: x.sha}))};
    };
    const wurzel = $('ki-assistent');
    if (wurzel && window.swKiAssistent) ki = window.swKiAssistent(wurzel, {
      kontext: kontextQuelle,
      pruefeAuswahl: a => { const t = Tabs.finden(a.datei); return !!(t && t.doc && t.doc.isClean(a.gen)); },
      vorStart: modus => Speichern.vorher(modus === 'fragen' ? 'Die KI liest den gespeicherten Stand.' : 'Die KI arbeitet auf dem gespeicherten Stand.'),
      gestartet: (lauf, modus) => { if (modus !== 'fragen') Code.sperren(true); },
      vergleich: (id, pfad) => Vergleich.lauf(id, pfad),
      fertig: async (s, modus) => { if (modus !== 'fragen') Code.sperren(false); await Baum.laden(); await Tabs.nachKi(s.dateien || []); if (s.dateien && s.dateien.length) aktualisieren(); },
      dateiliste: () => Promise.resolve(Baum.dateien().filter(d => !d.system).map(d => ({pfad: d.pfad, name: d.name}))),
      oeffnen: (pfad, zeile, bis) => { if (!Baum.existiert(pfad)) { melden('Datei nicht gefunden: /' + pfad, 'fehler'); return; } Tabs.oeffnen(pfad, zeile ? {zeile, markieren: bis || zeile} : undefined); },
    });
    const kiAktualisieren = () => { if (!ki) return; clearTimeout(kiTimer); kiTimer = setTimeout(() => ki.aktualisieren(), 150); };
    const kiZeigen = () => { Layout.seite(true); if (ansicht === 'vorschau' || ansicht === 'suche') ansichtSetzen('beides'); };
    const kiAuftrag = v => { if (!ki) { melden('Der KI-Assistent ist hier nicht verfügbar.', 'fehler'); return; } kiZeigen(); ki.vorbelegen(v); }; // §21: nur vorbelegen
    const kiFokus = () => { if (!ki) return; kiZeigen(); ki.fokus(); };
    const kiVorbelegen = text => kiAuftrag({text});
    const projektsuche = () => { Layout.seite(true); ansichtSetzen('suche'); const cm = Code.cm(); const sel = cm && cm.somethingSelected() ? cm.getSelection() : ''; Projekt.oeffnen(sel && sel.length <= 200 && !sel.includes('\n') ? sel : ''); };
    ansichtSetzen(ansicht, false);
    return {datei, aktualisieren, kiVorbelegen, kiFokus, ki: kiAuftrag, kiAktualisieren, projektsuche, ansicht: ansichtSetzen};
  })();

  // ---- Projektsuche (§22–§27): Textsuche und Farben im Werkzeugbereich „Suche“; Server scannt den Arbeitsstand ----
  const Projekt = (() => {
    const block = $('seite-suche-block');
    if (!block) return {oeffnen: () => {}, tab: () => {}, gezeigt: () => {}};
    const F = window.swFarben;
    let tab = Speicher.lese(KEY + '-ps-tab') || 'text';
    const tabSetzen = t => {
      tab = t; Speicher.schreibe(KEY + '-ps-tab', t);
      block.querySelectorAll('#ps-tabs [data-ps]').forEach(b => { const an = b.dataset.ps === t; b.classList.toggle('aktiv', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
      $('ps-text').hidden = t !== 'text'; $('ps-farben').hidden = t !== 'farben';
      if (t === 'farben' && !palette && !laedtPalette && !block.hidden) analysieren();
    };
    block.querySelectorAll('#ps-tabs [data-ps]').forEach(b => b.addEventListener('click', () => tabSetzen(b.dataset.ps)));
    const trefferZeile = (t, extra) => '<div class="ps-treffer" role="button" tabindex="0" data-pfad="' + esc(t.pfad) + '" data-zeile="' + t.zeile + '" data-spalte="' + t.spalte + '" data-laenge="' + t.laenge + '"><span class="ps-nr">' + (extra || 'Zeile ' + t.zeile) + '</span><span class="ps-snip">' + esc(t.text.slice(0, t.von)) + '<mark>' + esc(t.text.slice(t.von, t.von + t.laenge)) + '</mark>' + esc(t.text.slice(t.von + t.laenge)) + '</span></div>';
    // Klick auf eine Fundstelle: Datei öffnen oder Tab aktivieren, Zeile/Spalte anspringen, Fundstelle markieren; Liste bleibt
    block.addEventListener('click', e => {
      const z = e.target.closest('.ps-treffer'); if (!z) return;
      const zeile = parseInt(z.dataset.zeile, 10), spalte = parseInt(z.dataset.spalte, 10), laenge = parseInt(z.dataset.laenge, 10);
      Tabs.oeffnen(z.dataset.pfad, {nachAktiv: true, zeile, spalte, bis: {zeile, spalte: spalte + laenge}});
      block.querySelectorAll('.ps-treffer.aktiv').forEach(x => x.classList.remove('aktiv')); z.classList.add('aktiv');
    });
    block.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('ps-treffer')) { e.preventDefault(); e.target.click(); } });

    // ---- Textsuche ----
    const feld = $('ps-begriff'), filter = $('ps-filter'), system = $('ps-system'), stand = $('ps-stand'), ergebnis = $('ps-ergebnis');
    const opt = Object.assign({gross: false, wort: false, regex: false}, Speicher.lese(KEY + '-ps-opt', {}));
    block.querySelectorAll('[data-ps-opt]').forEach(b => {
      const k = b.dataset.psOpt; b.setAttribute('aria-pressed', opt[k] ? 'true' : 'false');
      b.addEventListener('click', () => { opt[k] = !opt[k]; b.setAttribute('aria-pressed', opt[k] ? 'true' : 'false'); Speicher.schreibe(KEY + '-ps-opt', opt); suchen(); });
    });
    let timer = null, laufNr = 0, abbrecher = null, letzte = null;
    const suchen = async ab => {
      const begriff = feld.value;
      if (!begriff.trim()) { laufNr++; if (abbrecher) abbrecher.abort(); ergebnis.innerHTML = ''; stand.textContent = ''; letzte = null; return; }
      const nr = ++laufNr; if (abbrecher) abbrecher.abort(); abbrecher = new AbortController();
      stand.textContent = ab ? 'Lädt weitere Treffer …' : 'Sucht …';
      const {r, d} = await api.post('/suche/text', {q: begriff, gross: opt.gross ? '1' : '0', wort: opt.wort ? '1' : '0', regex: opt.regex ? '1' : '0', system: system.checked ? '1' : '0', filter: filter.value, ab: ab || 0}, {signal: abbrecher.signal});
      if (nr !== laufNr) return; // inzwischen neu gesucht – Ergebnis verwerfen
      if (!r && d && d.abgebrochen) return;
      if (!d.ok) { stand.innerHTML = '<span class="ps-warn">' + esc(d.meldung || 'Die Suche ist fehlgeschlagen.') + '</span>'; ergebnis.innerHTML = ''; letzte = null; return; }
      if (ab && letzte) { d.treffer = letzte.treffer.concat(d.treffer); d.ab = 0; }
      letzte = d;
      const scroll = ergebnis.scrollTop; render(d); if (ab) ergebnis.scrollTop = scroll;
    };
    const kopf = d => {
      let s = '<strong>' + (d.gesamt === 1 ? '1 Treffer' : d.gesamt + ' Treffer') + ' in ' + (d.dateien === 1 ? '1 Datei' : d.dateien + ' Dateien') + '</strong> <span class="ps-mess" title="Untersuchte Dateien, verarbeitete Datenmenge, gemessene Laufzeit">· ' + d.untersucht + ' Dateien, ' + groesse(d.bytes) + ', ' + d.dauer_ms + ' ms</span>';
      if (d.limitiert) s += ' <span class="ps-warn">Unvollständig: Zeitgrenze erreicht</span>';
      else if (d.unvollstaendig) s += ' <span class="ps-warn">' + (d.ab + d.treffer.length) + ' von ' + d.gesamt + ' Treffern gezeigt</span>';
      if (d.uebersprungen && d.uebersprungen.length) s += ' <details class="ps-skip"><summary>' + d.uebersprungen.length + ' übersprungen</summary>' + d.uebersprungen.map(u => '<div>/' + esc(u.pfad) + ' – ' + esc(u.grund) + '</div>').join('') + '</details>';
      return s;
    };
    const render = d => {
      stand.innerHTML = kopf(d);
      const gruppen = new Map(); d.treffer.forEach(t => { if (!gruppen.has(t.pfad)) gruppen.set(t.pfad, []); gruppen.get(t.pfad).push(t); });
      let html = '';
      gruppen.forEach((liste, pfad) => {
        const t = Tabs.finden(pfad), dirty = t && Tabs.istDirty(t), n = (d.proDatei && d.proDatei[pfad]) || liste.length;
        html += '<details class="ps-gruppe" open><summary title="/' + esc(pfad) + '">' + ikon(typVon(pfad, false), 14) + '<span class="ps-gname">' + esc(nameVon(pfad)) + '</span><span class="ps-gzahl">(' + n + (liste.length < n ? ', ' + liste.length + ' gezeigt' : '') + ')</span>' + (dirty ? '<span class="ps-dirty" title="Die Datei hat ungespeicherte Änderungen; die Suche bezieht sich auf den gespeicherten Stand – Zeilen können abweichen.">ungespeichert</span>' : '') + '</summary>' + liste.map(x => trefferZeile(x)).join('') + '</details>';
      });
      if (d.unvollstaendig && !d.limitiert) html += '<button type="button" class="ps-mehr" data-ps-mehr>Weitere Treffer laden (' + (d.gesamt - d.treffer.length) + ' weitere)</button>';
      ergebnis.innerHTML = html || '<div class="ps-leer mut">Keine Treffer.</div>';
    };
    ergebnis.addEventListener('click', e => { if (e.target.closest('[data-ps-mehr]') && letzte) suchen(letzte.treffer.length); });
    const geplant = () => { clearTimeout(timer); timer = setTimeout(() => suchen(), 300); };
    feld.addEventListener('input', geplant); filter.addEventListener('input', geplant); system.addEventListener('change', () => { suchen(); if (palette) analysieren(); });
    [feld, filter].forEach(el => el.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); suchen(); } else if (e.key === 'Escape' && el.value) { e.preventDefault(); el.value = ''; suchen(); } e.stopPropagation(); }));

    // ---- Farben der Website ----
    const pfStand = $('pf-stand'), pfListe = $('pf-liste'), pfWert = $('pf-wert'), pfPicker = $('pf-picker'), pfTreffer = $('pf-treffer'), pfKopieren = $('pf-kopieren');
    let palette = null, laedtPalette = false, sort = Speicher.lese(KEY + '-pf-sort') || 'anzahl';
    const sortFeld = $('pf-sort'); sortFeld.value = sort;
    sortFeld.addEventListener('change', () => { sort = sortFeld.value; Speicher.schreibe(KEY + '-pf-sort', sort); if (palette) renderPalette(); });
    $('pf-neu').addEventListener('click', () => analysieren());
    const analysieren = async () => {
      laedtPalette = true; pfStand.textContent = 'Analysiert die Farben …';
      const {d} = await api.post('/suche/farben', {system: system.checked ? '1' : '0'});
      laedtPalette = false;
      if (!d.ok) { pfStand.innerHTML = '<span class="ps-warn">' + esc(d.meldung || 'Die Analyse ist fehlgeschlagen.') + '</span>'; return; }
      palette = d; renderPalette(); if (pfWert.value.trim()) farbeSuchen();
    };
    const hsl = f => F.rgbZuHsl(f.r, f.g, f.b);
    const sortiert = () => {
      const l = palette.farben.slice();
      if (sort === 'ton') l.sort((a, b) => { const x = hsl(a), y = hsl(b); return (x[1] < 0.08) - (y[1] < 0.08) || x[0] - y[0] || y[2] - x[2]; });
      else if (sort === 'hell') l.sort((a, b) => F.hell(b) - F.hell(a));
      else if (sort === 'hex') l.sort((a, b) => a.hex.localeCompare(b.hex) || (a.alpha || 1) - (b.alpha || 1));
      else l.sort((a, b) => (b.anzahl + b.indirekt) - (a.anzahl + a.indirekt) || a.hex.localeCompare(b.hex));
      return l;
    };
    const cssFarbe = f => f.alpha == null ? f.hex : 'rgba(' + f.r + ',' + f.g + ',' + f.b + ',' + f.alpha + ')';
    const karte = (f, extra) => '<div class="pf-karte" data-key="' + esc(f.schluessel) + '"><button type="button" class="pf-probe' + (F.hell(f) > 0.85 ? ' hell' : '') + (f.alpha != null ? ' alpha' : '') + '" style="--c:' + cssFarbe(f) + '" data-pf-detail data-tipp="Fundstellen anzeigen" aria-label="Fundstellen von ' + esc(f.hex) + ' anzeigen"><i></i></button>'
      + '<div class="pf-info"><div class="pf-wert"><code>' + esc(f.hex) + '</code>' + (f.alpha != null ? ' <span class="mut">· ' + Math.round(f.alpha * 100) + ' % Deckkraft</span>' : '') + (extra || '') + '</div>'
      + '<div class="pf-zahlen mut">' + f.anzahl + (f.anzahl === 1 ? ' Fundstelle' : ' Fundstellen') + ' · ' + f.dateien + (f.dateien === 1 ? ' Datei' : ' Dateien') + (f.indirekt ? ' · ' + f.indirekt + ' indirekt über var()' : '') + (f.variablen.length ? ' · <code>' + f.variablen.map(esc).join('</code>, <code>') + '</code>' : '') + '</div></div>'
      + '<div class="pf-aktionen"><button type="button" class="ikon" data-pf-kopieren="' + esc(f.hex) + '" data-tipp="HEX kopieren" aria-label="HEX kopieren">' + uiIkon.kopie + '</button><button type="button" class="ikon" data-pf-detail data-tipp="Alle Fundstellen" aria-label="Alle Fundstellen">' + uiIkon.liste + '</button>' + (KANN.schreiben ? '<button type="button" class="knopf klein pf-ersetzen" data-pf-ersetzen data-tipp="Diese Farbe projektweit oder an ausgewählten Fundstellen ersetzen">Ersetzen</button>' : '') + '</div>'
      + '<div class="pf-fundstellen" hidden></div></div>';
    const renderPalette = () => {
      const p = palette;
      let s = '<strong>' + (p.farben.length === 1 ? '1 Farbe' : p.farben.length + ' Farben') + '</strong> <span class="ps-mess">· ' + p.untersucht + ' Dateien, ' + groesse(p.bytes) + ', ' + p.dauer_ms + ' ms</span>';
      if (p.nichtUnterstuetzt && p.nichtUnterstuetzt.length) s += ' <details class="ps-skip"><summary>' + p.nichtUnterstuetzt.length + ' nicht unterstützte Farbangaben</summary>' + p.nichtUnterstuetzt.map(u => '<div>/' + esc(u.pfad) + ':' + u.zeile + ' <code>' + esc(u.roh) + '</code></div>').join('') + '</details>';
      if (p.unbekannteVariablen) s += ' <span class="mut">· ' + p.unbekannteVariablen + ' var()-Verweise ohne bekannte Farbdefinition</span>';
      if (p.uebersprungen && p.uebersprungen.length) s += ' <details class="ps-skip"><summary>' + p.uebersprungen.length + ' übersprungen</summary>' + p.uebersprungen.map(u => '<div>/' + esc(u.pfad) + ' – ' + esc(u.grund) + '</div>').join('') + '</details>';
      s += '<div class="mut klein">Statische Analyse der Quelltexte (CSS, style-Attribute, SVG-Attribute, eindeutige JS-Zeichenketten) – keine Aussage über im Browser berechnete Werte.</div>';
      pfStand.innerHTML = s;
      pfListe.innerHTML = p.farben.length ? sortiert().map(f => karte(f)).join('') : '<div class="ps-leer mut">Keine Farbangaben gefunden.</div>';
    };
    const finde = key => palette && palette.farben.find(f => f.schluessel === key);
    const fundstellenHtml = f => (f.gekuerzt ? '<div class="mut klein ps-leer">Die ersten ' + f.fundstellen.length + ' von ' + (f.anzahl + f.indirekt) + ' Fundstellen.</div>' : '') + f.fundstellen.map(x => trefferZeile(x, '<span class="pf-datei" title="/' + esc(x.pfad) + '">' + esc(nameVon(x.pfad)) + ':' + x.zeile + '</span><span class="pf-art ' + esc(x.art) + '" title="' + ({direkt: 'Direkte Farbangabe', variable: 'Definition der CSS-Variable ' + esc(x.variable || ''), indirekt: 'Indirekte Verwendung über var(' + esc(x.variable || '') + ')' + (x.mehrdeutig ? ' – die Variable ist mehrfach mit unterschiedlichen Farben definiert; Zuordnung nicht eindeutig' : ''), js: 'Zeichenkette in JavaScript'}[x.art] || '') + '">' + ({direkt: 'direkt', variable: 'Variable', indirekt: x.mehrdeutig ? 'indirekt?' : 'indirekt', js: 'JS'}[x.art] || x.art) + '</span>')).join('');
    block.addEventListener('click', async e => {
      const kop = e.target.closest('[data-pf-kopieren]');
      if (kop) { try { await navigator.clipboard.writeText(kop.dataset.pfKopieren); melden(kop.dataset.pfKopieren + ' kopiert.', 'ok'); } catch (err) { melden('Kopieren nicht möglich.', 'fehler'); } return; }
      const ers = e.target.closest('[data-pf-ersetzen]');
      if (ers) { const f = finde(ers.closest('.pf-karte').dataset.key); if (f) ersetzen(f, null); return; }
      const det = e.target.closest('[data-pf-detail]');
      if (det) { const k = det.closest('.pf-karte'); const box = k.querySelector('.pf-fundstellen'); const f = finde(k.dataset.key); if (!f) return; if (box.hidden && !box.innerHTML) box.innerHTML = fundstellenHtml(f); box.hidden = !box.hidden; k.classList.toggle('offen', !box.hidden); }
    });
    // Interaktive Farbsuche (§27): exakt (gleiche RGB-Werte, Alpha getrennt ausgewiesen) und ähnliche als Vorschlag
    const geparst = () => F.parse(pfWert.value.trim());
    const farbeSuchen = () => {
      const c = geparst();
      if (!c) { pfTreffer.hidden = !pfWert.value.trim(); pfTreffer.innerHTML = '<div class="ps-warn">Keine gültige Farbangabe. Beispiele: #0DBFAF, rgb(13 191 175), hsl(170 87% 40%), white</div>'; pfKopieren.hidden = true; return; }
      pfKopieren.hidden = false; pfPicker.value = F.hex(c);
      if (!palette) { pfTreffer.hidden = false; pfTreffer.innerHTML = '<div class="mut">Die Farbanalyse läuft noch …</div>'; return; }
      const hex = F.hex(c).toUpperCase();
      const exakt = palette.farben.filter(f => f.hex === hex);
      const aehnlich = $('pf-aehnlich').checked ? palette.farben.filter(f => f.hex !== hex).map(f => ({f, d: F.abstand(c, f)})).filter(x => x.d <= 80).sort((a, b) => a.d - b.d).slice(0, 8) : [];
      let html = '<div class="pf-suchkopf"><span class="pf-probe' + (F.hell(c) > 0.85 ? ' hell' : '') + '" style="--c:' + cssFarbe({hex: F.hex(c), r: c.r, g: c.g, b: c.b, alpha: c.a < 1 ? c.a : null}) + '"><i></i></span><strong>' + esc(hex) + '</strong> <span class="mut">rgb(' + Math.round(c.r) + ' ' + Math.round(c.g) + ' ' + Math.round(c.b) + ')' + (c.a < 1 ? ' · ' + Math.round(c.a * 100) + ' % Deckkraft' : '') + '</span></div>';
      html += exakt.length ? '<div class="pf-abschnitt">Exakt: ' + exakt.length + (exakt.length === 1 ? ' Eintrag' : ' Einträge') + '</div>' + exakt.map(f => karte(f)).join('') : '<div class="pf-abschnitt mut">Diese Farbe kommt in der Website nicht vor.</div>';
      if (aehnlich.length) html += '<div class="pf-abschnitt">Ähnliche Farben (Vorschläge, nichts wird zusammengefasst)</div>' + aehnlich.map(x => karte(x.f, ' <span class="pf-abstand" title="RGB-Abstand: 0 % gleich, 100 % größtmöglich (Schwarz zu Weiß)">Δ ' + Math.round(x.d / 4.4157) + ' %</span>')).join('');
      pfTreffer.hidden = false; pfTreffer.innerHTML = html;
    };
    $('pf-suchen').addEventListener('click', farbeSuchen);
    pfWert.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); farbeSuchen(); } e.stopPropagation(); });
    pfWert.addEventListener('input', () => { const c = geparst(); pfKopieren.hidden = !c; if (c) pfPicker.value = F.hex(c); if (!pfWert.value.trim()) { pfTreffer.hidden = true; pfTreffer.innerHTML = ''; } });
    pfPicker.addEventListener('input', () => { pfWert.value = pfPicker.value.toUpperCase(); pfKopieren.hidden = false; farbeSuchen(); });
    $('pf-aehnlich').addEventListener('change', () => { if (!pfTreffer.hidden) farbeSuchen(); });
    pfKopieren.querySelectorAll('[data-pf-kopie]').forEach(b => b.addEventListener('click', async () => { const c = geparst(); if (!c) return; const t = b.dataset.pfKopie === 'rgb' ? 'rgb(' + Math.round(c.r) + ', ' + Math.round(c.g) + ', ' + Math.round(c.b) + ')' : F.hex(c).toUpperCase(); try { await navigator.clipboard.writeText(t); melden(t + ' kopiert.', 'ok'); } catch (err) { melden('Kopieren nicht möglich.', 'fehler'); } }));
    // ---- §31 Gezielte Farbersetzung: Dialog mit Fundstellenwahl, Vorschau über den Vergleichs-Tab, Anwenden als ein Vorgang ----
    const ersetzen = (() => {
      if (!KANN.schreiben) return () => melden('Dafür fehlt das Recht „bearbeiten“.', 'fehler');
      let dlg = null;
      const bau = () => {
        dlg = document.createElement('dialog'); dlg.className = 'ki-kontext-dialog fe-dialog'; dlg.id = 'dialog-farbe';
        dlg.innerHTML = '<form method="dialog"><h2>Farbe ersetzen</h2><div class="fe-farben">' +
          '<div class="fe-farbe"><span class="pf-probe" id="fe-alt-probe"><i></i></span><div><label>Bisherige Farbe</label><code id="fe-alt"></code></div></div><span class="fe-pfeil">→</span>' +
          '<div class="fe-farbe"><span class="pf-probe" id="fe-neu-probe"><i></i></span><div><label>Neue Farbe</label><input type="text" id="fe-neu" placeholder="#0DBFAF" autocomplete="off" spellcheck="false"></div><input type="color" id="fe-picker" aria-label="Neue Farbe wählen"></div></div>' +
          '<div class="fe-modi"><label><input type="radio" name="fe-modus" value="eine"> Nur diese Fundstelle</label><label><input type="radio" name="fe-modus" value="auswahl"> Ausgewählte Fundstellen</label><label><input type="radio" name="fe-modus" value="direkt" checked> Alle eindeutigen direkten Fundstellen</label><label><input type="radio" name="fe-modus" value="variablen"> Nur CSS-Variablendefinitionen</label></div>' +
          '<div class="fe-liste" id="fe-liste"></div><div class="fe-zahlen" id="fe-zahlen"></div><div class="fe-warn" id="fe-warn" hidden></div>' +
          '<div class="dialog-knoepfe"><button type="button" class="knopf still" value="abbrechen" data-schliessen-farbe>Abbrechen</button><button type="button" class="knopf primaer" id="fe-pruefen">Änderungen prüfen</button></div></form>';
        document.body.appendChild(dlg);
        dlg.querySelector('[data-schliessen-farbe]').addEventListener('click', () => dlg.close());
      };
      const probe = (el, c) => { el.style.setProperty('--c', c ? 'rgba(' + Math.round(c.r) + ',' + Math.round(c.g) + ',' + Math.round(c.b) + ',' + c.a + ')' : 'transparent'); el.classList.toggle('hell', !!c && F.hell(c) > 0.85); el.classList.toggle('alpha', !!c && c.a < 1); };
      return (f, startStelle) => {
        if (!dlg) bau();
        const alt = {r: f.r, g: f.g, b: f.b, a: f.alpha == null ? 1 : f.alpha};
        $('fe-alt').textContent = f.schluessel; probe($('fe-alt-probe'), alt);
        const neuFeld = $('fe-neu'), picker = $('fe-picker'), liste = $('fe-liste'), zahlen = $('fe-zahlen'), warn = $('fe-warn');
        neuFeld.value = ''; picker.value = f.hex.toLowerCase(); probe($('fe-neu-probe'), null);
        // Fundstellen: direkt/variable wählbar, JS-Zeichenketten als unsicher (nicht vorausgewählt), indirekte nur als Information
        const stellen = f.fundstellen.filter(x => x.art !== 'indirekt'), indirekt = f.fundstellen.filter(x => x.art === 'indirekt');
        const gruppen = new Map(); stellen.forEach((x, i) => { if (!gruppen.has(x.pfad)) gruppen.set(x.pfad, []); gruppen.get(x.pfad).push([x, i]); });
        liste.innerHTML = Array.from(gruppen.entries()).map(([pfad, l]) => '<details open><summary>' + ikon(typVon(pfad, false), 13) + esc(pfad) + ' <span class="mut">(' + l.length + ')</span>' + (Tabs.finden(pfad) && Tabs.istDirty(Tabs.finden(pfad)) ? '<span class="ps-dirty">ungespeichert</span>' : '') + '</summary>' +
          l.map(([x, i]) => '<label class="fe-stelle' + (x.art === 'js' ? ' unsicher' : '') + '"><input type="checkbox" data-i="' + i + '" data-art="' + esc(x.art) + '"><span class="ps-nr">Zeile ' + x.zeile + '</span><span class="pf-art ' + esc(x.art) + '">' + ({direkt: 'direkt', variable: 'Variable', js: 'JS – unsicher'}[x.art] || x.art) + '</span><span class="ps-snip">' + esc(x.text.slice(0, x.von)) + '<mark>' + esc(x.text.slice(x.von, x.von + x.laenge)) + '</mark>' + esc(x.text.slice(x.von + x.laenge)) + '</span></label>').join('') + '</details>').join('') +
          (indirekt.length ? '<details><summary class="mut">Indirekte Verwendungen über var() – ' + indirekt.length + ' (werden nicht geändert; die Variable wird an ihrer Definition angepasst)</summary>' + indirekt.map(x => '<div class="fe-stelle info"><span class="ps-nr">' + esc(nameVon(x.pfad)) + ':' + x.zeile + '</span><span class="ps-snip">' + esc(x.text) + '</span></div>').join('') + '</details>' : '');
        if (f.gekuerzt) liste.insertAdjacentHTML('beforeend', '<div class="fe-warn">Es werden nur die ersten ' + f.fundstellen.length + ' Fundstellen angeboten. Bitte in mehreren Schritten ersetzen.</div>');
        const kaesten = Array.from(liste.querySelectorAll('input[type=checkbox]'));
        const modusWahl = () => dlg.querySelector('input[name=fe-modus]:checked').value;
        const anwendenModus = () => {
          const m = modusWahl();
          kaesten.forEach(k => { const x = stellen[+k.dataset.i]; k.checked = m === 'eine' ? x === startStelle : m === 'direkt' ? x.art === 'direkt' || x.art === 'variable' : m === 'variablen' ? x.art === 'variable' : k.checked; k.disabled = m !== 'auswahl'; });
          zaehlen();
        };
        const zaehlen = () => {
          const gew = kaesten.filter(k => k.checked).map(k => stellen[+k.dataset.i]);
          const dateien = new Set(gew.map(x => x.pfad)), vars = new Set(gew.filter(x => x.art === 'variable').map(x => x.variable));
          const indirektBetroffen = indirekt.filter(x => vars.has(x.variable)).length;
          zahlen.innerHTML = '<span><b>' + dateien.size + '</b> ' + (dateien.size === 1 ? 'Datei' : 'Dateien') + '</span><span><b>' + gew.filter(x => x.art !== 'variable').length + '</b> direkte Änderungen</span><span><b>' + vars.size + '</b> CSS-Variablen</span><span><b>' + indirektBetroffen + '</b> mögliche indirekte Auswirkungen</span>';
          const unsicher = gew.filter(x => x.art === 'js').length;
          warn.hidden = !unsicher; warn.textContent = unsicher ? unsicher + ' unsichere Fundstelle(n) in JavaScript-Zeichenketten gewählt – bitte prüfen.' : '';
          $('fe-pruefen').disabled = !gew.length;
          return gew;
        };
        dlg.querySelectorAll('input[name=fe-modus]').forEach(r => { r.onchange = anwendenModus; });
        kaesten.forEach(k => { k.onchange = zaehlen; });
        if (startStelle) dlg.querySelector('input[name=fe-modus][value=eine]').checked = true; else dlg.querySelector('input[name=fe-modus][value=direkt]').checked = true;
        anwendenModus();
        const neuFarbe = () => { const c = F.parse(neuFeld.value.trim()); probe($('fe-neu-probe'), c); if (c) picker.value = F.hex(c).toLowerCase(); return c; };
        neuFeld.oninput = neuFarbe; picker.oninput = () => { neuFeld.value = picker.value.toUpperCase(); neuFarbe(); };
        $('fe-pruefen').onclick = async () => {
          const c = neuFarbe(); if (!c) { melden('Bitte eine gültige neue Farbe angeben.', 'fehler'); neuFeld.focus(); return; }
          const gew = zaehlen(); if (!gew.length) return;
          const dirty = Array.from(new Set(gew.map(x => x.pfad))).map(p => Tabs.finden(p)).filter(t => t && Tabs.istDirty(t));
          if (dirty.length && !(await Speichern.vorher('Vor der Farbersetzung müssen die betroffenen Dateien gespeichert sein.'))) return;
          const nach = neuFeld.value.trim();
          const {d} = await api.post('/farben/ersetzen', {vorschau: '1', von: f.schluessel, nach, stellen: JSON.stringify(gew.map(x => ({pfad: x.pfad, byte: x.byte, roh: x.roh})))});
          if (!d.ok) { melden(d.meldung || 'Vorschau fehlgeschlagen.', 'fehler'); return; }
          dlg.close();
          const stellen2 = gew.map(x => ({pfad: x.pfad, byte: x.byte, roh: x.roh})), basis = {}; d.dateien.forEach(x => { basis[x.pfad] = x.basis; });
          const vars = new Set(gew.filter(x => x.art === 'variable').map(x => x.variable)), indirektBetroffen = indirekt.filter(x => vars.has(x.variable)).length;
          await Vergleich.oeffnen({schluessel: 'farbe:' + f.schluessel, titel: 'Farbe ersetzen: ' + f.schluessel + ' → ' + F.hex(c).toUpperCase(), untertitel: d.anzahl + ' Fundstellen in ' + d.dateien.length + (d.dateien.length === 1 ? ' Datei' : ' Dateien'),
            hinweis: esc(d.text) + (indirektBetroffen ? ' ' + (vars.size === 1 ? 'Eine CSS-Variable besitzt' : vars.size + ' CSS-Variablen besitzen') + ' ' + indirektBetroffen + ' weitere indirekte Verwendungen.' : '') + ' Noch ist nichts geändert – erst „Jetzt ersetzen“ schreibt die Dateien.',
            dateien: d.dateien.map(x => ({pfad: x.pfad, art: 'geaendert', text: true, plus: null, minus: null, grund: x.anzahl + (x.anzahl === 1 ? ' Stelle' : ' Stellen'), vorher: x.vorher, nachher: x.nachher})),
            laden: async x => ({art: 'text', links: {bezeichnung: 'Bisher', text: x.vorher, titel: '/' + x.pfad}, rechts: {bezeichnung: 'Nach der Ersetzung', text: x.nachher, titel: '/' + x.pfad}}),
            aktionen: '<button type="button" class="knopf klein primaer" data-fe-anwenden>Jetzt ersetzen</button>',
            verdrahten: (el, vt) => el.querySelector('[data-fe-anwenden]').addEventListener('click', async () => {
              const k = el.querySelector('[data-fe-anwenden]'); k.disabled = true; k.textContent = 'Ersetzt …';
              const r = await api.post('/farben/ersetzen', {vorschau: '0', von: f.schluessel, nach, stellen: JSON.stringify(stellen2), basis: JSON.stringify(basis)});
              if (!r.d.ok) { k.disabled = false; k.textContent = 'Jetzt ersetzen'; melden(r.d.meldung || 'Ersetzen fehlgeschlagen.', 'fehler'); return; }
              melden(r.d.meldung, 'ok'); Tabs.schliessen(vt, true);
              await Baum.laden(); await Tabs.nachKi(r.d.dateien.map(x => x.pfad)); Seite.aktualisieren(); analysieren();
            })});
        };
        dlg.showModal(); neuFeld.focus();
      };
    })();
    tabSetzen(tab);
    return {
      oeffnen: begriff => { tabSetzen('text'); if (begriff) { feld.value = begriff; clearTimeout(timer); suchen(); } feld.focus(); feld.select(); },
      farben: wert => { tabSetzen('farben'); if (wert) { pfWert.value = wert; farbeSuchen(); } pfWert.focus(); },
      tab: tabSetzen, palette: () => palette, analysieren, gezeigt: () => { if (tab === 'farben' && !palette && !laedtPalette) analysieren(); },
    };
  })();

  // ---- Schnellauswahl (Strg + P): Datei nach Name oder Pfad öffnen ----
  const Schnell = (() => {
    const dialog = $('dialog-schnell'), feld = $('schnell-feld'), liste = $('schnell-liste'); let treffer = [], i = 0;
    const punkte = (d, f) => { const n = d.name.toLowerCase(), p = d.pfad.toLowerCase(); if (!f) return 1; if (n.startsWith(f)) return 4; if (n.includes(f)) return 3; if (p.includes(f)) return 2; return 0; };
    const render = () => {
      const f = feld.value.trim().toLowerCase();
      treffer = Baum.dateien().filter(d => !d.system).map(d => ({d, p: punkte(d, f)})).filter(x => x.p > 0).sort((a, b) => b.p - a.p || a.d.pfad.localeCompare(b.d.pfad)).slice(0, 40).map(x => x.d);
      i = Math.min(i, Math.max(0, treffer.length - 1));
      liste.innerHTML = treffer.length ? treffer.map((d, k) => '<div class="ed-schnell-eintrag' + (k === i ? ' aktiv' : '') + '" role="option" data-pfad="' + esc(d.pfad) + '">' + ikon(typVon(d.pfad, false), 15) + '<span>' + esc(d.name) + '</span><small>' + esc(ordnerVon(d.pfad) ? ordnerVon(d.pfad) + '/' : '') + '</small></div>').join('') : '<div class="ed-schnell-leer mut">Keine Datei gefunden.</div>';
      const a = liste.querySelector('.aktiv'); if (a && a.scrollIntoView) a.scrollIntoView({block: 'nearest'});
    };
    const waehlen = () => { const d = treffer[i]; dialog.close(); if (d) Tabs.oeffnen(d.pfad); };
    feld.addEventListener('input', () => { i = 0; render(); });
    feld.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown') { e.preventDefault(); i = Math.min(i + 1, treffer.length - 1); render(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); i = Math.max(i - 1, 0); render(); }
      else if (e.key === 'Enter') { e.preventDefault(); waehlen(); }
      else if (e.key === 'Escape') { e.preventDefault(); dialog.close(); }
      e.stopPropagation();
    });
    liste.addEventListener('click', e => { const el = e.target.closest('[data-pfad]'); if (!el) return; i = treffer.findIndex(d => d.pfad === el.dataset.pfad); waehlen(); });
    dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
    return {oeffnen: () => { feld.value = ''; i = 0; render(); dialog.showModal(); feld.focus(); }};
  })();

  // ---- Tasten außerhalb des Codes und Leistenknöpfe ----
  const Tasten = (() => {
    const inEingabe = e => { const t = e.target; return t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable); };
    const escape = () => {
      if (Menue.offen()) { Menue.schliessen(); return true; }
      if (Farben.offen()) { Farben.schliessen(); return true; }
      if (Suche.offen()) { Suche.schliessen(); return true; }
      const offenDialog = document.querySelector('dialog[open]'); if (offenDialog) { offenDialog.close('cancel'); return true; }
      if (Einblendungen.schliesseAlle(Tabs.aktiv())) return true;
      const f = $('baum-filter'); if (f && !f.hidden) { Baum.filterUmschalten(false); return true; }
      return false;
    };
    document.addEventListener('keydown', e => {
      if (e.target && e.target.closest && e.target.closest('.CodeMirror')) return; // im Code regelt CodeMirror (extraKeys)
      const strg = e.ctrlKey || e.metaKey, k = e.key.toLowerCase();
      if (e.key === 'Escape' && !inEingabe(e)) { if (escape()) e.preventDefault(); return; }
      if (strg && !e.altKey && k === 's') { e.preventDefault(); if (KANN.schreiben) { e.shiftKey ? Speichern.alle() : Speichern.aktiv(); } return; }
      if (strg && !e.shiftKey && !e.altKey && k === 'p') { e.preventDefault(); Schnell.oeffnen(); return; }
      if (strg && !e.shiftKey && !e.altKey && k === 'b' && !inEingabe(e)) { e.preventDefault(); Layout.baum(); return; }
      if (strg && e.shiftKey && k === 'f') { e.preventDefault(); Seite.projektsuche(); return; }
      if (inEingabe(e)) return;
      if (strg && k === 'f') { e.preventDefault(); Suche.oeffnen(false); return; }
      if (strg && k === 'h' && KANN.schreiben) { e.preventDefault(); Suche.oeffnen(true); return; }
      if (strg && k === 'g') { e.preventDefault(); Code.zeileDialog(); return; }
      if (e.key === 'F3') { e.preventDefault(); Suche.weiter(e.shiftKey ? -1 : 1); return; }
      if (e.altKey && k === 'z') { e.preventDefault(); Code.umbruch(); return; }
      if (strg && e.key === 'Tab') { e.preventDefault(); Tabs.naechster(e.shiftKey ? -1 : 1); return; }
      if (strg && k === 'w' && Tabs.aktiv()) { e.preventDefault(); Tabs.schliessen(Tabs.aktiv()); }
    });
    document.querySelectorAll('[data-befehl]').forEach(b => b.addEventListener('click', () => {
      const cm = Code.cm();
      switch (b.dataset.befehl) {
        case 'speichern': Speichern.aktiv(); break;
        case 'alle-speichern': Speichern.alle(); break;
        case 'rueckgaengig': cm.undo(); cm.focus(); break;
        case 'wiederholen': cm.redo(); cm.focus(); break;
        case 'suchen': Suche.oeffnen(false); break;
        case 'ersetzen': Suche.oeffnen(true); break;
        case 'umbruch': Code.umbruch(); break;
        case 'formatieren': Format.anwenden(); break;
        case 'dunkel': Code.dunkel(); break;
        case 'baum': Layout.baum(); break;
        case 'baum-auf': Layout.baum(true); break;
        case 'seite': Layout.seite(); break;
        case 'maximieren': Layout.maxi(); break;
        case 'mehr': {
          const r = b.getBoundingClientRect(), E = Code.einstellungen();
          Menue.zeigen(r.left, r.bottom + 2, [
            {text: 'Schrift größer (' + E.schrift + ' px)', aktion: () => Code.schrift(1)}, {text: 'Schrift kleiner', aktion: () => Code.schrift(-1)},
            {text: (E.leerzeichen ? '✓ ' : '') + 'Leerzeichen und Tabulatoren anzeigen', aktion: () => Code.leerzeichen()},
            {trenner: true}, {text: 'Zu Zeile …', aktion: () => Code.zeileDialog(), kuerzel: 'Strg+G'}, {text: 'Datei öffnen (Schnellauswahl) …', aktion: () => Schnell.oeffnen(), kuerzel: 'Strg+P'},
            {trenner: true}, {text: 'Tastenkürzel und Hilfe', aktion: () => { location.href = '/tipps#tipp-editor'; }}
          ]);
          break;
        }
      }
    }));
    return {escape};
  })();

  // ---- Start: Editor aufbauen, gemerkte Tabs wiederherstellen, Startdatei öffnen ----
  Code.init(); Einblendungen.init(); Layout.anwenden();
  // ---- Vergleich (Versionsstände, KI-Auftrag, ungespeicherte Änderungen) als virtueller Tab; Hülle: vergleich-ansicht.js (Phase 4) ----
  const Vergleich = (() => {
    const bereit = () => { if (!window.swVergleichAnsicht || !window.swVergleich || !window.Diff) { melden('Die Vergleichsansicht ist nicht geladen.', 'fehler'); return false; } return true; };
    const zeit = z => { const m = /^(\d{4})-(\d\d)-(\d\d)[ T](\d\d):(\d\d)/.exec(String(z || '')); return m ? m[3] + '.' + m[2] + '.' + m[1] + ', ' + m[4] + ':' + m[5] + ' Uhr' : (z || ''); };
    const info = i => ({bezeichnung: !i ? '' : i.art === 'arbeit' ? 'Aktueller Arbeitsstand' : (i.bezeichnung || 'Versionsstand'), zeit: i && i.zeit ? zeit(i.zeit) : ''});
    const norm = (x, bez) => !x ? {vorhanden: false} : x.vorhanden !== undefined ? x : {vorhanden: x.text != null || !!x.url, art: x.url ? 'bild' : 'text', inhalt: x.text, url: x.url, bytes: x.bytes};
    const oeffnen = async o => {
      if (!bereit()) return null;
      const t = Tabs.virtuell({schluessel: o.schluessel, titel: o.titel});
      if (t.ansicht) t.ansicht.zerstoeren();
      const laden = o.laden ? async x => { const r = await o.laden(x); if (!r) return null; return {links: norm(r.links), rechts: norm(r.rechts)}; } : null;
      let von = o.von, bis = o.bis;
      if (!von && o.laden) { // Bezeichnungen aus der ersten Ladeantwort (Farbersetzung liefert sie je Datei)
        const erste = o.dateien && o.dateien[0] ? await o.laden(o.dateien[0]) : null;
        if (erste) { von = {bezeichnung: (erste.links || {}).bezeichnung}; bis = {bezeichnung: (erste.rechts || {}).bezeichnung}; }
      }
      t.ansicht = window.swVergleichAnsicht(t.el, {titel: o.titel, untertitel: o.untertitel, hinweis: o.hinweis, dateien: o.dateien, laden, von, bis, aktionen: o.aktionen, start: o.start,
        verdrahten: o.verdrahten ? (el, api) => o.verdrahten(el, t, api) : null, dunkel: !!((Code.einstellungen() || {}).dunkel), schliessen: () => Tabs.schliessen(t, true)});
      await Tabs.aktivieren(t);
      return t;
    };
    const dateiLaden = (von, bis) => async x => { const r = await api.get('/vergleich/datei?pfad=' + encodeURIComponent(x.pfad) + '&von=' + encodeURIComponent(von) + '&bis=' + encodeURIComponent(bis)); return r.d.ok ? {links: r.d.von, rechts: r.d.bis} : null; };
    const staende = async (von, bis, pfad) => {
      const a = await api.get('/vergleich/uebersicht?von=' + encodeURIComponent(von) + '&bis=' + encodeURIComponent(bis));
      if (!a.d.ok) { melden(a.d.meldung || 'Vergleich nicht möglich.', 'fehler'); return null; }
      const v = info(a.d.von), b = info(a.d.bis);
      return oeffnen({schluessel: 'staende:' + von + ':' + bis, titel: 'Vergleich: ' + v.bezeichnung + ' → ' + b.bezeichnung, untertitel: a.d.anzahl + (a.d.anzahl === 1 ? ' Datei' : ' Dateien') + ' · +' + a.d.plus + ' −' + a.d.minus,
        dateien: a.d.dateien, von: v, bis: b, start: pfad || null, laden: dateiLaden(von, bis)});
    };
    const lauf = async (id, pfad) => {
      const a = await api.get('/vergleich/lauf/' + encodeURIComponent(id));
      if (!a.d.ok) { melden(a.d.meldung || 'Vergleich nicht möglich.', 'fehler'); return null; }
      if (!a.d.eindeutig) { melden(a.d.grund || 'Änderungsübersicht nicht verfügbar.', 'fehler'); return null; }
      const von = 's:' + a.d.von.id, bis = 's:' + a.d.bis.id;
      return oeffnen({schluessel: 'lauf:' + id, titel: 'Änderungen des KI-Auftrags', untertitel: a.d.anzahl + (a.d.anzahl === 1 ? ' Datei' : ' Dateien') + ' · +' + a.d.plus + ' −' + a.d.minus,
        dateien: a.d.dateien, von: info(a.d.von), bis: info(a.d.bis), start: pfad || null, laden: dateiLaden(von, bis)});
    };
    const lokal = async t => {
      if (!t || t.art !== 'text' || !t.doc) return null;
      const alt = t.gespeichert || '', neu = t.doc.getValue();
      return oeffnen({schluessel: 'lokal:' + t.pfad, titel: 'Ungespeicherte Änderungen: /' + t.pfad, dateien: [{pfad: t.pfad, art: 'geaendert', text: true, plus: null, minus: null}],
        von: {bezeichnung: 'Gespeicherte Fassung'}, bis: {bezeichnung: 'Im Editor (ungespeichert)'}, laden: async () => ({links: {vorhanden: true, art: 'text', inhalt: alt}, rechts: {vorhanden: true, art: 'text', inhalt: neu}})});
    };
    return {oeffnen, staende, lauf, lokal};
  })();

  (() => { const v = new URLSearchParams(location.search).get('vergleich'); if (!v) return; let m; if ((m = /^lauf:([\w-]+)$/.exec(v))) setTimeout(() => Vergleich.lauf(m[1]), 300); else if ((m = /^(s:\d+|arbeit):(s:\d+|arbeit)$/.exec(v))) setTimeout(() => Vergleich.staende(m[1], m[2]), 300); })();
  addEventListener('beforeunload', e => { if (Tabs.dirty().length) { e.preventDefault(); e.returnValue = ''; } });
  (async () => {
    const gemerkt = Tabs.gemerkt() || {offen: [], aktiv: null};
    const startDatei = daten.datei || '';
    const offen = (gemerkt.offen || []).filter(p => Baum.existiert(p));
    for (const p of offen) { if (p !== startDatei) await Tabs.oeffnen(p, {hintergrund: true}); }
    const erste = startDatei && Baum.existiert(startDatei) ? startDatei : (gemerkt.aktiv && Baum.existiert(gemerkt.aktiv) ? gemerkt.aktiv : offen[0] || '');
    const params = new URLSearchParams(location.search), zeileParam = parseInt(params.get('zeile') || '', 10), bisParam = parseInt(params.get('bis') || '', 10); // Sprung aus KI-Inspektor oder Dateiverweis (zeile, optional bis)
    if (erste) await Tabs.oeffnen(erste, zeileParam > 0 && erste === startDatei ? {zeile: zeileParam, markieren: bisParam >= zeileParam ? bisParam : zeileParam} : undefined); else { Code.leer(); Status.aktualisieren(); }
    if (zeileParam > 0) { try { history.replaceState(null, '', '/dateien?datei=' + encodeURIComponent(erste)); } catch (e) {} }
    Tabs.startFertig();
  })();
})();
