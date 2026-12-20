/* Skaldwerk – Versionsverlauf (UI-Auftrag Phase 4, 20.12.2026, §24–§36).
   Zweispaltig (spalten.js), Zeitleiste mit Suche/Filtern und Nachladen ohne Seitenwechsel, Details mit Reitern
   Übersicht | Vorschau (historisch, vorschau.js) | Vergleich (vergleich-ansicht.js), Wiederherstellen ganz oder je
   Datei mit vorab berechneter Auswirkung, „Letzte Änderung rückgängig machen“. Keine Dateien werden ohne den
   Bestätigungsdialog verändert. */
(() => {
  'use strict';
  const seite = document.getElementById('vl-seite'); if (!seite) return;
  const $ = id => document.getElementById(id);
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const melden = (t, art) => { if (window.swMelden) window.swMelden(t, art || 'ok'); else alert(t); };
  const zeitText = z => { const m = /^(\d{4})-(\d\d)-(\d\d)[ T](\d\d):(\d\d)/.exec(String(z || '')); return m ? m[3] + '.' + m[2] + '.' + m[1] + ', ' + m[4] + ':' + m[5] + ' Uhr' : (z || ''); };
  let csrf = {name: seite.dataset.csrfName, hash: seite.dataset.csrfHash};
  const csrfSetzen = c => { if (!c) return; Object.entries(c).forEach(([n, v]) => { csrf = {name: n, hash: v}; }); };
  const kopfzeilen = {'X-Requested-With': 'XMLHttpRequest'};
  const get = async url => { try { const r = await fetch(url, {cache: 'no-store', credentials: 'same-origin', headers: kopfzeilen}); const d = await r.json().catch(() => null); if (d && d.csrf) csrfSetzen(d.csrf); return d || {ok: false, meldung: 'Keine Antwort vom Server.'}; } catch (e) { return {ok: false, meldung: 'Keine Verbindung zum Server.'}; } };
  const post = async (url, felder) => {
    const fd = new FormData(); Object.entries(felder || {}).forEach(([k, v]) => { if (v !== undefined && v !== null) fd.append(k, v); }); fd.set(csrf.name, csrf.hash);
    try { const r = await fetch(url, {method: 'POST', body: fd, credentials: 'same-origin', headers: kopfzeilen}); const d = await r.json().catch(() => null); if (d && d.csrf) csrfSetzen(d.csrf); if (!d && r.status === 403) return {ok: false, meldung: 'Die Sitzung ist abgelaufen oder das Formular veraltet. Bitte Seite neu laden.'}; return d || {ok: false, meldung: 'Keine Antwort vom Server.', status: r.status}; } catch (e) { return {ok: false, meldung: 'Keine Verbindung zum Server.'}; }
  };

  // Spalten
  if (window.swSpalten) window.swSpalten(seite, $('vl-griff'), 'sw-vl-b', null);
  // Meldung nach Wiederherstellung (vor dem Neuladen gemerkt)
  try { const m = sessionStorage.getItem('sw-vl-meldung'); if (m) { sessionStorage.removeItem('sw-vl-meldung'); melden(m, 'ok'); } } catch (e) {}

  // ---- Zeitleiste: Suche, Filter, Nachladen ----
  const form = $('vl-filterform'), liste = $('vl-liste'), rechts = $('vl-rechts'), zaehler = $('vl-zaehler'), mehrWrap = $('vl-mehr-wrap'), mehrKnopf = $('vl-mehr');
  let gewaehlt = parseInt(seite.dataset.s, 10) || 0, ladeNr = 0;
  const params = () => { const p = new URLSearchParams(new FormData(form)); [...p.keys()].forEach(k => { if (!p.get(k)) p.delete(k); }); return p; };
  const tageZusammen = () => { let letzter = null; liste.querySelectorAll('.vl-tag').forEach(t => { if (t.dataset.tag === letzter) t.remove(); else letzter = t.dataset.tag; }); };
  const zaehlerSetzen = treffer => { if (!zaehler) return; const gesamt = parseInt(zaehler.dataset.gesamt, 10) || 0; const n = parseInt(treffer, 10); if (isNaN(n)) return; zaehler.textContent = n === gesamt ? gesamt + (gesamt === 1 ? ' Eintrag' : ' Einträge') : n + ' von ' + gesamt + ' Einträgen'; };
  const urlSetzen = () => { const p = params(); if (gewaehlt) p.set('s', gewaehlt); try { history.replaceState(history.state, '', '/verlauf' + (p.toString() ? '?' + p : '')); } catch (e) {} };
  async function listeLaden(anhaengen) {
    const p = params(); p.set('s', gewaehlt);
    if (anhaengen) { const alle = liste.querySelectorAll('.vl-eintrag'); if (alle.length) p.set('vor', alle[alle.length - 1].dataset.id); }
    const nr = ++ladeNr; liste.setAttribute('aria-busy', 'true'); if (mehrKnopf) mehrKnopf.disabled = true;
    let r, html = '';
    try { r = await fetch('/verlauf/liste?' + p, {cache: 'no-store', credentials: 'same-origin', headers: kopfzeilen}); html = await r.text(); } catch (e) { r = null; }
    if (nr !== ladeNr) return;
    liste.removeAttribute('aria-busy'); if (mehrKnopf) mehrKnopf.disabled = false;
    if (!r || !r.ok) { melden('Die Liste konnte nicht geladen werden.', 'fehler'); return; }
    if (anhaengen) liste.insertAdjacentHTML('beforeend', html); else liste.innerHTML = html.trim() ? html : '<div class="sw-leer">Keine Einträge passen zu Suche und Filtern.</div>';
    tageZusammen();
    if (mehrWrap) mehrWrap.hidden = r.headers.get('X-Weitere') !== '1';
    zaehlerSetzen(r.headers.get('X-Treffer'));
    if (!anhaengen) urlSetzen();
  }
  let suchTimer = null;
  form.addEventListener('submit', e => { e.preventDefault(); listeLaden(false); const f = form.querySelector('.vl-filter'); if (f) f.open = false; });
  form.querySelector('[name=q]').addEventListener('input', () => { clearTimeout(suchTimer); suchTimer = setTimeout(() => listeLaden(false), 300); });
  form.querySelectorAll('select, input[type=checkbox], input[type=date], input[name=datei]').forEach(el => el.addEventListener('change', () => {
    if (el.name === 'zeitraum') { const z = form.querySelector('.vl-filter-zeitraum'); if (z) z.hidden = el.value !== 'eigen'; if (el.value === 'eigen') return; }
    listeLaden(false);
  }));
  if (mehrKnopf) mehrKnopf.addEventListener('click', () => listeLaden(true));

  // ---- Auswahl eines Eintrags ----
  async function waehlen(id, push) {
    if (!id) return;
    gewaehlt = id;
    liste.querySelectorAll('.vl-eintrag').forEach(a => { const an = parseInt(a.dataset.id, 10) === id; a.classList.toggle('aktiv', an); a.setAttribute('aria-current', an ? 'true' : 'false'); });
    rechts.setAttribute('aria-busy', 'true');
    let r, html = '';
    try { r = await fetch('/verlauf/eintrag/' + id, {cache: 'no-store', credentials: 'same-origin', headers: kopfzeilen}); html = await r.text(); } catch (e) { r = null; }
    rechts.removeAttribute('aria-busy');
    if (gewaehlt !== id) return;
    if (!r) { melden('Der Eintrag konnte nicht geladen werden.', 'fehler'); return; }
    rechts.innerHTML = html; rechts.scrollTop = 0; verdrahten();
    const p = params(); p.set('s', id);
    try { if (push) history.pushState({s: id}, '', '/verlauf?' + p); else history.replaceState({s: id}, '', '/verlauf?' + p); } catch (e) {}
  }
  liste.addEventListener('click', e => { const a = e.target.closest('.vl-eintrag'); if (!a || e.ctrlKey || e.metaKey || e.button) return; e.preventDefault(); const id = parseInt(a.dataset.id, 10); if (id !== gewaehlt) waehlen(id, true); });
  liste.addEventListener('keydown', e => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    const alle = [...liste.querySelectorAll('.vl-eintrag')], i = alle.indexOf(document.activeElement); if (i < 0) return;
    const n = alle[i + (e.key === 'ArrowDown' ? 1 : -1)]; if (!n) return; e.preventDefault(); n.focus(); waehlen(parseInt(n.dataset.id, 10), true);
  });
  window.addEventListener('popstate', e => { const s = (e.state && e.state.s) || parseInt(new URLSearchParams(location.search).get('s') || '', 10) || 0; if (s && s !== gewaehlt) waehlen(s, false); });

  // ---- Details: Reiter, Vorschau, Vergleich, Wiederherstellen ----
  function reiter(detail, name) {
    detail.querySelectorAll('[data-reiter]').forEach(b => { const an = b.dataset.reiter === name; b.classList.toggle('aktiv', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
    detail.querySelectorAll('[data-inhalt]').forEach(s => { s.hidden = s.dataset.inhalt !== name; });
    if (name === 'vorschau') vorschauStarten(detail);
    if (name === 'vergleich') vergleichStarten(detail, false);
  }
  async function vorschauStarten(detail) {
    const box = detail.querySelector('.vl-vorschau'); if (!box || box.dataset.bereit) return; box.dataset.bereit = '1';
    if (!window.swVorschau) { box.innerHTML = '<div class="sw-leer">Die Vorschau-Komponente ist nicht geladen.</div>'; return; }
    const d = await post('/verlauf/historisch', {s: detail.dataset.id});
    if (!d.ok) { box.innerHTML = '<div class="sw-leer">' + esc(d.meldung || 'Die Vorschau konnte nicht vorbereitet werden.') + '</div>'; delete box.dataset.bereit; return; }
    box.innerHTML = ''; box.classList.add('vs', 'kompakt');
    box.dataset.url = d.url; box.dataset.kennung = seite.dataset.kennung; box.dataset.geraete = seite.dataset.geraete; box.dataset.standard = seite.dataset.standard;
    box.vs = window.swVorschau(box, {kontext: 'verlauf', startModus: 'desktop', kompakt: true, seitenUrl: '/verlauf/seiten?s=' + encodeURIComponent(detail.dataset.id)});
  }
  async function vergleichStarten(detail, neu, startPfad) {
    const box = detail.querySelector('.vl-vergleich'), sel = detail.querySelector('[data-vergleich-basis]'); if (!box) return;
    const basis = sel && sel.value ? sel.value : (detail.dataset.vorher !== '0' ? 'vorher' : 'arbeit');
    if (box.dataset.basis === basis && !neu) { if (startPfad && box.vgApi) box.vgApi.zeige(startPfad); return; }
    box.dataset.basis = basis; box.vgApi = null;
    if (!window.swVergleichAnsicht || !window.swVergleich || !window.Diff) { box.innerHTML = '<div class="sw-leer">Die Vergleichskomponente ist nicht geladen.</div>'; return; }
    const id = detail.dataset.id, vorher = detail.dataset.vorher;
    const von = basis === 'vorher' ? 's:' + vorher : 's:' + id, bis = basis === 'vorher' ? 's:' + id : 'arbeit';
    box.innerHTML = '<div class="sw-leer">Vergleich wird geladen …</div>';
    const d = await get('/vergleich/uebersicht?von=' + encodeURIComponent(von) + '&bis=' + encodeURIComponent(bis));
    if (box.dataset.basis !== basis) return;
    if (!d.ok) { box.innerHTML = '<div class="sw-leer">' + esc(d.meldung || 'Vergleich nicht möglich.') + '</div>'; return; }
    box.innerHTML = '';
    const info = i => ({bezeichnung: i.art === 'arbeit' ? 'Aktueller Arbeitsstand' : (i.bezeichnung || 'Versionsstand'), zeit: i.zeit ? zeitText(i.zeit) : ''});
    box.vgApi = window.swVergleichAnsicht(box, {
      titel: basis === 'vorher' ? 'Änderungen dieses Eintrags' : 'Unterschied zum aktuellen Arbeitsstand',
      untertitel: d.anzahl + (d.anzahl === 1 ? ' Datei' : ' Dateien') + ' · +' + d.plus + ' −' + d.minus,
      hinweis: basis === 'arbeit' && d.anzahl ? 'So würde sich der Arbeitsstand bei einer Wiederherstellung dieses Stands ändern (links der gewählte Stand, rechts der heutige).' : null,
      von: info(d.von), bis: info(d.bis), dateien: d.dateien, start: startPfad || null,
      leerText: basis === 'arbeit' ? 'Der aktuelle Arbeitsstand entspricht diesem Stand.' : 'Dieser Eintrag hat keine Dateien verändert.',
      laden: async x => { const r = await get('/vergleich/datei?pfad=' + encodeURIComponent(x.pfad) + '&von=' + encodeURIComponent(von) + '&bis=' + encodeURIComponent(bis)); return r.ok ? {links: r.von, rechts: r.bis} : null; }
    });
  }
  async function anzeigen(detail, pfad) {
    reiter(detail, 'vergleich');
    const box = detail.querySelector('.vl-vergleich'); box.dataset.basis = 'datei:' + pfad; box.vgApi = null;
    box.innerHTML = '<div class="sw-leer">Lade /' + esc(pfad) + ' …</div>';
    const s = 's:' + detail.dataset.id;
    const r = await get('/vergleich/datei?pfad=' + encodeURIComponent(pfad) + '&von=' + encodeURIComponent(s) + '&bis=' + encodeURIComponent(s));
    if (box.dataset.basis !== 'datei:' + pfad) return;
    if (!r.ok || !r.bis || !r.bis.vorhanden) { box.innerHTML = '<div class="sw-leer">' + esc((r && r.meldung) || 'Diese Datei gibt es in diesem Stand nicht.') + '</div>'; return; }
    const x = r.bis, kopf = '<div class="vg-leiste"><h2>/' + esc(pfad) + '</h2><span class="mut">Stand vom ' + esc(detail.dataset.zeit) + '</span>' + (detail.dataset.vorher !== '0' ? '<button type="button" class="vg-knopf" data-zum-vergleich="' + esc(pfad) + '">Mit vorherigem Stand vergleichen</button>' : '') + '</div>';
    if (x.art === 'text') box.innerHTML = '<div class="vg-ansicht">' + kopf + '<pre class="vl-quelle"><code>' + esc(x.inhalt) + '</code></pre></div>';
    else if (x.art === 'bild') box.innerHTML = '<div class="vg-ansicht">' + kopf + '<div class="vg-bilder"><div class="vg-bild"><div class="rahmen"><img src="' + esc(x.url) + '" alt="/' + esc(pfad) + '"></div></div></div></div>';
    else box.innerHTML = '<div class="vg-ansicht">' + kopf + '<div class="vg-meta"><p>Binärdatei, ' + esc(String(x.bytes)) + ' Bytes.' + (x.url ? ' <a href="' + esc(x.url) + '&download=1">Herunterladen</a>' : '') + '</p></div></div>';
  }

  const dialog = $('vl-dialog'), dlgTitel = $('vl-dialog-titel'), dlgText = $('vl-dialog-text'), dlgOk = $('vl-dialog-ok');
  let dlgAktion = null;
  dialog.querySelector('[data-vl-abbrechen]').addEventListener('click', () => dialog.close());
  dlgOk.addEventListener('click', async () => { if (!dlgAktion) return; dlgOk.disabled = true; dlgOk.textContent = 'Wird wiederhergestellt …'; try { await dlgAktion(); } finally { dlgOk.disabled = false; } });
  async function wiederherstellen(detail, sid, pfade, art) {
    const p = new URLSearchParams({s: sid}); if (pfade) p.set('dateien', JSON.stringify(pfade));
    const d = await get('/verlauf/auswirkung?' + p);
    if (!d.ok) { melden(d.meldung || 'Die Auswirkungen konnten nicht berechnet werden.', 'fehler'); return; }
    const z = d.zaehlung, a = d.auswirkung, summe = z.geaendert + z.wiederhergestellt + z.entfernt;
    const zeile = (n, e, m) => n ? '<li>' + n + ' ' + (n === 1 ? e : m) + '</li>' : '';
    dlgTitel.textContent = art === 'rueckgaengig' ? 'Letzte Änderung rückgängig machen?' : pfade ? (pfade.length === 1 ? 'Diese Datei wiederherstellen?' : 'Ausgewählte Dateien wiederherstellen?') : 'Arbeitsstand wiederherstellen?';
    let html = '<p>' + (art === 'rueckgaengig' ? 'Der Arbeitsstand wird wieder so, wie er vor „' + esc(detail.dataset.titel) + '“ war (Stand vom ' + esc(d.zeit) + ').' : pfade ? 'Die gewählten Dateien werden auf den Stand vom <strong>' + esc(d.zeit) + '</strong> gebracht. Alle anderen Dateien bleiben wie sie sind.' : 'Alle Dateien werden auf den Stand vom <strong>' + esc(d.zeit) + '</strong> gebracht.') + '</p>';
    if (summe === 0) html += '<p class="vl-dialog-ok">Der Arbeitsstand entspricht in diesen Dateien bereits diesem Stand – es gibt nichts zu ändern.</p>';
    else html += '<ul class="vl-auswirkung">' + zeile(z.geaendert, 'Datei wird geändert', 'Dateien werden geändert') + zeile(z.wiederhergestellt, 'seitdem gelöschte Datei kommt zurück', 'seitdem gelöschte Dateien kommen zurück') + zeile(z.entfernt, 'seitdem hinzugekommene Datei wird entfernt', 'seitdem hinzugekommene Dateien werden entfernt') + zeile(z.unveraendert, 'Datei bleibt unverändert', 'Dateien bleiben unverändert') + '</ul>';
    if (a.hinweise && a.hinweise.length) html += '<div class="vl-dialog-hinweise"><strong>Bitte beachten</strong><ul>' + a.hinweise.map(h => '<li>' + esc(h) + '</li>').join('') + '</ul></div>';
    const betroffen = [].concat(a.geaendert, a.wiederhergestellt, a.entfernt);
    if (betroffen.length && betroffen.length <= 40) html += '<details class="vl-dialog-dateien"><summary>Betroffene Dateien anzeigen</summary><ul>' + betroffen.map(x => '<li><code>/' + esc(x) + '</code></li>').join('') + '</ul></details>';
    if (pfade) html += '<p class="vl-dialog-hinweis">Sie stellen einzelne Dateien aus einem früheren Arbeitsstand wieder her. Abhängigkeiten zu anderen Dateien können sich zwischenzeitlich geändert haben. Bitte prüfen Sie anschließend die Website in der Vorschau.</p>';
    html += '<p class="mut">Der heutige Arbeitsstand bleibt als eigener Eintrag im Verlauf erhalten und kann jederzeit wieder hergestellt werden.</p>';
    dlgText.innerHTML = html;
    dlgOk.textContent = art === 'rueckgaengig' ? 'Rückgängig machen' : pfade ? 'Dateien wiederherstellen' : 'Stand wiederherstellen';
    dlgOk.disabled = summe === 0;
    dlgAktion = async () => {
      const r = await post('/verlauf/wiederherstellen', {schnappschuss: sid, erwartet: d.aktuell, dateien: pfade ? JSON.stringify(pfade) : '', grund: art === 'rueckgaengig' ? 'rueckgaengig' : ''});
      if (!r.ok) { melden(r.meldung || 'Wiederherstellen fehlgeschlagen.', 'fehler'); dialog.close(); if (r.aktuell) waehlen(gewaehlt, false); return; }
      try { sessionStorage.setItem('sw-vl-meldung', r.meldung || 'Wiederhergestellt.'); } catch (e) {}
      location.href = '/verlauf?s=' + encodeURIComponent(r.id);
    };
    dialog.showModal();
  }

  function verdrahten() {
    const detail = rechts.querySelector('.vl-detail'); if (!detail) return;
    detail.querySelectorAll('[data-reiter]').forEach(b => b.addEventListener('click', () => reiter(detail, b.dataset.reiter)));
    const basis = detail.querySelector('[data-vergleich-basis]'); if (basis) basis.addEventListener('change', () => vergleichStarten(detail, true));
    detail.addEventListener('click', e => {
      const an = e.target.closest('[data-anzeigen]'); if (an) { anzeigen(detail, an.dataset.anzeigen); return; }
      const vg = e.target.closest('[data-vergleichen]'); if (vg) { const s = detail.querySelector('[data-vergleich-basis]'); if (s) s.value = 'vorher'; reiter(detail, 'vergleich'); vergleichStarten(detail, detail.querySelector('.vl-vergleich').dataset.basis !== 'vorher', vg.dataset.vergleichen); return; }
      const zv = e.target.closest('[data-zum-vergleich]'); if (zv) { const s = detail.querySelector('[data-vergleich-basis]'); if (s) s.value = 'vorher'; vergleichStarten(detail, true, zv.dataset.zumVergleich); return; }
      if (e.target.closest('[data-wiederherstellen]')) { wiederherstellen(detail, detail.dataset.id, null, 'ganz'); return; }
      if (e.target.closest('[data-rueckgaengig-knopf]')) { wiederherstellen(detail, detail.dataset.rueckgaengig, null, 'rueckgaengig'); return; }
      if (e.target.closest('[data-dateien-wiederherstellen]')) { const pfade = [...detail.querySelectorAll('.vl-dateien tbody input[type=checkbox]:checked')].map(c => c.value); if (pfade.length) wiederherstellen(detail, detail.dataset.id, pfade, 'dateien'); }
    });
    const alle = detail.querySelector('[data-alle]'), knopf = detail.querySelector('[data-dateien-wiederherstellen]');
    const kaestchen = () => [...detail.querySelectorAll('.vl-dateien tbody input[type=checkbox]')];
    const pruefen = () => { const n = kaestchen().filter(c => c.checked).length; if (knopf) { knopf.disabled = n === 0; knopf.textContent = n ? (n === 1 ? '1 Datei wiederherstellen' : n + ' Dateien wiederherstellen') : 'Ausgewählte Dateien wiederherstellen'; } if (alle) { alle.checked = n > 0 && n === kaestchen().length; alle.indeterminate = n > 0 && n < kaestchen().length; } };
    if (alle) alle.addEventListener('change', () => { kaestchen().forEach(c => { c.checked = alle.checked; }); pruefen(); });
    kaestchen().forEach(c => c.addEventListener('change', pruefen));
    const start = new URLSearchParams(location.search).get('reiter'); if (start && detail.querySelector('[data-reiter="' + start + '"]')) reiter(detail, start);
  }
  verdrahten();
})();
