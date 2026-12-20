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

    // Doppelklick auf einen Namen: Eingabefeld ohne Pfad, Enter oder OK benennt um, Escape bricht ab (Stefan, 20.12.2026)
    const umbenennen = el => {
      if (el.querySelector('input')) return;
      const pfad = el.dataset.pfad, name = pfad.split('/').pop(), ordner = pfad.includes('/') ? pfad.slice(0, pfad.lastIndexOf('/')) : '';
      const alt = el.innerHTML, box = document.createElement('span'), inp = document.createElement('input'), ok = document.createElement('button');
      box.className = 'umbenennen'; inp.value = name; inp.spellcheck = false; inp.setAttribute('aria-label', 'Neuer Name');
      ok.type = 'button'; ok.textContent = 'OK'; ok.className = 'knopf klein primaer';
      box.append(inp, ok); el.textContent = ''; el.appendChild(box); el.draggable = false;
      inp.focus(); const punkt = name.lastIndexOf('.'); inp.setSelectionRange(0, punkt > 0 ? punkt : name.length);
      let fertig = false;
      const ende = () => { if (fertig) return; fertig = true; el.innerHTML = alt; el.draggable = true; };
      const senden = () => {
        const neu = inp.value.trim();
        if (fertig || neu === '' || neu === name || neu.includes('/') || neu.includes('\\')) { ende(); return; }
        fertig = true; ziehForm.querySelector('[name=von]').value = pfad; ziehForm.querySelector('[name=nach]').value = (ordner ? ordner + '/' : '') + neu; ziehForm.submit();
      };
      ok.addEventListener('mousedown', e => { e.preventDefault(); senden(); });
      inp.addEventListener('keydown', e => { e.stopPropagation(); if (e.key === 'Enter') { e.preventDefault(); senden(); } if (e.key === 'Escape') { e.preventDefault(); ende(); } });
      inp.addEventListener('blur', () => setTimeout(ende, 120));
      box.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); });
    };
    document.querySelectorAll('.baum-liste a.datei, .baum-liste summary').forEach(el => el.addEventListener('dblclick', e => { e.preventDefault(); umbenennen(el); }));
    // Der erste Klick eines Doppelklicks darf die Datei nicht öffnen: Einzelklick öffnet erst nach kurzer Wartezeit
    document.querySelectorAll('.baum-liste a.datei').forEach(el => {
      let warte = null;
      el.addEventListener('click', e => {
        if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || el.querySelector('input')) return;
        e.preventDefault();
        clearTimeout(warte);
        if (e.detail === 1) warte = setTimeout(() => { location.href = el.href; }, 280);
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
