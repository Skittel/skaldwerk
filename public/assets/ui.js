// Gemeinsame Kleinigkeiten der Oberfläche (UI-Auftrag Phase 2, 20.12.2026): Toasts, Kopieren mit Häkchen, relative Zeit.
// Wird von kopf.php auf jeder Seite geladen; die Seitenskripte (vorschau.js, editor.js, …) greifen darauf zu.
(() => {
  // Toast unten mittig, verschwindet nach 4 s; art: ok | fehler | info
  let toasts = null;
  window.swMelden = function (text, art) {
    if (!toasts) { toasts = document.createElement('div'); toasts.className = 'sw-toasts'; toasts.setAttribute('aria-live', 'polite'); document.body.appendChild(toasts); }
    const t = document.createElement('div'); t.className = 'sw-toast ' + (art || 'info'); t.textContent = text; toasts.appendChild(t);
    requestAnimationFrame(() => t.classList.add('da'));
    setTimeout(() => { t.classList.remove('da'); setTimeout(() => t.remove(), 200); }, art === 'fehler' ? 7000 : 4000);
    return t;
  };

  // Kopieren: <button data-kopieren="Text"> – zeigt 1,5 s ein Häkchen; Vorlage für das Häkchen aus Ikonen::svg('haken')
  const HAKEN = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>';
  window.swKopieren = function (knopf, text) {
    const schreiben = navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(text) : new Promise((ok, nein) => {
      const ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0'; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy') ? ok() : nein(new Error('copy')); } catch (e) { nein(e); } ta.remove();
    });
    return schreiben.then(() => {
      if (!knopf) return;
      const alt = knopf.innerHTML, altTipp = knopf.dataset.tipp; knopf.classList.add('ok'); knopf.innerHTML = HAKEN + (knopf.dataset.kopiertText ? ' ' + knopf.dataset.kopiertText : '');
      if (altTipp) knopf.dataset.tipp = 'Kopiert';
      setTimeout(() => { knopf.classList.remove('ok'); knopf.innerHTML = alt; if (altTipp) knopf.dataset.tipp = altTipp; }, 1500);
    }).catch(() => { window.swMelden('Kopieren war nicht möglich. Bitte markieren und mit Strg + C kopieren.', 'fehler'); });
  };
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-kopieren]'); if (!b) return;
    e.preventDefault(); e.stopPropagation(); window.swKopieren(b, b.dataset.kopieren);
  });

  // „gerade eben“, „vor 30 Sekunden“, „vor 2 Minuten“, „vor 1 Stunde“
  window.swZeitText = function (s) {
    if (s < 5) return 'gerade eben';
    if (s < 60) return 'vor ' + s + ' Sekunden';
    const m = Math.round(s / 60); if (s < 3600) return 'vor ' + m + (m === 1 ? ' Minute' : ' Minuten');
    const h = Math.round(s / 3600); return 'vor ' + h + (h === 1 ? ' Stunde' : ' Stunden');
  };

  // Escape schließt offene <details class="…menue…">; Klick daneben ebenso (für alle Seiten, nicht nur den Kopf)
  document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('details.sw-klapp[open]').forEach(d => { d.open = false; }); });
  document.addEventListener('click', e => { document.querySelectorAll('details.sw-klapp[open]').forEach(d => { if (!d.contains(e.target)) d.open = false; }); });
  window.addEventListener('blur', () => { document.querySelectorAll('details.sw-klapp[open]').forEach(d => { d.open = false; }); }); // Klick in eine Vorschau (iframe)
})();
