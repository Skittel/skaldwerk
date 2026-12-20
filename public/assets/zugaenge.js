/* Skaldwerk – API-Zugänge (UI-Auftrag Phase 6, 20.12.2026, §48–§50): Dialoge zum Erstellen und Ändern, Rückfragen für
   Aktivieren, Deaktivieren, Token erneuern und Widerruf. Erstellen und Token erneuern laden die Seite neu (Token wird
   dann einmalig gezeigt); die übrigen Aktionen laufen per fetch und laden danach neu. */
(() => {
  'use strict';
  const seite = document.getElementById('az-seite'); if (!seite) return;
  const $ = id => document.getElementById(id);
  const melden = (t, art) => { if (window.swMelden) window.swMelden(t, art || 'ok'); else alert(t); };
  let csrf = {name: seite.dataset.csrfName, hash: seite.dataset.csrfHash};
  try { const m = sessionStorage.getItem('sw-az-meldung'); if (m) { sessionStorage.removeItem('sw-az-meldung'); const d = JSON.parse(m); melden(d.t, d.a); } } catch (e) {}
  document.querySelectorAll('[data-az-zu]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
  const neu = $('az-neu'); document.querySelectorAll('[data-az-neu]').forEach(b => b.addEventListener('click', () => { if (!neu) return; neu.querySelector('form').reset(); neu.showModal(); $('neu-bemerkung').focus(); }));

  const FRAGEN = {
    aktivieren: {titel: 'Zugang für heute aktivieren?', text: n => '„' + n + '“ kann dann bis Mitternacht über die API Änderungen übermitteln. Solange hält der Zugang die Bearbeitung exklusiv – Sie und andere Personen können die Website nur lesen.', ok: 'Für heute aktivieren', aktion: '/zugaenge/aktivieren'},
    deaktivieren: {titel: 'Zugang deaktivieren?', text: n => 'Der externe KI-Agent könnte derzeit Änderungen vorbereiten. Nach der Deaktivierung kann er keine weiteren Änderungen übermitteln. „' + n + '“ bleibt erhalten und kann an einem anderen Tag erneut aktiviert werden.', ok: 'API-Zugang deaktivieren', aktion: '/zugaenge/deaktivieren'},
    token: {titel: 'Token erneuern?', text: n => 'Das bisherige Token von „' + n + '“ wird sofort ungültig; Systeme, die es verwenden, verlieren den Zugriff. Das neue Token wird einmalig angezeigt.', ok: 'Token erneuern', aktion: '/zugaenge/token', neuladen: true},
    widerrufen: {titel: 'Zugang dauerhaft widerrufen?', text: n => '„' + n + '“ wird endgültig entfernt und das Token ungültig. Für einen späteren Zugriff erstellen Sie einen neuen Zugang.', ok: 'Dauerhaft widerrufen', aktion: '/zugaenge/loeschen', gefahr: true}
  };
  const frage = $('az-frage'), frageForm = $('az-frage-form');
  document.addEventListener('click', e => {
    const k = e.target.closest('[data-az]'); if (!k) return;
    const karte = k.closest('.az-karte'); if (!karte) return;
    const art = k.dataset.az, name = karte.dataset.bemerkung;
    const klapp = k.closest('details'); if (klapp) klapp.open = false;
    if (art === 'bearbeiten') {
      const f = $('az-bearbeiten-form'); f.elements.id.value = karte.dataset.id; $('edit-bemerkung').value = name; $('edit-ip').value = karte.dataset.ip || '';
      const rechte = (karte.dataset.rechte || '').split(',');
      f.querySelectorAll('input[name="rechte[]"]').forEach(c => { c.checked = rechte.includes(c.value); });
      $('az-bearbeiten').showModal(); $('edit-bemerkung').focus(); return;
    }
    const q = FRAGEN[art]; if (!q) return;
    frageForm.action = q.aktion; frageForm.elements.id.value = karte.dataset.id; frageForm.dataset.neuladen = q.neuladen ? '1' : '';
    $('az-frage-titel').textContent = q.titel; $('az-frage-text').textContent = q.text(name);
    const ok = $('az-frage-ok'); ok.textContent = q.ok; ok.classList.toggle('gefahr', !!q.gefahr);
    frage.showModal();
  });
  async function senden(form, zielUrl) {
    const fd = new FormData(form); fd.set(csrf.name, csrf.hash);
    let d = null;
    try { const r = await fetch(zielUrl, {method: 'POST', body: fd, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}); d = await r.json().catch(() => null); } catch (err) { d = null; }
    if (d && d.csrf) Object.entries(d.csrf).forEach(([n, v]) => { csrf = {name: n, hash: v}; document.querySelectorAll('input[name="' + n + '"]').forEach(i => { i.value = v; }); });
    return d;
  }
  frageForm.addEventListener('submit', async e => {
    if (frageForm.dataset.neuladen === '1') return; // Token erneuern: normales Formular, Seite zeigt das neue Token
    e.preventDefault();
    const ok = $('az-frage-ok'); ok.disabled = true;
    const d = await senden(frageForm, frageForm.action); ok.disabled = false;
    if (!d) { melden('Keine Antwort vom Server.', 'fehler'); return; }
    if (!d.ok) { melden(d.meldung || 'Das hat nicht geklappt.', 'fehler'); frage.close(); return; }
    try { sessionStorage.setItem('sw-az-meldung', JSON.stringify({t: d.meldung, a: 'ok'})); } catch (err) {}
    location.href = '/zugaenge';
  });
  const bf = $('az-bearbeiten-form');
  if (bf) bf.addEventListener('submit', async e => {
    e.preventDefault();
    if (!bf.querySelector('input[name="rechte[]"]:checked')) { melden('Bitte mindestens eine Berechtigung wählen.', 'fehler'); return; }
    const d = await senden(bf, bf.action);
    if (!d) { melden('Keine Antwort vom Server.', 'fehler'); return; }
    if (!d.ok) { melden(d.meldung || 'Das hat nicht geklappt.', 'fehler'); return; }
    try { sessionStorage.setItem('sw-az-meldung', JSON.stringify({t: d.meldung, a: 'ok'})); } catch (err) {}
    location.href = '/zugaenge';
  });
  const nf = neu ? neu.querySelector('form') : null;
  if (nf) nf.addEventListener('submit', e => { if (!nf.querySelector('input[name="rechte[]"]:checked')) { e.preventDefault(); melden('Bitte mindestens eine Berechtigung wählen.', 'fehler'); } });
})();
