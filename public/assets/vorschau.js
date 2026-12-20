// Website-Vorschau als gemeinsame Komponente (UI-Auftrag Phase 2, 20.12.2026, §5–§14).
// Verwendung: window.swVorschau(wurzel, optionen) – baut Werkzeugleiste und Arbeitsfläche in das leere Element.
// optionen:
//   url        Basis-URL der Vorschau (https://<zufall>-<kennung>.domain/), Pflicht
//   pfad       Startseite relativ ('' = Startseite)
//   kontext    'vorschau' | 'ki' | 'editor' | 'verlauf' – eigener Speicher je Kontext (§7.6)
//   kennung    Projektkennung für den Speicherschlüssel
//   geraete    {desktop:{key:[b,h,name]}, tablet:{…}, mobil:{…}}  (aus Vorschauseite::GERAETE)
//   standard   {desktop:'kompakt', tablet:'standard', mobil:'standard'}
//   modi       erlaubte Modi, Standard ['flexibel','desktop','tablet','mobil'] (+ 'vergleich' nur auf der Vorschauseite)
//   startModus Modus beim ersten Öffnen (vorschau: 'flexibel', sonst 'desktop'); ansicht/geraet aus der URL überschreiben den Speicher
//   kompakt    schmale Leiste für Werkzeugbereiche (KI-Assistent, Editor)
//   seitenUrl  JSON mit den aufrufbaren Seiten (Standard /vorschau/seiten), null = keine Seitenauswahl
//   grossUrl   Ziel für „Vorschau in neuem Tab“ innerhalb der Anwendung (z. B. '/vorschau'; null = Vorschau-URL selbst)
//   knoepfe    zusätzliche Knöpfe rechts [{ikon, tipp, fn, klasse}] – jedes Element bekommt .el (den Knopf) zugewiesen
//   ki         Rückruf für „Mit KI bearbeiten“ (Phase 3); fehlt er, gibt es den Knopf nicht
//   onSeite(pfad, titel), onLaden(iframe)  Rückrufe
// Rückgabe: {setzeSeite(pfad), aktualisieren(), pfad(), modus(m), zustand(), iframe(), zerstoeren()}
window.swVorschau = function (wurzel, opt) {
  opt = opt || {};
  const IK = window.swIkon || (n => '');
  const ZOOM = [0.25, 0.5, 0.67, 0.75, 0.9, 1, 1.25, 1.5, 2];
  const MODI = (opt.modi || ['flexibel', 'desktop', 'tablet', 'mobil']).filter(m => ['flexibel', 'desktop', 'tablet', 'mobil', 'vergleich'].includes(m));
  const NAMEN = {flexibel: 'Flexibel', desktop: 'Desktop', tablet: 'Tablet', mobil: 'Mobil', vergleich: 'Vergleich'};
  const SETS = {dm: ['desktop', 'mobil'], dt: ['desktop', 'tablet'], tm: ['tablet', 'mobil'], dtm: ['desktop', 'tablet', 'mobil']};
  const SETNAMEN = {dm: 'Desktop und Mobil', dt: 'Desktop und Tablet', tm: 'Tablet und Mobil', dtm: 'Desktop, Tablet und Mobil'};
  const RAND = {desktop: 1, tablet: 5, mobil: 6, flexibel: 1};
  const url = String(opt.url || '').replace(/\/?$/, '/');
  let origin = null; try { origin = new URL(url).origin; } catch (e) { origin = null; }
  const geraete = opt.geraete || {};
  const standard = Object.assign({desktop: 'kompakt', tablet: 'standard', mobil: 'standard'}, opt.standard || {});
  const SCHLUESSEL = 'sw-vs-' + (opt.kontext || 'vorschau') + '-' + (opt.kennung || '');

  // ---- Zustand (§7.6) ----
  const lese = () => { try { return JSON.parse(localStorage.getItem(SCHLUESSEL) || 'null') || {}; } catch (e) { return {}; } };
  const z = Object.assign({modus: opt.startModus || 'flexibel', geraet: {}, eigen: null, quer: false, zoom: 'auto', set: 'dm', gemeinsam: true, flexBreite: null}, lese());
  z.geraet = Object.assign({}, standard, z.geraet || {});
  if (!MODI.includes(z.modus)) z.modus = MODI.includes(opt.startModus) ? opt.startModus : MODI[0];
  if (opt.ansicht && MODI.includes(opt.ansicht)) z.modus = opt.ansicht;
  if (opt.geraetKey) { for (const typ of ['desktop', 'tablet', 'mobil']) if (geraete[typ] && geraete[typ][opt.geraetKey]) { z.geraet[typ] = opt.geraetKey; z.eigen = null; } }
  const merken = () => { try { localStorage.setItem(SCHLUESSEL, JSON.stringify({modus: z.modus, geraet: z.geraet, eigen: z.eigen, quer: z.quer, zoom: z.zoom, set: z.set, gemeinsam: z.gemeinsam, flexBreite: z.flexBreite})); } catch (e) {} };

  let pfad = String(opt.pfad || '').replace(/^\/+/, '');
  let titel = '';
  let seiten = null;              // [{pfad, titel}]
  const verlauf = [pfad]; let pos = 0; let erwartet = null;
  let geladen = null;             // Zeitpunkt des letzten Ladens
  let rahmen = [];                // [{el, iframe, typ, b, h, name}]
  let ziehen = null;

  // ---- Aufbau ----
  const el = (tag, klasse, inhalt) => { const e = document.createElement(tag); if (klasse) e.className = klasse; if (inhalt != null) e.innerHTML = inhalt; return e; };
  const knopf = (ikon, tipp, fn, klasse) => { const b = el('button', 'ikon ' + (klasse || ''), IK(ikon)); b.type = 'button'; b.dataset.tipp = tipp; b.setAttribute('aria-label', tipp); b.addEventListener('click', fn); return b; };
  wurzel.classList.add('vs'); if (opt.kompakt) wurzel.classList.add('kompakt');
  wurzel.innerHTML = '';
  const leiste = el('div', 'vs-leiste'), hinweis = el('div', 'vs-hinweis'), buehne = el('div', 'vs-buehne');
  hinweis.hidden = true;
  wurzel.append(leiste, hinweis, buehne);

  // Links: Navigation und Seitenauswahl
  const gNav = el('div', 'vs-gruppe vs-nav');
  const bZurueck = knopf('zurueck', 'Zurück', () => springe(-1));
  const bVor = knopf('vorwaerts', 'Vorwärts', () => springe(1));
  const bStart = knopf('start', 'Startseite', () => oeffne(''));
  const seitenWahl = el('details', 'vs-seiten sw-klapp');
  const seitenZusammen = el('summary', '', '<span class="vs-seite-ikon">' + IK('seiten') + '</span><span class="vs-seite-name">Startseite</span>' + IK('pfeil'));
  seitenZusammen.dataset.tipp = 'Seite der Website auswählen';
  const seitenMenue = el('div', 'vs-menue vs-seiten-menue');
  const seitenSuche = el('input', 'vs-suche'); seitenSuche.type = 'search'; seitenSuche.placeholder = 'Seite suchen …'; seitenSuche.setAttribute('aria-label', 'Seite suchen');
  const seitenListe = el('div', 'vs-seiten-liste', '<div class="vs-leer">Lädt …</div>');
  seitenMenue.append(seitenSuche, seitenListe); seitenWahl.append(seitenZusammen, seitenMenue);
  gNav.append(bZurueck, bVor, bStart);
  if (opt.seitenUrl !== null) gNav.append(seitenWahl);
  seitenWahl.addEventListener('toggle', () => { if (seitenWahl.open) { seitenLaden(); setTimeout(() => seitenSuche.focus(), 30); } });
  seitenSuche.addEventListener('input', () => seitenZeichnen());

  // Mitte: Modi, Gerät, Maße
  const gModi = el('div', 'vs-gruppe vs-mitte');
  const modi = el('nav', 'umschalter klein vs-modi'); modi.setAttribute('aria-label', 'Darstellungsmodus');
  MODI.forEach(m => { const b = el('button', '', (IK(m) || '') + '<span>' + NAMEN[m] + '</span>'); b.type = 'button'; b.dataset.modus = m; b.dataset.tipp = m === 'flexibel' ? 'Volle Breite, passt sich dem Fenster an' : (m === 'vergleich' ? 'Mehrere Geräte nebeneinander' : NAMEN[m] + '-Auflösungen'); b.addEventListener('click', () => modusSetzen(m)); modi.append(b); });
  const geraetWahl = el('details', 'vs-geraete sw-klapp');
  const geraetZusammen = el('summary', '', '<span class="vs-geraet-name"></span>' + IK('pfeil'));
  geraetZusammen.dataset.tipp = 'Auflösung wählen';
  const geraetMenue = el('div', 'vs-menue vs-geraete-menue');
  geraetWahl.append(geraetZusammen, geraetMenue);
  const masse = el('span', 'vs-masse mut');
  gModi.append(modi, geraetWahl, masse);

  // Rechts: Zoom, Drehen, Aktualisieren, Tab, Vollbild, KI; Dreipunkt-Menü mit den seltener genutzten
  const gRechts = el('div', 'vs-gruppe vs-rechts');
  const bMinus = knopf('zoom-minus', 'Verkleinern', () => zoomSchritt(-1), 'vs-sek');
  const zoomWahl = el('details', 'vs-zoom sw-klapp');
  const zoomZusammen = el('summary', '', '<span class="vs-zoom-wert">100 %</span>'); zoomZusammen.dataset.tipp = 'Zoomfaktor';
  const zoomMenue = el('div', 'vs-menue vs-zoom-menue');
  zoomWahl.append(zoomZusammen, zoomMenue);
  const bPlus = knopf('zoom-plus', 'Vergrößern', () => zoomSchritt(1), 'vs-sek');
  const bPassen = knopf('einpassen', 'Einpassen – das ganze Gerät sichtbar', () => { z.zoom = 'auto'; merken(); zeichnen(); }, 'vs-sek');
  const bDrehen = knopf('drehen', 'Gerät drehen', drehen, 'vs-sek');
  const bNeu = knopf('neu-laden', 'Vorschau aktualisieren – sie lädt bei Änderungen am Arbeitsstand auch von selbst neu', aktualisieren);
  const bTab = knopf('tab', opt.grossUrl ? 'Vorschau in neuem Tab öffnen' : 'In neuem Tab öffnen', neuerTab, 'vs-sek');
  const bVoll = knopf('vollbild', 'Vollbild', vollbild, 'vs-sek');
  // Beschrifteter Hauptknopf (K1 §7.1): hinter der Seitenauswahl, primäre Farbe, Beschriftung dauerhaft sichtbar
  let bKi = null;
  if (opt.ki) {
    bKi = el('button', 'knopf primaer vs-ki', IK('cursor-ki') + '<span>Mit KI bearbeiten</span>'); bKi.type = 'button';
    bKi.dataset.tipp = 'Wählen Sie direkt auf Ihrer Website einen Text, ein Bild oder einen anderen Bereich aus und beschreiben Sie die gewünschte Änderung.';
    bKi.setAttribute('aria-pressed', 'false'); bKi.addEventListener('click', () => opt.ki(api));
    gNav.append(bKi);
  }
  const mehr = el('details', 'vs-mehr sw-klapp'); const mehrZusammen = el('summary', 'ikon', IK('mehr')); mehrZusammen.dataset.tipp = 'Weitere Funktionen'; mehrZusammen.setAttribute('aria-label', 'Weitere Funktionen');
  const mehrMenue = el('div', 'vs-menue vs-mehr-menue'); mehr.append(mehrZusammen, mehrMenue);
  const stand = el('span', 'vs-stand mut'); stand.dataset.tipp = 'Die Vorschau lädt bei jeder Änderung am Arbeitsstand von selbst neu';
  gRechts.append(bMinus, zoomWahl, bPlus, bPassen, bDrehen, bNeu, bTab, bVoll);
  (opt.knoepfe || []).forEach(k => { k.el = knopf(k.ikon, k.tipp, () => k.fn(api), k.klasse || ''); gRechts.append(k.el); });
  gRechts.append(mehr, stand);
  leiste.append(gNav, gModi, gRechts);
  // Dreipunkt-Menü: dieselben Funktionen mit Beschriftung (werden per CSS nur bei Platzmangel gezeigt)
  [['zoom-minus', 'Verkleinern', () => zoomSchritt(-1)], ['zoom-plus', 'Vergrößern', () => zoomSchritt(1)], ['einpassen', 'Einpassen', () => { z.zoom = 'auto'; merken(); zeichnen(); }], ['drehen', 'Gerät drehen', drehen], ['tab', 'In neuem Tab öffnen', neuerTab], ['vollbild', 'Vollbild', vollbild]]
    .forEach(([ik, text, fn]) => { const b = el('button', 'vs-menue-eintrag', IK(ik) + '<span>' + text + '</span>'); b.type = 'button'; b.addEventListener('click', () => { mehr.open = false; fn(); }); mehrMenue.append(b); });
  ZOOM.forEach(s => { const b = el('button', 'vs-menue-eintrag', '<span>' + Math.round(s * 100) + ' %</span>'); b.type = 'button'; b.dataset.zoom = String(s); b.addEventListener('click', () => { z.zoom = s; zoomWahl.open = false; merken(); zeichnen(); }); zoomMenue.append(b); });
  const bAuto = el('button', 'vs-menue-eintrag', IK('einpassen') + '<span>Einpassen</span>'); bAuto.type = 'button'; bAuto.dataset.zoom = 'auto'; bAuto.addEventListener('click', () => { z.zoom = 'auto'; zoomWahl.open = false; merken(); zeichnen(); }); zoomMenue.append(bAuto);

  // ---- Geräte ----
  const preset = typ => { const g = geraete[typ] || {}; const k = z.geraet[typ]; return g[k] ? {key: k, b: g[k][0], h: g[k][1], name: g[k][2]} : (Object.keys(g)[0] ? {key: Object.keys(g)[0], b: g[Object.keys(g)[0]][0], h: g[Object.keys(g)[0]][1], name: g[Object.keys(g)[0]][2]} : {key: '', b: 1280, h: 800, name: typ}); };
  const aktiv = typ => { // wirksame Maße für einen Gerätetyp (Benutzerdefiniert, Drehung)
    const p = preset(typ); let b = p.b, h = p.h, name = p.name;
    if (z.eigen && z.eigen.typ === typ) { b = z.eigen.b; h = z.eigen.h; name = 'Benutzerdefiniert'; }
    if (z.quer && typ !== 'desktop') { const t = b; b = h; h = t; }
    return {typ, b, h, name, key: p.key};
  };
  const geraetMenueZeichnen = () => {
    geraetMenue.innerHTML = '';
    if (z.modus === 'vergleich') {
      Object.keys(SETS).forEach(k => { const b = el('button', 'vs-menue-eintrag' + (z.set === k ? ' aktiv' : ''), '<span>' + SETNAMEN[k] + '</span>'); b.type = 'button'; b.addEventListener('click', () => { z.set = k; geraetWahl.open = false; merken(); zeichnen(); }); geraetMenue.append(b); });
      const l = el('label', 'vs-menue-schalter', '<input type="checkbox"' + (z.gemeinsam ? ' checked' : '') + '> <span>Unterseite in allen Geräten gemeinsam wechseln</span>');
      l.querySelector('input').addEventListener('change', e => { z.gemeinsam = e.target.checked; merken(); });
      geraetMenue.append(l);
      return;
    }
    const typ = z.modus, g = geraete[typ] || {};
    Object.keys(g).forEach(k => { const [b, h, name] = g[k]; const kn = el('button', 'vs-menue-eintrag' + (!z.eigen && z.geraet[typ] === k ? ' aktiv' : ''), '<span>' + name + '</span><span class="mut">' + b + ' × ' + h + '</span>'); kn.type = 'button'; kn.addEventListener('click', () => { z.geraet[typ] = k; z.eigen = null; geraetWahl.open = false; merken(); zeichnen(); }); geraetMenue.append(kn); });
    const eigen = el('div', 'vs-eigen', '<span class="mut">Benutzerdefiniert</span><input type="number" min="240" max="4096" step="1" aria-label="Breite" placeholder="Breite"> × <input type="number" min="240" max="4096" step="1" aria-label="Höhe" placeholder="Höhe"><button type="button" class="knopf klein">Übernehmen</button>');
    const [iB, iH] = eigen.querySelectorAll('input'); const a = aktiv(typ); iB.value = z.quer && typ !== 'desktop' ? a.h : a.b; iH.value = z.quer && typ !== 'desktop' ? a.b : a.h;
    const uebernehmen = () => { const b = Math.round(+iB.value), h = Math.round(+iH.value); if (!(b >= 240 && b <= 4096 && h >= 240 && h <= 4096)) { window.swMelden && window.swMelden('Bitte Breite und Höhe zwischen 240 und 4096 Pixeln angeben.', 'fehler'); return; } z.eigen = {typ, b, h}; geraetWahl.open = false; merken(); zeichnen(); };
    eigen.querySelector('button').addEventListener('click', uebernehmen);
    eigen.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); uebernehmen(); } });
    geraetMenue.append(eigen);
  };

  // ---- Arbeitsfläche ----
  const rahmenBauen = typ => {
    const platz = el('div', 'vs-platz'), g = el('div', 'vs-geraet vs-' + typ), lab = el('div', 'vs-label');
    const f = document.createElement('iframe'); f.title = 'Vorschau des Arbeitsstands'; f.setAttribute('loading', 'eager');
    f.addEventListener('load', () => { geladen = Date.now(); standSchreiben(); if (opt.onLaden) opt.onLaden(f); });
    g.append(f); lab.hidden = true; platz.append(g, lab);
    return {el: platz, geraet: g, label: lab, iframe: f, typ};
  };
  const flaeche = () => { const r = buehne.getBoundingClientRect(); return {w: Math.max(0, r.width), h: Math.max(0, r.height)}; };
  const zeichnen = () => {
    const vergleich = z.modus === 'vergleich';
    const typen = vergleich ? SETS[z.set] || SETS.dm : [z.modus];
    // Rahmen anlegen oder abbauen – iframes nur so viele wie nötig (§14, §73)
    const noetig = typen.length;
    while (rahmen.length > noetig) { const r = rahmen.pop(); r.el.remove(); }
    while (rahmen.length < noetig) { const r = rahmenBauen(typen[rahmen.length]); rahmen.push(r); buehne.append(r.el); r.iframe.src = url + pfad; }
    buehne.classList.toggle('vs-vergleich', vergleich);
    buehne.classList.toggle('vs-flexibel', z.modus === 'flexibel');
    const zieht = buehne.classList.contains('zieht'); // während des Ziehens bleiben Griffe und Maßanzeige bestehen
    if (!zieht) buehne.querySelectorAll('.vs-griff, .vs-abmessung').forEach(x => x.remove());
    const fl = flaeche(); const innen = 24; // 12 px Rand je Seite (§7.1)
    let s = 1;
    if (z.modus === 'flexibel') {
      const r = rahmen[0]; r.typ = 'flexibel'; r.geraet.className = 'vs-geraet vs-flexibel'; r.label.hidden = true;
      const zoom = z.zoom === 'auto' ? 1 : z.zoom;
      const maxB = Math.max(280, fl.w - innen - 2 * RAND.flexibel), maxH = Math.max(200, fl.h - innen - 2 * RAND.flexibel);
      const breite = z.flexBreite ? Math.min(z.flexBreite, maxB) : maxB;
      const hoehe = maxH;
      r.b = Math.round(breite / zoom); r.h = Math.round(hoehe / zoom); s = zoom;
      r.geraet.style.setProperty('--b', r.b + 'px'); r.geraet.style.setProperty('--h', r.h + 'px'); r.geraet.style.setProperty('--s', s);
      r.geraet.style.width = breite + 'px'; r.geraet.style.height = hoehe + 'px';
      r.iframe.width = r.b; r.iframe.height = r.h;
      masse.textContent = r.b + ' × ' + r.h + ' px';
      // Griffe links und rechts (§8)
      if (!zieht) ['links', 'rechts'].forEach(seite => { const gr = el('div', 'vs-griff vs-griff-' + seite); gr.title = 'Breite ziehen · Doppelklick: volle Breite'; gr.setAttribute('role', 'separator'); gr.setAttribute('aria-orientation', 'vertical'); gr.addEventListener('pointerdown', e => griffStart(e, seite)); gr.addEventListener('dblclick', () => { z.flexBreite = null; merken(); zeichnen(); }); buehne.append(gr); });
      requestAnimationFrame(griffePositionieren);
    } else {
      const masseListe = typen.map(aktiv);
      const rand = t => 2 * (RAND[t] || 1);
      if (vergleich) {
        const summeB = masseListe.reduce((a, m) => a + m.b, 0), gaps = 24 * (typen.length - 1) + innen, raender = masseListe.reduce((a, m) => a + rand(m.typ), 0);
        s = Math.min(1, (fl.w - gaps - raender) / summeB, ...masseListe.map(m => (fl.h - innen - 36 - rand(m.typ)) / m.h));
      } else {
        const m = masseListe[0];
        s = z.zoom === 'auto' ? Math.min(1, (fl.w - innen - rand(m.typ)) / m.b, (fl.h - innen - rand(m.typ)) / m.h) : z.zoom;
      }
      s = Math.max(0.05, Math.round(s * 1000) / 1000);
      rahmen.forEach((r, i) => {
        const m = masseListe[i]; r.typ = m.typ; r.b = m.b; r.h = m.h; r.name = m.name;
        r.geraet.className = 'vs-geraet vs-' + m.typ + (z.quer && m.typ !== 'desktop' ? ' vs-quer' : '');
        r.geraet.style.width = ''; r.geraet.style.height = '';
        r.geraet.style.setProperty('--b', m.b + 'px'); r.geraet.style.setProperty('--h', m.h + 'px'); r.geraet.style.setProperty('--s', s);
        r.iframe.width = m.b; r.iframe.height = m.h;
        r.label.hidden = !vergleich; if (vergleich) r.label.textContent = NAMEN[m.typ] + ' · ' + m.b + ' × ' + m.h;
      });
      const m = masseListe[0];
      masse.textContent = vergleich ? masseListe.map(x => x.b + ' × ' + x.h).join(' · ') : m.b + ' × ' + m.h + ' px';
      geraetZusammen.querySelector('.vs-geraet-name').textContent = vergleich ? SETNAMEN[z.set] : m.name;
    }
    zoomZusammen.querySelector('.vs-zoom-wert').textContent = Math.round(s * 100) + ' %';
    zoomMenue.querySelectorAll('[data-zoom]').forEach(b => b.classList.toggle('aktiv', b.dataset.zoom === String(z.zoom)));
    modi.querySelectorAll('[data-modus]').forEach(b => { const an = b.dataset.modus === z.modus; b.classList.toggle('aktiv', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
    geraetWahl.hidden = z.modus === 'flexibel';
    const drehbar = z.modus === 'tablet' || z.modus === 'mobil';
    [bDrehen].forEach(b => { b.disabled = !drehbar; });
    mehrMenue.querySelectorAll('button').forEach(b => { if (b.textContent.includes('drehen')) b.disabled = !drehbar; });
    bMinus.disabled = s <= ZOOM[0] + 0.001; bPlus.disabled = s >= ZOOM[ZOOM.length - 1] - 0.001;
    if (!geraetWahl.open) geraetMenueZeichnen(); // offenes Menü (Eingabe läuft) nicht neu aufbauen
    navKnoepfe();
  };
  geraetWahl.addEventListener('toggle', () => { if (geraetWahl.open) geraetMenueZeichnen(); });
  const griffePositionieren = () => {
    const r = rahmen[0]; if (!r || z.modus !== 'flexibel') return;
    const fl = flaeche(), b = r.geraet.getBoundingClientRect().width, links = (fl.w - b) / 2;
    const gl = buehne.querySelector('.vs-griff-links'), gr = buehne.querySelector('.vs-griff-rechts');
    if (gl) gl.style.left = Math.max(0, links - 10) + 'px'; if (gr) gr.style.left = Math.min(fl.w - 8, links + b + 2) + 'px';
  };
  const griffStart = (e, seite) => {
    e.preventDefault(); const gr = e.currentTarget; gr.setPointerCapture(e.pointerId); buehne.classList.add('zieht');
    const fl = flaeche(), startX = e.clientX, startB = rahmen[0].geraet.getBoundingClientRect().width, maxB = fl.w - 24 - 2 * RAND.flexibel;
    const anzeige = el('div', 'vs-abmessung'); buehne.append(anzeige); anzeige.textContent = rahmen[0].b + ' × ' + rahmen[0].h + ' px';
    const bewegen = ev => { const d = (ev.clientX - startX) * (seite === 'rechts' ? 2 : -2); const b = Math.max(280, Math.min(maxB, Math.round(startB + d))); z.flexBreite = b >= maxB - 2 ? null : b; zeichnen(); griffePositionieren(); anzeige.textContent = rahmen[0].b + ' × ' + rahmen[0].h + ' px'; };
    const ende = () => { gr.removeEventListener('pointermove', bewegen); gr.removeEventListener('pointerup', ende); gr.removeEventListener('pointercancel', ende); buehne.classList.remove('zieht'); anzeige.remove(); merken(); };
    gr.addEventListener('pointermove', bewegen); gr.addEventListener('pointerup', ende); gr.addEventListener('pointercancel', ende);
  };

  // ---- Bedienung ----
  function modusSetzen(m) { if (!MODI.includes(m) || m === z.modus) return; z.modus = m; if (m !== 'flexibel' && z.zoom !== 'auto' && z.zoom > 1) z.zoom = 'auto'; merken(); zeichnen(); }
  function zoomSchritt(richtung) {
    const s = parseFloat(rahmen[0] ? rahmen[0].geraet.style.getPropertyValue('--s') : '1') || 1;
    let i = richtung > 0 ? ZOOM.findIndex(x => x > s + 0.001) : ZOOM.length - 1 - [...ZOOM].reverse().findIndex(x => x < s - 0.001);
    if (richtung > 0 && i < 0) i = ZOOM.length - 1; if (richtung < 0 && i >= ZOOM.length) i = 0;
    z.zoom = ZOOM[Math.max(0, Math.min(ZOOM.length - 1, i))]; merken(); zeichnen();
  }
  function drehen() { if (z.modus !== 'tablet' && z.modus !== 'mobil') return; z.quer = !z.quer; merken(); zeichnen(); }
  function aktualisieren() { rahmen.forEach(r => { r.iframe.src = url + (z.gemeinsam || r === rahmen[0] ? pfad : (r.pfad || pfad)); }); }
  function neuerTab() {
    let ziel = url + pfad;
    if (opt.grossUrl) { const q = new URLSearchParams(); q.set('ansicht', z.modus === 'vergleich' ? 'desktop' : z.modus); if (z.modus !== 'flexibel' && z.modus !== 'vergleich' && !z.eigen) q.set('geraet', z.geraet[z.modus] || ''); if (pfad) q.set('pfad', pfad); ziel = opt.grossUrl + '?' + q.toString(); }
    window.open(ziel, 'skaldwerk-vorschau', 'noopener');
  }
  function vollbild() { if (document.fullscreenElement) { document.exitFullscreen(); return; } if (wurzel.requestFullscreen) wurzel.requestFullscreen().catch(() => {}); }
  document.addEventListener('fullscreenchange', () => { bVoll.dataset.tipp = document.fullscreenElement ? 'Vollbild beenden' : 'Vollbild'; requestAnimationFrame(zeichnen); });
  function oeffne(p, ohneVerlauf) {
    p = String(p || '').replace(/^\/+/, '');
    if (!ohneVerlauf && p !== pfad) { verlauf.splice(pos + 1); verlauf.push(p); pos = verlauf.length - 1; }
    pfad = p; erwartet = p;
    rahmen.forEach((r, i) => { if (i === 0 || z.gemeinsam) { r.pfad = p; r.iframe.src = url + p; } });
    seitenWahl.open = false; seitenName(); navKnoepfe();
    if (opt.onSeite) opt.onSeite(pfad, titel);
  }
  function springe(d) { const n = pos + d; if (n < 0 || n >= verlauf.length) return; pos = n; oeffne(verlauf[n], true); }
  const navKnoepfe = () => { bZurueck.disabled = pos <= 0; bVor.disabled = pos >= verlauf.length - 1; bStart.disabled = pfad === ''; };
  const seitenName = () => {
    const s = seiten && seiten.find(x => x.pfad === pfad);
    const name = pfad === '' ? 'Startseite' : (titel || (s && s.titel) || '/' + pfad);
    seitenZusammen.querySelector('.vs-seite-name').textContent = name;
    seitenZusammen.dataset.tipp = pfad === '' ? 'Startseite' + (titel ? ' – ' + titel : '') : '/' + pfad;
  };
  let seitenLaedt = false, seitenZeit = 0;
  function seitenLaden(neu) {
    if (opt.seitenUrl === null) return; if ((seiten && !neu) || seitenLaedt) return; seitenLaedt = true;
    fetch(opt.seitenUrl || '/vorschau/seiten', {headers: {'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store'}).then(r => r.json()).then(d => { seiten = d.seiten || []; seitenLaedt = false; seitenZeit = Date.now(); seitenZeichnen(); seitenName(); }).catch(() => { seitenLaedt = false; seitenListe.innerHTML = '<div class="vs-leer">Die Seitenliste konnte nicht geladen werden.</div>'; });
  }
  function seitenZeichnen() {
    if (!seiten) return;
    const q = seitenSuche.value.trim().toLowerCase();
    const liste = seiten.filter(s => !q || s.titel.toLowerCase().includes(q) || s.pfad.toLowerCase().includes(q));
    seitenListe.innerHTML = '';
    if (!liste.length) { seitenListe.innerHTML = '<div class="vs-leer">' + (seiten.length ? 'Keine Seite passt zur Suche.' : 'Diese Website hat noch keine HTML-Seiten.') + '</div>'; return; }
    liste.forEach(s => {
      const b = el('button', 'vs-menue-eintrag vs-seite' + (s.pfad === pfad || (s.pfad === 'index.html' && pfad === '') ? ' aktiv' : ''), '<span class="vs-seite-titel"></span><span class="vs-seite-pfad mut"></span>');
      b.type = 'button'; b.querySelector('.vs-seite-titel').textContent = s.titel || s.pfad; b.querySelector('.vs-seite-pfad').textContent = '/' + s.pfad;
      b.addEventListener('click', () => oeffne(s.pfad === 'index.html' ? '' : s.pfad));
      seitenListe.append(b);
    });
  }
  const standSchreiben = () => { if (geladen === null) { stand.textContent = 'lädt …'; return; } stand.textContent = 'Stand: ' + (window.swZeitText ? window.swZeitText(Math.round((Date.now() - geladen) / 1000)) : ''); };
  const standTimer = setInterval(standSchreiben, 30000);

  // Nachrichten der Vorschau (nur vom eigenen Ursprung, §23): aktuelle Unterseite, gelöschte Seite
  const nachricht = e => {
    if (!origin || e.origin !== origin || !e.data || typeof e.data !== 'object') return;
    const r = rahmen.find(x => x.iframe.contentWindow === e.source); if (!r) return;
    const d = e.data;
    if (d.skaldwerk === 'seite') {
      const p = String(d.pfad || '').replace(/^\/+/, '').replace(/^index\.html$/, '');
      r.pfad = p;
      if (r !== rahmen[0] && !z.gemeinsam) return;
      if (r === rahmen[0]) titel = typeof d.titel === 'string' ? d.titel.slice(0, 200) : '';
      if (p !== pfad) { if (erwartet === p) erwartet = null; else { verlauf.splice(pos + 1); verlauf.push(p); pos = verlauf.length - 1; } pfad = p; if (z.gemeinsam) rahmen.forEach(x => { if (x !== r && x.pfad !== p) { x.pfad = p; x.iframe.src = url + p; } }); if (opt.onSeite) opt.onSeite(pfad, titel); }
      else { erwartet = null; }
      seitenName(); navKnoepfe(); if (Date.now() - seitenZeit > 10000) seitenLaden(true);
    } else if (d.skaldwerk === 'fehlt') {
      const p = String(d.pfad || '').replace(/^\/+/, '');
      if (window.swMelden) window.swMelden('Die Seite /' + p + ' gibt es nicht mehr. Die Vorschau zeigt die Startseite.', 'info');
      if (p !== '') oeffne('');
    }
  };
  window.addEventListener('message', nachricht);

  // Größenänderung: Flexibel und Einpassen neu berechnen (zusammengefasst)
  let timer = null;
  const ro = window.ResizeObserver ? new ResizeObserver(() => { clearTimeout(timer); timer = setTimeout(() => { zeichnen(); }, 40); }) : null;
  if (ro) ro.observe(buehne); else window.addEventListener('resize', zeichnen);

  // ---- Start ----
  zeichnen(); seitenName(); standSchreiben();
  if (opt.seitenUrl !== null) seitenLaden();

  const api = {
    setzeSeite: p => oeffne(p), aktualisieren, pfad: () => pfad, titel: () => titel, modus: m => modusSetzen(m), zustand: () => Object.assign({}, z),
    iframe: () => (rahmen[0] ? rahmen[0].iframe : null), url: () => url + pfad, geraet: () => (rahmen[0] ? {typ: rahmen[0].typ, b: rahmen[0].b, h: rahmen[0].h, s: parseFloat(rahmen[0].geraet.style.getPropertyValue('--s')) || 1, el: rahmen[0].geraet} : null),
    hinweis: (text, an) => { hinweis.hidden = !an; hinweis.textContent = text || ''; requestAnimationFrame(zeichnen); }, buehne: () => buehne, wurzel: () => wurzel, kiKnopf: () => bKi,
    zerstoeren: () => { window.removeEventListener('message', nachricht); clearInterval(standTimer); if (ro) ro.disconnect(); rahmen.forEach(r => r.el.remove()); rahmen = []; },
  };
  return api;
};
