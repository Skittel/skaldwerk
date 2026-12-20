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
      const vonAussen = e => von === null && e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files');
      z.addEventListener('dragover', e => { if (von === null && !vonAussen(e)) return; e.preventDefault(); e.stopPropagation(); e.dataTransfer.dropEffect = von === null ? 'copy' : 'move'; z.classList.add('ziel-aktiv'); });
      z.addEventListener('dragleave', () => z.classList.remove('ziel-aktiv'));
      z.addEventListener('drop', e => {
        // Dateien vom Rechner in die Liste oder auf einen Ordner ziehen lädt sie hoch (Stefan, 20.12.2026)
        if (von === null && vonAussen(e) && e.dataTransfer.files.length) {
          e.preventDefault(); e.stopPropagation(); z.classList.remove('ziel-aktiv');
          const fd = new FormData();
          ziehForm.querySelectorAll('input[type=hidden]').forEach(i => { if (i.name !== 'von' && i.name !== 'nach') fd.append(i.name, i.value); });
          fd.append('ordner', z.dataset.ziel || '');
          Array.from(e.dataTransfer.files).forEach(f => fd.append('dateien[]', f, f.name));
          document.body.classList.add('laedt-hoch');
          fetch('/datei/hochladen', {method: 'POST', body: fd, credentials: 'same-origin', redirect: 'manual'}).then(() => location.reload(), () => { document.body.classList.remove('laedt-hoch'); alert('Hochladen fehlgeschlagen.'); });
          return;
        }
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
    // Stift-Icon an der Datei macht dasselbe wie der Doppelklick (Stefan, 20.12.2026)
    document.querySelectorAll('[data-umbenennen]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); const a = b.closest('.datei-zeile').querySelector('a.datei'); if (a) umbenennen(a); }));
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

  // Spaltenbreiten mit der Maus (Stefan, 20.12.2026), gemerkt für diese Sitzung (sessionStorage)
  const raumEl = document.getElementById('raum');
  if (raumEl) document.querySelectorAll('.griff').forEach(g => g.addEventListener('pointerdown', e => {
    e.preventDefault(); g.setPointerCapture(e.pointerId); raumEl.classList.add('zieht');
    const r = raumEl.getBoundingClientRect(), blatt = raumEl.querySelector('.blatt'), seite = raumEl.querySelector('.seite');
    const bewegen = ev => {
      if (g.dataset.griff === '1') {
        const b = Math.max(160, Math.min(ev.clientX - r.left, Math.max(160, r.width * 0.5)));
        raumEl.style.setProperty('--b1', Math.round(b) + 'px');
      } else if (blatt && seite) {
        const links = blatt.getBoundingClientRect().left, rechts = seite.getBoundingClientRect().right;
        const anteil = Math.max(0.2, Math.min(0.8, (ev.clientX - links) / (rechts - links)));
        raumEl.style.setProperty('--b2', anteil.toFixed(3) + 'fr'); raumEl.style.setProperty('--b3', (1 - anteil).toFixed(3) + 'fr');
      }
      if (window.swRahmenPassen) window.swRahmenPassen();
    };
    const ende = () => {
      g.removeEventListener('pointermove', bewegen); g.removeEventListener('pointerup', ende); g.removeEventListener('pointercancel', ende); raumEl.classList.remove('zieht');
      try { sessionStorage.setItem('sw-b1', raumEl.style.getPropertyValue('--b1') || '260px'); if (raumEl.style.getPropertyValue('--b2')) sessionStorage.setItem('sw-b2', raumEl.style.getPropertyValue('--b2')); } catch (err) {}
    };
    g.addEventListener('pointermove', bewegen); g.addEventListener('pointerup', ende); g.addEventListener('pointercancel', ende);
  }));
  // --b3 folgt --b2 (gespeichert wird nur --b2)
  if (raumEl && raumEl.style.getPropertyValue('--b2')) raumEl.style.setProperty('--b3', (1 - parseFloat(raumEl.style.getPropertyValue('--b2'))).toFixed(3) + 'fr');

  // Löschen über das Icon an der Datei, mit Sicherheitsabfrage (Stefan, 20.12.2026)
  const loeschForm = document.getElementById('form-loeschen');
  if (loeschForm) document.querySelectorAll('[data-loeschen]').forEach(b => b.addEventListener('click', e => {
    e.preventDefault(); e.stopPropagation();
    const pfad = b.dataset.loeschen;
    if (confirm('„' + pfad + '“ löschen? Der vorige Stand bleibt im Verlauf.')) { loeschForm.querySelector('[name=pfad]').value = pfad; loeschForm.submit(); }
  }));

  // Editor (20.12.2026): Textarea über einer hervorgehobenen Kopie (highlight.js), Zeilennummern, Strg+S, Hinweis bei ungespeicherten Änderungen
  const form = document.getElementById('editorform'); if (!form) return;
  const ta = form.querySelector('textarea'), hl = form.querySelector('pre.hl'), code = hl.querySelector('code'), zeilen = form.querySelector('.zeilen'), zustand = document.getElementById('editor-zustand');
  const start = ta.value; let timer = null, dirty = false;
  const male = () => {
    const text = ta.value;
    code.textContent = text + (text.endsWith('\n') ? ' ' : '\n');
    if (window.hljs && text.length < 300000) { code.className = 'language-' + form.dataset.sprache; code.removeAttribute('data-highlighted'); hljs.highlightElement(code); code.querySelectorAll('.hljs-comment').forEach(k => { if (/#include\s/i.test(k.textContent)) k.classList.add('inc-zeile'); }); form.querySelector('.code').classList.add('hl-aktiv'); } else { form.querySelector('.code').classList.remove('hl-aktiv'); }
    zeilen.innerHTML = text.split('\n').map((z, i) => {
      const inc = includeIn(z);
      return inc ? '<button type="button" class="z inc' + (offen.has(inc) ? ' auf' : '') + '" data-ziel="' + inc.replace(/"/g, '&quot;') + '" title="' + inc.replace(/"/g, '&quot;') + ' ' + (offen.has(inc) ? 'ausblenden' : 'einblenden') + '">' + (i + 1) + '<b>' + (offen.has(inc) ? '▾' : '▸') + '</b></button>' : '<span class="z">' + (i + 1) + '</span>';
    }).join('');
    einblendungen();
  };

  // Eingebundene Teile (<!--#include virtual="/teile/kopf.html" -->) unter der Zeile einblenden (Stefan, 20.12.2026):
  // ein Pfeil in der Zeilenspalte öffnet eine Tafel mit dem HTML des Teils – ohne Zeilennummern, nur lesen.
  const eigenerPfad = (form.querySelector('[name=pfad]') || {}).value || '';
  const offen = new Set(), inhalte = new Map();
  const includeIn = zeile => {
    const m = /<!--\s*#include\s+(file|virtual)\s*=\s*"([^"\n]+)"\s*-->/i.exec(zeile);
    if (!m) return null;
    let p = m[2].trim().replace(/\\/g, '/');
    if (m[1].toLowerCase() === 'virtual' || p.startsWith('/')) return p.replace(/^\/+/, '');
    const ordner = eigenerPfad.includes('/') ? eigenerPfad.slice(0, eigenerPfad.lastIndexOf('/')) : '';
    const teile = [];
    (ordner ? ordner + '/' + p : p).split('/').forEach(t => { if (t === '..') teile.pop(); else if (t && t !== '.') teile.push(t); });
    return teile.join('/');
  };
  const laden = ziel => inhalte.has(ziel) ? Promise.resolve(inhalte.get(ziel)) : fetch('/datei/laden?pfad=' + encodeURIComponent(ziel), {cache: 'no-store'})
    .then(r => r.ok ? r.text() : null).then(t => { inhalte.set(ziel, t); return t; });
  const einblendungen = () => {
    hl.querySelectorAll('.inc-tafel').forEach(t => t.remove());
    if (offen.size === 0) return;
    const lh = parseFloat(getComputedStyle(hl).lineHeight), oben = parseFloat(getComputedStyle(hl).paddingTop);
    ta.value.split('\n').forEach((z, i) => {
      const ziel = includeIn(z); if (!ziel || !offen.has(ziel)) return;
      const tafel = document.createElement('div'); tafel.className = 'inc-tafel'; tafel.style.top = (oben + (i + 1) * lh) + 'px';
      tafel.innerHTML = '<div class="inc-kopf"><span>' + ziel.replace(/</g, '&lt;') + '</span><a href="/dateien?datei=' + encodeURIComponent(ziel) + '">öffnen</a><button type="button" class="inc-zu" title="ausblenden">✕</button></div><pre><code class="language-html">lädt …</code></pre>';
      tafel.querySelector('.inc-zu').addEventListener('click', () => { offen.delete(ziel); male(); });
      hl.appendChild(tafel);
      laden(ziel).then(t => {
        const code = tafel.querySelector('code');
        if (t === null) { code.textContent = 'Teil nicht gefunden: ' + ziel; return; }
        code.textContent = t; if (window.hljs) hljs.highlightElement(code);
      });
    });
  };
  zeilen.addEventListener('click', e => {
    const b = e.target.closest('button.inc'); if (!b) return;
    offen.has(b.dataset.ziel) ? offen.delete(b.dataset.ziel) : offen.add(b.dataset.ziel);
    male();
  });
  const sync = () => { hl.scrollTop = ta.scrollTop; hl.scrollLeft = ta.scrollLeft; zeilen.scrollTop = ta.scrollTop; };
  ta.addEventListener('input', () => { dirty = ta.value !== start; form.classList.toggle('dirty', dirty); if (zustand) zustand.textContent = dirty ? 'Ungespeicherte Änderungen – Strg+S speichert.' : 'Strg+S speichert.'; clearTimeout(timer); timer = setTimeout(male, 120); });
  ta.addEventListener('scroll', sync);
  ta.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!ta.readOnly) form.requestSubmit(); }
    if (e.key === 'Tab' && !ta.readOnly) { e.preventDefault(); const s = ta.selectionStart, z = ta.selectionEnd; ta.setRangeText('  ', s, z, 'end'); ta.dispatchEvent(new Event('input')); }
  });
  form.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  male();

  // Rechte Spalte: Vorschau (Desktop/Tablet/Mobil) und KI-Auftrag zur Datei (Stefan, 20.12.2026)
  const seite = document.getElementById('seite'), raum = document.getElementById('raum'), knopf = document.getElementById('seite-knopf');
  if (seite && raum && knopf) {
    const zeigen = an => { raum.classList.toggle('mit-seite', an); seite.hidden = !an; knopf.textContent = an ? 'Vorschau & KI ⟩' : '⟨ Vorschau & KI'; localStorage.setItem('sw-seite', an ? '1' : '0'); if (an && window.swRahmenPassen) setTimeout(window.swRahmenPassen, 30); };
    zeigen(localStorage.getItem('sw-seite') !== '0');
    knopf.addEventListener('click', () => zeigen(seite.hidden));
    const kiForm = document.getElementById('ki-datei'), stand = document.getElementById('ki-stand');
    if (kiForm && stand) {
      kiForm.addEventListener('submit', async e => {
        e.preventDefault();
        const knopfKi = kiForm.querySelector('button'); knopfKi.disabled = true; stand.hidden = false; stand.innerHTML = '<span class="puls"></span> Lauf wird gestartet …';
        try {
          const r = await fetch('/ki/starten', {method: 'POST', body: new FormData(kiForm), credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
          const d = await r.json();
          if (d.csrf) Object.entries(d.csrf).forEach(([n, v]) => { const i = kiForm.querySelector('input[name="' + n + '"]'); if (i) i.value = v; });
          if (!r.ok || !d.lauf) { stand.innerHTML = '<span class="fehler">' + (d.meldung || 'Start fehlgeschlagen.') + '</span>'; knopfKi.disabled = false; return; }
          const t = kiForm.querySelector('textarea'); t.value = t.value.split(': ')[0] + ': '; // Pfad behalten, Auftrag leeren
          const datei = form.querySelector('[name=pfad]').value;
          const tick = async () => {
            const s = await fetch('/ki/status/' + encodeURIComponent(d.lauf), {cache: 'no-store'}).then(x => x.json()).catch(() => null);
            if (!s) { setTimeout(tick, 5000); return; }
            if (s.ergebnis === null) { stand.innerHTML = '<span class="puls"></span> <strong>' + (s.letzte_aktion || s.status) + '</strong> <span class="mut">' + (s.dauer_s ? s.dauer_s + ' s · ' : '') + s.kosten_vk + '</span>'; setTimeout(tick, 4000); return; }
            const geaendert = (s.dateien || []).includes(datei), quellen = s.quellen && Object.keys(s.quellen).length;
            let html = '<strong>' + ({fertig: 'Fertig', fehler: 'Fehler', abgebrochen: 'Abgebrochen'}[s.status] || s.status) + '</strong> <span class="mut">' + s.dauer_s + ' s · ' + s.kosten_vk + '</span>';
            if (quellen) html += '<div class="medien-warnung">Externe Medien wurden übernommen. Bitte prüfen Sie eigenverantwortlich, ob alle erforderlichen Nutzungsrechte vorliegen und die geltenden gesetzlichen Bestimmungen eingehalten werden.</div>';
            html += '<div class="antwort">' + (s.ergebnis || '').replace(/[&<>]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;'}[c])) + '</div>';
            if (s.dateien && s.dateien.length) html += '<div class="mut klein">Geändert: ' + s.dateien.join(', ') + '</div>';
            if (geaendert) html += form.classList.contains('dirty') ? '<div class="fehler">Die KI hat diese Datei geändert – deine ungespeicherten Änderungen bleiben hier, bis du die Seite neu lädst.</div>' : '<div class="mut klein">Die Datei wurde neu geladen.</div>';
            stand.innerHTML = html; knopfKi.disabled = false;
            if (geaendert && !form.classList.contains('dirty')) { sessionStorage.setItem('sw-ki-stand', html); location.reload(); }
          };
          setTimeout(tick, 2000);
        } catch (err) { stand.innerHTML = '<span class="fehler">Start fehlgeschlagen.</span>'; knopfKi.disabled = false; }
      });
      const alt = sessionStorage.getItem('sw-ki-stand'); if (alt) { stand.hidden = false; stand.innerHTML = alt; sessionStorage.removeItem('sw-ki-stand'); }
    }
  }
})();
