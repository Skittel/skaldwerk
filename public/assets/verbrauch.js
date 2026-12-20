/* Skaldwerk – KI-Verbrauch (UI-Auftrag Phase 7, 20.12.2026): Reiter, Filter ohne Neuladen, Nachladen je 25, CSV mit Filtern, Diagramm-Tooltip */
(() => {
  'use strict';
  const seite = document.getElementById('vb-seite'); if (!seite) return;
  const $ = id => document.getElementById(id);
  // Reiter
  const reiter = seite.querySelectorAll('[data-reiter]'), tafeln = seite.querySelectorAll('[data-tafel]');
  const zeige = name => { reiter.forEach(b => { const an = b.dataset.reiter === name; b.classList.toggle('aktiv', an); b.setAttribute('aria-selected', an ? 'true' : 'false'); }); tafeln.forEach(t => { t.hidden = t.dataset.tafel !== name; }); try { sessionStorage.setItem('sw-vb-reiter', name); } catch (e) {} };
  reiter.forEach(b => b.addEventListener('click', () => zeige(b.dataset.reiter)));
  const start = location.hash === '#auftraege' ? 'auftraege' : (seite.dataset.filter && seite.dataset.filter !== '{"benutzer":"","zugang":"","typ":"","q":"","von":"","bis":"","kostenfrei":false}' ? 'auftraege' : null);
  if (start) zeige(start);
  // Filter + Nachladen
  const form = $('vb-filter'), liste = $('vb-liste'), mehr = $('vb-mehr'), mehrWrap = $('vb-mehr-wrap'), treffer = $('vb-treffer'), csv = $('vb-csv');
  const query = () => { const fd = new FormData(form); const p = new URLSearchParams(); fd.forEach((v, k) => { if (v !== '') p.set(k, v); }); return p; };
  const csvSetzen = () => { const p = query(); p.set('art', 'auftraege'); csv.href = '/verbrauch/csv?' + p.toString(); };
  async function laden(seiteNr, anhaengen) {
    const p = query(); p.set('seite', String(seiteNr)); mehr.disabled = true;
    try {
      const r = await fetch('/verbrauch/auftraege?' + p.toString(), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
      const html = await r.text();
      if (anhaengen) liste.insertAdjacentHTML('beforeend', html); else liste.innerHTML = html;
      const n = parseInt(r.headers.get('X-Treffer') || '0', 10); treffer.textContent = n + (n === 1 ? ' Auftrag' : ' Aufträge'); treffer.dataset.gesamt = String(n);
      mehrWrap.hidden = r.headers.get('X-Weitere') !== '1'; mehr.dataset.seite = String(seiteNr + 1);
    } catch (e) { if (window.swMelden) swMelden('Die Aufträge konnten nicht geladen werden.', 'fehler'); }
    mehr.disabled = false;
  }
  form.addEventListener('submit', e => { e.preventDefault(); csvSetzen(); const p = query(); history.replaceState(null, '', '/verbrauch' + (p.toString() ? '?' + p.toString() : '') + '#auftraege'); laden(0, false); });
  form.querySelectorAll('select, input[type=checkbox], input[type=date]').forEach(el => el.addEventListener('change', () => form.requestSubmit()));
  let timer = null; form.querySelector('input[name=q]').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => form.requestSubmit(), 350); });
  mehr.addEventListener('click', () => laden(parseInt(mehr.dataset.seite || '1', 10), true));
  csvSetzen();
  liste.addEventListener('click', e => { if (e.target.closest('a')) return; const tr = e.target.closest('tr[data-link]'); if (tr) location.href = tr.dataset.link; });
  // Diagramm: Tooltip bei Hover und Fokus (Säulen tragen data-tipp; kopf.php stellt den gemeinsamen Tipp bereit, Fallback hier)
  const dia = seite.querySelector('.vb-diagramm'); if (!dia) return;
  let tipp = null;
  const tippZeigen = (g) => { if (!tipp) { tipp = document.createElement('div'); tipp.className = 'vb-tipp'; dia.appendChild(tipp); } tipp.textContent = g.dataset.tipp; const r = g.querySelector('.vb-balkenform').getBoundingClientRect(), d = dia.getBoundingClientRect(); tipp.style.left = (r.left - d.left + r.width / 2) + 'px'; tipp.style.top = (r.top - d.top - 8) + 'px'; tipp.hidden = false; };
  const tippWeg = () => { if (tipp) tipp.hidden = true; };
  dia.querySelectorAll('.vb-saeule').forEach(g => { g.addEventListener('mouseenter', () => tippZeigen(g)); g.addEventListener('mouseleave', tippWeg); g.addEventListener('focus', () => tippZeigen(g)); g.addEventListener('blur', tippWeg); });
})();
