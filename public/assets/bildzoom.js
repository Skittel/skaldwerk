// Große Bildvorschau (Stefan, 20.12.2026): Zoom, Einpassen, Originalgröße, Strg+Mausrad, Verschieben per Ziehen.
// Gemeinsame Komponente für Bilderverwaltung und Editor. Kleine Bilder höchstens 100 %, große werden eingepasst.
// opt.speicher: localStorage-Schlüssel für die zuletzt gewählte Darstellung (einpassen|original) – nur dieses Wort,
// keine Bilddaten. opt.nachSetzen(zoom, breite, hoehe) wird nach jeder Zoomänderung gerufen.
window.swBildZoom = function (buehne, bild, leiste, opt) {
  opt = opt || {};
  var zoom = 1, natB = 0, natH = 0, modus = 'einpassen';
  try { if (opt.speicher && localStorage.getItem(opt.speicher) === 'original') modus = 'original'; } catch (e) { /* Speicher gesperrt */ }
  var wert = leiste ? leiste.querySelector('[data-zoom-wert]') : null;
  function setzen(z) {
    zoom = Math.max(0.05, Math.min(8, z));
    if (natB) { bild.style.width = Math.round(natB * zoom) + 'px'; bild.style.height = Math.round(natH * zoom) + 'px'; }
    if (wert) wert.textContent = Math.round(zoom * 100) + ' %';
    if (opt.nachSetzen) opt.nachSetzen(zoom, natB, natH);
  }
  function einpassen() { if (!natB || !natH) return; setzen(Math.min(1, (buehne.clientWidth - 48) / natB, (buehne.clientHeight - 48) / natH)); }
  function anwenden() { if (modus === 'original') setzen(1); else einpassen(); }
  function merken(m) { modus = m; try { if (opt.speicher) localStorage.setItem(opt.speicher, m); } catch (e) { /* egal */ } }
  if (leiste) leiste.querySelectorAll('[data-zoom]').forEach(function (k) { k.addEventListener('click', function () {
    var a = k.dataset.zoom;
    if (a === 'ein') setzen(zoom * 1.25); else if (a === 'aus') setzen(zoom / 1.25);
    else if (a === 'original') { merken('original'); setzen(1); } else { merken('einpassen'); einpassen(); }
  }); });
  if (wert) wert.addEventListener('click', function () { setzen(1); });
  buehne.addEventListener('wheel', function (e) { if (!e.ctrlKey) return; e.preventDefault(); setzen(zoom * (e.deltaY < 0 ? 1.1 : 1 / 1.1)); }, {passive: false});
  var aktiv = false, sx = 0, sy = 0, sl = 0, st = 0;
  buehne.addEventListener('pointerdown', function (e) { if (e.button !== 0) return; aktiv = true; sx = e.clientX; sy = e.clientY; sl = buehne.scrollLeft; st = buehne.scrollTop; buehne.setPointerCapture(e.pointerId); buehne.classList.add('greift'); });
  buehne.addEventListener('pointermove', function (e) { if (!aktiv) return; buehne.scrollLeft = sl - (e.clientX - sx); buehne.scrollTop = st - (e.clientY - sy); });
  ['pointerup', 'pointercancel'].forEach(function (ev) { buehne.addEventListener(ev, function () { aktiv = false; buehne.classList.remove('greift'); }); });
  if (window.ResizeObserver) new ResizeObserver(function () { if (buehne.offsetParent !== null && modus === 'einpassen') einpassen(); }).observe(buehne);
  function laden(src, b, h) {
    natB = b || 0; natH = h || 0;
    bild.onload = function () { natB = bild.naturalWidth || natB; natH = bild.naturalHeight || natH; anwenden(); };
    bild.src = src;
    if (bild.complete && bild.naturalWidth) bild.onload();
  }
  if (bild.getAttribute('src')) laden(bild.getAttribute('src'), parseInt(bild.dataset.breite || '0', 10), parseInt(bild.dataset.hoehe || '0', 10));
  return { laden: laden, einpassen: einpassen, setzen: setzen, anwenden: anwenden, zoom: function () { return zoom; } };
};
