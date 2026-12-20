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
})();
