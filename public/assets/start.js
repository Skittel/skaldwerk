/* Skaldwerk – Startseite (UI-Auftrag Phase 8, 20.12.2026): Gerätevorschauen proportional in die Breite einpassen,
   „Projektinformationen“ öffnet das Popover im Kopf. Keine Interaktion in den Vorschauen. */
(() => {
  'use strict';
  // Drei Geräte nebeneinander, gleich hoch (K1 §3.1): je Gerät ein eigener Faktor; die simulierten Viewports bleiben
  const g = document.getElementById('st-geraete');
  if (g) {
    const geraete = Array.from(g.querySelectorAll('.vs-geraet'));
    const b = el => parseFloat(el.style.getPropertyValue('--b')) || 1, h = el => parseFloat(el.style.getPropertyValue('--h')) || 1;
    const passen = () => {
      const stil = getComputedStyle(g), gap = parseFloat(stil.columnGap) || 24;
      const platz = g.clientWidth - gap * (geraete.length - 1) - 2;
      const raender = geraete.reduce((s, el) => s + (el.offsetWidth - el.clientWidth), 0);
      const summe = geraete.reduce((s, el) => s + b(el) / h(el), 0);
      const hoehe = Math.max(80, Math.min(380, (platz - raender) / Math.max(0.1, summe)));
      geraete.forEach(el => el.style.setProperty('--s', (hoehe / h(el)).toFixed(4)));
    };
    passen(); if (window.ResizeObserver) new ResizeObserver(passen).observe(g); else addEventListener('resize', passen);
  }
  document.querySelectorAll('[data-projektinfo]').forEach(a => a.addEventListener('click', e => {
    e.preventDefault(); const d = document.querySelector('details.menue-info'); if (!d) return;
    d.open = true; const s = d.querySelector('summary'); if (s) s.focus();
  }));
})();
