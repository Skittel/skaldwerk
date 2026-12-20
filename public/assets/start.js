/* Skaldwerk – Startseite (UI-Auftrag Phase 8, 20.12.2026): Gerätevorschauen proportional in die Breite einpassen,
   „Projektinformationen“ öffnet das Popover im Kopf. Keine Interaktion in den Vorschauen. */
(() => {
  'use strict';
  const g = document.getElementById('st-geraete');
  if (g) {
    const summe = Array.from(g.querySelectorAll('.vs-geraet')).reduce((s, el) => s + parseFloat(getComputedStyle(el).getPropertyValue('--b')) + (el.offsetWidth - el.clientWidth), 0);
    const passen = () => { const platz = g.clientWidth - 24 * 2; g.style.setProperty('--s', Math.max(0.1, Math.min(0.5, platz / Math.max(1, summe))).toFixed(4)); };
    passen(); addEventListener('resize', passen);
  }
  document.querySelectorAll('[data-projektinfo]').forEach(a => a.addEventListener('click', e => {
    e.preventDefault(); const d = document.querySelector('details.menue-info'); if (!d) return;
    d.open = true; const s = d.querySelector('summary'); if (s) s.focus();
  }));
})();
