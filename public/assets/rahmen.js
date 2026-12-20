// Geräte-Rahmen (Desktop/Tablet/Mobil) so skalieren, dass sie in ihre Spalte passen (20.12.2026)
(() => {
  const passen = el => {
    const b = parseFloat(getComputedStyle(el).getPropertyValue('--b')) || 1280;
    const platz = el.parentElement.clientWidth - 2;
    el.style.setProperty('--s', Math.min(1, platz / b).toFixed(4));
  };
  const alle = () => document.querySelectorAll('.geraet-auto').forEach(passen);
  alle();
  addEventListener('resize', alle);
  if (window.ResizeObserver) { const ro = new ResizeObserver(alle); document.querySelectorAll('.geraet-auto').forEach(el => ro.observe(el.parentElement)); }
  window.swRahmenPassen = alle;

  // „Stand: vor 30 Sekunden“ an jedem Rahmen – der Rahmen lädt sich bei Änderungen selbst neu, jedes Laden setzt die Zeit;
  // die Anzeige wird alle 60 Sekunden aufgefrischt (Stefan, 20.12.2026)
  const zeiten = new Map();
  const text = s => s < 5 ? 'gerade eben' : s < 60 ? 'vor ' + s + ' Sekunden' : s < 3600 ? 'vor ' + Math.round(s / 60) + (Math.round(s / 60) === 1 ? ' Minute' : ' Minuten') : 'vor ' + Math.round(s / 3600) + (Math.round(s / 3600) === 1 ? ' Stunde' : ' Stunden');
  const schreiben = () => zeiten.forEach((t, id) => { const el = document.getElementById(id); if (el) el.textContent = 'Stand: ' + text(Math.round((Date.now() - t) / 1000)); });
  document.querySelectorAll('iframe[data-zeit]').forEach(f => {
    const setzen = () => { zeiten.set(f.dataset.zeit, Date.now()); schreiben(); };
    f.addEventListener('load', setzen);
    const el = document.getElementById(f.dataset.zeit); if (el) el.textContent = 'lädt …';
  });
  setInterval(schreiben, 60000);

  // Umschalter Desktop/Tablet/Mobil für einen Rahmen: <nav data-umschalter="#geraet"> mit <button data-b data-h>
  document.querySelectorAll('[data-umschalter]').forEach(nav => {
    const geraet = document.querySelector(nav.dataset.umschalter); if (!geraet) return;
    const rahmen = geraet.querySelector('iframe');
    nav.querySelectorAll('button').forEach(b => b.addEventListener('click', () => {
      nav.querySelectorAll('button').forEach(x => x.classList.toggle('aktiv', x === b));
      geraet.style.setProperty('--b', b.dataset.b + 'px'); geraet.style.setProperty('--h', b.dataset.h + 'px');
      if (rahmen) { rahmen.width = b.dataset.b; rahmen.height = b.dataset.h; }
      geraet.classList.toggle('geraet-mobil', b.dataset.b !== '1280');
      alle();
    }));
  });
})();
