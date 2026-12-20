// Zweispaltige Arbeitsseiten (Stefan, 20.12.2026): linke Spalte 36 % der Breite (420–800 px), Griff ziehbar
// zwischen 420 px und 60 %, Breite je Seite in localStorage, Doppelklick stellt die Vorgabe wieder her.
window.swSpalten = function (seite, griff, schluessel, nachSetzen) {
  function vorgabe() { return Math.max(420, Math.min(800, Math.round(seite.clientWidth * 0.36))); }
  function begrenzen(b) { return Math.max(420, Math.min(b, Math.floor(seite.clientWidth * 0.6))); }
  var gemerkt = null;
  try { gemerkt = parseInt(localStorage.getItem(schluessel) || '', 10) || null; } catch (e) {}
  function setzen(b) {
    seite.style.setProperty('--ki-b', begrenzen(b) + 'px');
    if (window.swRahmenPassen) window.swRahmenPassen();
    if (nachSetzen) nachSetzen();
  }
  setzen(gemerkt || vorgabe());
  window.addEventListener('resize', function () { setzen(gemerkt || vorgabe()); });
  if (griff) {
    griff.addEventListener('pointerdown', function (e) {
      e.preventDefault(); griff.setPointerCapture(e.pointerId); seite.classList.add('zieht');
      var links = seite.getBoundingClientRect().left;
      function bewegen(ev) { setzen(ev.clientX - links); }
      function ende() {
        griff.removeEventListener('pointermove', bewegen); griff.removeEventListener('pointerup', ende); seite.classList.remove('zieht');
        gemerkt = parseInt(seite.style.getPropertyValue('--ki-b'), 10);
        try { localStorage.setItem(schluessel, String(gemerkt)); } catch (err) {}
      }
      griff.addEventListener('pointermove', bewegen); griff.addEventListener('pointerup', ende);
    });
    griff.addEventListener('dblclick', function () { gemerkt = null; try { localStorage.removeItem(schluessel); } catch (e) {} setzen(vorgabe()); });
  }
  return { setzen: setzen, vorgabe: vorgabe };
};
