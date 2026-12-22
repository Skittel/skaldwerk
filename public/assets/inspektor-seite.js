// Skaldwerk KI-Inspektor – Teil in der Vorschauseite (UI-Auftrag Phase 3, 20.12.2026, §15–§23).
// Wird nur in die Arbeitsvorschau der angemeldeten Person eingefügt (Controllers/Vorschau), nie in Kunden- oder
// API-Vorschauen und nie in Besucherversionen. Spricht ausschließlich mit dem Editor-Host (data-ziel) per postMessage,
// prüft bei eingehenden Nachrichten origin und source, führt nichts aus, was die Nachricht nicht ausdrücklich kennt,
// ändert die Seite nur durch zwei eigene Markierungsebenen (pointer-events: none) und sendet keine Formularwerte.
(function () {
  var skript = document.currentScript, ZIEL = skript && skript.dataset ? skript.dataset.ziel : '';
  if (!ZIEL || !window.parent || window.parent === window) return;
  var LABELS = {h1: 'Überschrift', h2: 'Überschrift', h3: 'Überschrift', h4: 'Überschrift', h5: 'Überschrift', h6: 'Überschrift', p: 'Textabsatz', img: 'Bild', picture: 'Bild', figure: 'Abbildung', svg: 'Grafik',
    a: 'Verlinkung', button: 'Schaltfläche', nav: 'Navigation', header: 'Kopfbereich', footer: 'Fußbereich', section: 'Abschnitt', main: 'Hauptbereich', article: 'Artikel', aside: 'Seitenleiste',
    form: 'Formular', input: 'Eingabefeld', textarea: 'Eingabefeld', select: 'Auswahlfeld', label: 'Beschriftung', ul: 'Liste', ol: 'Liste', li: 'Listeneintrag', table: 'Tabelle', tr: 'Tabellenzeile', td: 'Tabellenzelle', th: 'Tabellenkopf',
    div: 'Bereich', span: 'Textstück', blockquote: 'Zitat', video: 'Video', iframe: 'Eingebetteter Inhalt', hr: 'Trennlinie', strong: 'Hervorhebung', em: 'Hervorhebung', b: 'Hervorhebung', i: 'Hervorhebung', body: 'Seite'};
  var INLINE = {span: 1, b: 1, i: 1, strong: 1, em: 1, small: 1, svg: 1, path: 1, use: 1, g: 1, circle: 1, rect: 1, polyline: 1, polygon: 1, line: 1, sup: 1, sub: 1, mark: 1, u: 1, br: 1, wbr: 1, font: 1, picture: 1, source: 1};
  var an = false, gewaehlt = null, ketteEls = [], hoverEl = null, raf = 0;

  // Markierungsebenen: Hover (dünn) und Auswahl (kräftiger), beide ohne Einfluss auf das Layout
  var stil = document.createElement('style'); stil.setAttribute('data-sw-inspektor', '');
  stil.textContent = 'html.__sw-insp,html.__sw-insp *{cursor:crosshair!important}' +
    '#__sw-insp-h,#__sw-insp-s{position:fixed;left:0;top:0;pointer-events:none;z-index:2147483646;box-sizing:border-box;border-radius:2px;display:none;transition:transform 60ms linear,width 60ms linear,height 60ms linear}' +
    '#__sw-insp-h{border:1px solid #0DBFAF;background:rgba(13,191,175,.07)}#__sw-insp-s{border:2px solid #09B0A0;background:rgba(13,191,175,.12)}' +
    '#__sw-insp-h>b,#__sw-insp-s>b{position:absolute;left:-1px;top:-22px;background:#0DBFAF;color:#061c46;font:600 11px/1 system-ui,sans-serif;padding:4px 6px;border-radius:4px 4px 0 0;white-space:nowrap;letter-spacing:.2px}' +
    '#__sw-insp-s>b{background:#09B0A0;color:#fff}#__sw-insp-h.unten>b,#__sw-insp-s.unten>b{top:auto;bottom:-22px;border-radius:0 0 4px 4px}';
  var hBox = document.createElement('div'); hBox.id = '__sw-insp-h'; hBox.appendChild(document.createElement('b'));
  var sBox = document.createElement('div'); sBox.id = '__sw-insp-s'; sBox.appendChild(document.createElement('b'));
  function montieren() { if (!stil.isConnected) (document.head || document.documentElement).appendChild(stil); if (!hBox.isConnected) document.documentElement.appendChild(hBox); if (!sBox.isConnected) document.documentElement.appendChild(sBox); }

  var tag = function (el) { return el && el.tagName ? el.tagName.toLowerCase() : ''; };
  var label = function (el) { var t = tag(el); return LABELS[t] || (t ? t.toUpperCase() : 'Element'); };
  function sichtbar(el) { if (!el || !el.getBoundingClientRect) return false; var r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; }
  function kandidat(t) { // §17: sinnvollstes sichtbares Element – Inline-Stücke und Grafikteile steigen zum Elternelement auf
    var e = t && t.nodeType === 1 ? t : (t && t.parentElement);
    if (e && e.id && e.id.indexOf('__sw-insp') === 0) return null;
    while (e && e !== document.body && (INLINE[tag(e)] || !sichtbar(e))) e = e.parentElement;
    if (e && e.closest) { var ab = e.closest('a,button'); if (ab && ab !== document.body) e = ab; }
    if (!e || e === document.documentElement) e = document.body;
    return e;
  }
  function klassen(el) { var c = el.getAttribute && el.getAttribute('class'); return c ? c.split(/\s+/).filter(function (k) { return k && k.indexOf('__sw') !== 0; }).slice(0, 20) : []; }
  function selektor(el) {
    if (el === document.body) return 'body';
    if (el.id && /^[\w-]+$/.test(el.id)) return '#' + el.id;
    var teile = [], e = el, tiefe = 0;
    while (e && e !== document.body && tiefe < 5) {
      var s = tag(e), k = klassen(e).slice(0, 3).map(function (x) { return '.' + (window.CSS && CSS.escape ? CSS.escape(x) : x); }).join('');
      var p = e.parentElement; if (p) { var gleiche = Array.prototype.filter.call(p.children, function (c) { return tag(c) === s; }); if (gleiche.length > 1) s += ':nth-of-type(' + (gleiche.indexOf(e) + 1) + ')'; }
      teile.unshift(s + k); e = p; tiefe++;
      try { if (document.querySelectorAll(teile.join(' > ')).length === 1) break; } catch (err) { break; }
    }
    return teile.join(' > ').slice(0, 300);
  }
  function text(el) { var t = (el.innerText !== undefined ? el.innerText : el.textContent) || ''; if (tag(el) === 'img') t = el.getAttribute('alt') || ''; return t.replace(/\s+/g, ' ').trim().slice(0, 200); }
  function rect(el) { var r = el.getBoundingClientRect(); return {x: Math.round(r.left), y: Math.round(r.top), w: Math.round(r.width), h: Math.round(r.height)}; }
  function daten(el) {
    var d = {tag: tag(el), label: label(el), id: el.id && /^[\w-]+$/.test(el.id) ? el.id : '', classes: klassen(el), text: text(el), selector: selektor(el), rect: rect(el)};
    if (d.tag === 'a') d.href = (el.getAttribute('href') || '').slice(0, 500);
    if (d.tag === 'img') d.src = (el.getAttribute('src') || '').slice(0, 500);
    return d;
  }
  function bereinigt(html) { // keine Formularwerte, keine Skripte, keine eingebetteten Daten-URIs (§21)
    return html.replace(/<script[\s\S]*?<\/script>/gi, '').replace(/\s(value|data-[\w-]*(token|key|secret)[\w-]*)=("[^"]*"|'[^']*'|[^\s>]+)/gi, '').replace(/data:[^"'\s)]{60,}/gi, 'data:…').slice(0, 4000);
  }
  function css(el) {
    var c = window.getComputedStyle(el), o = {}, ks = ['color', 'background-color', 'font-size', 'font-family', 'font-weight', 'line-height', 'text-align', 'margin', 'padding', 'border-radius', 'width', 'height', 'display', 'position'];
    ks.forEach(function (k) { var v = c.getPropertyValue(k); if (v) o[k] = String(v).slice(0, 120); });
    return o;
  }
  function kette(el) { var arr = [], e = el; while (e && e !== document.documentElement) { arr.unshift(e); if (e === document.body) break; e = e.parentElement; } if (arr.length > 10) arr = arr.slice(0, 2).concat(arr.slice(arr.length - 8)); return arr; }
  function gleichartige(el) { try { var k = klassen(el); var sel = tag(el) + k.slice(0, 3).map(function (x) { return '.' + (window.CSS && CSS.escape ? CSS.escape(x) : x); }).join(''); return document.querySelectorAll(sel).length; } catch (e) { return 1; } }
  function zeichne(box, el) {
    if (!el || !el.isConnected) { box.style.display = 'none'; return; }
    var r = el.getBoundingClientRect(); box.style.display = 'block'; box.style.width = Math.max(0, r.width) + 'px'; box.style.height = Math.max(0, r.height) + 'px';
    box.style.transform = 'translate(' + r.left + 'px,' + r.top + 'px)'; box.classList.toggle('unten', r.top < 24); box.firstChild.textContent = label(el) + (el === document.body ? '' : ' ‹' + tag(el) + '›');
  }
  function nachzeichnen() { if (raf) return; raf = requestAnimationFrame(function () { raf = 0; zeichne(hBox, an ? hoverEl : null); zeichne(sBox, gewaehlt); }); }
  function post(msg) { msg.skaldwerk = 'inspektor'; try { window.parent.postMessage(msg, ZIEL); } catch (e) {} }

  function waehlen(el) {
    if (!el) return; gewaehlt = el; ketteEls = kette(el); hoverEl = null; nachzeichnen();
    post({ereignis: 'auswahl', kette: ketteEls.map(daten), index: ketteEls.indexOf(el), viewport: {width: window.innerWidth, height: window.innerHeight}, seite: location.pathname, titel: (document.title || '').slice(0, 200),
      html: bereinigt(el.outerHTML || ''), css: css(el), gleichartige: gleichartige(el)});
  }
  function einschalten(sel) {
    montieren(); an = true; document.documentElement.classList.add('__sw-insp');
    if (sel) { try { var e = document.querySelector(sel); if (e) waehlen(e); } catch (err) {} }
    nachzeichnen();
  }
  function ausschalten(melden) {
    an = false; gewaehlt = null; ketteEls = []; hoverEl = null; document.documentElement.classList.remove('__sw-insp'); nachzeichnen();
    if (melden) post({ereignis: 'aus'});
  }
  function unterdruecken(e) {
    if (!an) return;
    if ((e.ctrlKey || e.metaKey) && e.target && e.target.closest && e.target.closest('a[href]')) return; // Strg/⌘+Klick folgt dem Link (Visueller Editor, 22.12.2026)
    e.preventDefault(); e.stopImmediatePropagation(); if (e.type === 'click' && e.button === 0) waehlen(kandidat(e.target));
  }
  ['click', 'mousedown', 'mouseup', 'pointerdown', 'pointerup', 'auxclick', 'dblclick', 'submit', 'contextmenu', 'touchend'].forEach(function (t) { document.addEventListener(t, unterdruecken, true); });
  document.addEventListener('mousemove', function (e) { if (!an) return; hoverEl = kandidat(e.target); nachzeichnen(); }, true);
  document.addEventListener('mouseleave', function () { hoverEl = null; nachzeichnen(); }, true);
  document.addEventListener('keydown', function (e) { if (an && e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); abwaehlen(true); } }, true); // Esc: nur Auswahl aufheben, Modus bleibt
  function abwaehlen(melden) { gewaehlt = null; ketteEls = []; hoverEl = null; nachzeichnen(); if (melden) post({ereignis: 'abwahl'}); }
  window.addEventListener('scroll', nachzeichnen, true); window.addEventListener('resize', nachzeichnen);

  window.addEventListener('message', function (e) {
    if (e.origin !== ZIEL || e.source !== window.parent) return;
    var d = e.data; if (!d || d.skaldwerk !== 'inspektor' || typeof d.befehl !== 'string') return;
    if (d.befehl === 'an') einschalten(typeof d.selector === 'string' ? d.selector.slice(0, 300) : '');
    else if (d.befehl === 'abwaehlen') abwaehlen(false);
    else if (d.befehl === 'aus') ausschalten(false);
    else if (d.befehl === 'waehle') { var i = d.index | 0; if (ketteEls[i]) waehlen(ketteEls[i]); }
    else if (d.befehl === 'hover') { var j = d.index | 0; hoverEl = j >= 0 && ketteEls[j] ? ketteEls[j] : null; nachzeichnen(); }
    else if (d.befehl === 'scroll' && gewaehlt && gewaehlt.scrollIntoView) { gewaehlt.scrollIntoView({block: 'center', behavior: 'smooth'}); }
  });
  post({ereignis: 'bereit'});
})();
