(() => {
  // Dialoge öffnen/schließen
  document.querySelectorAll('[data-dialog]').forEach(b => b.addEventListener('click', () => {
    const d = document.getElementById('dialog-' + b.dataset.dialog); if (!d) return;
    if (b.dataset.pfad !== undefined) { d.querySelector('[name=von]').value = b.dataset.pfad; d.querySelector('[name=nach]').value = b.dataset.pfad; }
    d.showModal(); const e = d.querySelector('input:not([type=hidden])'); if (e) { e.focus(); e.select && e.select(); }
  }));
  document.querySelectorAll('[data-schliessen]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));

  const ta = document.querySelector('.code textarea'); if (!ta) return;
  const zeilen = document.querySelector('.zeilen');
  const nummern = () => { const n = ta.value.split('\n').length; if (zeilen.dataset.n == n) return; zeilen.dataset.n = n; zeilen.textContent = Array.from({length: n}, (_, i) => i + 1).join('\n'); };
  nummern(); ta.addEventListener('input', nummern); ta.addEventListener('scroll', () => { zeilen.scrollTop = ta.scrollTop; });

  // Tab als Einrückung, Strg+S speichern, Warnung bei ungesicherten Änderungen
  const form = document.getElementById('editorform'); const start = ta.value; let gespeichert = false;
  ta.addEventListener('keydown', e => {
    if (e.key === 'Tab' && !ta.readOnly) { e.preventDefault(); const s = ta.selectionStart, z = ta.selectionEnd; ta.setRangeText('  ', s, z, 'end'); nummern(); }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!ta.readOnly) { gespeichert = true; form.requestSubmit(); } }
  });
  form && form.addEventListener('submit', () => { gespeichert = true; });
  window.addEventListener('beforeunload', e => { if (!gespeichert && ta.value !== start) { e.preventDefault(); e.returnValue = ''; } });
})();
