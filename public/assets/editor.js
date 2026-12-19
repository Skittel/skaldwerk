(() => {
  // Dialoge öffnen/schließen
  document.querySelectorAll('[data-dialog]').forEach(b => b.addEventListener('click', () => {
    const d = document.getElementById('dialog-' + b.dataset.dialog); if (!d) return;
    d.showModal(); const e = d.querySelector('input:not([type=hidden])'); if (e) e.focus();
  }));
  document.querySelectorAll('[data-schliessen]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));

  // Zeilennummern der Nur-lesen-Ansicht (kein Texteditor mehr, 19.12.2026)
  const ta = document.querySelector('.code textarea'); if (!ta) return;
  const zeilen = document.querySelector('.zeilen');
  zeilen.textContent = Array.from({length: ta.value.split('\n').length}, (_, i) => i + 1).join('\n');
  ta.addEventListener('scroll', () => { zeilen.scrollTop = ta.scrollTop; });
})();
