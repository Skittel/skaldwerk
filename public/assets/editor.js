(() => {
  // Dialoge öffnen/schließen
  document.querySelectorAll('[data-dialog]').forEach(b => b.addEventListener('click', () => {
    const d = document.getElementById('dialog-' + b.dataset.dialog); if (!d) return;
    d.showModal(); const e = d.querySelector('input:not([type=hidden])'); if (e) e.focus();
  }));
  document.querySelectorAll('[data-schliessen]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));

  // Verschieben mit der Maus (20.12.2026): Datei/Ordner auf einen Ordner oder die Baumfläche ziehen
  const ziehForm = document.getElementById('form-verschieben');
  if (ziehForm) {
    let von = null;
    document.querySelectorAll('.baum-liste [draggable]').forEach(el => {
      el.addEventListener('dragstart', e => { von = el.dataset.pfad; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', von); el.classList.add('zieht'); });
      el.addEventListener('dragend', () => { el.classList.remove('zieht'); document.querySelectorAll('.ziel-aktiv').forEach(z => z.classList.remove('ziel-aktiv')); });
    });
    document.querySelectorAll('[data-ziel]').forEach(z => {
      z.addEventListener('dragover', e => { if (von === null) return; e.preventDefault(); e.stopPropagation(); e.dataTransfer.dropEffect = 'move'; z.classList.add('ziel-aktiv'); });
      z.addEventListener('dragleave', () => z.classList.remove('ziel-aktiv'));
      z.addEventListener('drop', e => {
        if (von === null) return; e.preventDefault(); e.stopPropagation();
        const ordner = z.dataset.ziel, name = von.split('/').pop(), nach = (ordner ? ordner + '/' : '') + name;
        const alterOrdner = von.includes('/') ? von.slice(0, von.lastIndexOf('/')) : '';
        if (nach === von || alterOrdner === ordner || (ordner + '/').startsWith(von + '/')) { von = null; return; }
        ziehForm.querySelector('[name=von]').value = von; ziehForm.querySelector('[name=nach]').value = nach; ziehForm.submit();
      });
    });
  }

  // Editor (20.12.2026): Textarea über einer hervorgehobenen Kopie (highlight.js), Zeilennummern, Strg+S, Hinweis bei ungespeicherten Änderungen
  const form = document.getElementById('editorform'); if (!form) return;
  const ta = form.querySelector('textarea'), hl = form.querySelector('pre.hl'), code = hl.querySelector('code'), zeilen = form.querySelector('.zeilen'), zustand = document.getElementById('editor-zustand');
  const start = ta.value; let timer = null, dirty = false;
  const male = () => {
    const text = ta.value;
    code.textContent = text + (text.endsWith('\n') ? ' ' : '\n');
    if (window.hljs && text.length < 300000) { code.className = 'language-' + form.dataset.sprache; code.removeAttribute('data-highlighted'); hljs.highlightElement(code); form.querySelector('.code').classList.add('hl-aktiv'); } else { form.querySelector('.code').classList.remove('hl-aktiv'); }
    zeilen.textContent = Array.from({length: text.split('\n').length}, (_, i) => i + 1).join('\n');
  };
  const sync = () => { hl.scrollTop = ta.scrollTop; hl.scrollLeft = ta.scrollLeft; zeilen.scrollTop = ta.scrollTop; };
  ta.addEventListener('input', () => { dirty = ta.value !== start; if (zustand) zustand.textContent = dirty ? 'Ungespeicherte Änderungen – Strg+S speichert.' : 'Strg+S speichert.'; clearTimeout(timer); timer = setTimeout(male, 120); });
  ta.addEventListener('scroll', sync);
  ta.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!ta.readOnly) form.requestSubmit(); }
    if (e.key === 'Tab' && !ta.readOnly) { e.preventDefault(); const s = ta.selectionStart, z = ta.selectionEnd; ta.setRangeText('  ', s, z, 'end'); ta.dispatchEvent(new Event('input')); }
  });
  form.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  male();
})();
