/* Skaldwerk – Kundenvorschau (UI-Auftrag Phase 5, 20.12.2026, §40–§42): QR-Dialog, Aktionen je Link mit Dialog
   (Bezeichnung, Gültigkeit, erneut aktivieren) oder Rückfrage (deaktivieren, dauerhaft widerrufen). Nach einer Aktion
   wird die Seite neu geladen und die Meldung gezeigt. */
(() => {
  'use strict';
  const seite = document.getElementById('kv-seite'); if (!seite) return;
  const $ = id => document.getElementById(id);
  const melden = (t, art) => { if (window.swMelden) window.swMelden(t, art || 'ok'); else alert(t); };
  let csrf = {name: seite.dataset.csrfName, hash: seite.dataset.csrfHash};
  try { const m = sessionStorage.getItem('sw-kv-meldung'); if (m) { sessionStorage.removeItem('sw-kv-meldung'); const d = JSON.parse(m); melden(d.t, d.a); } } catch (e) {}

  // QR-Dialog (§41): Bild kommt lokal von /vorschauen/qr/<id>
  const qr = $('kv-qr');
  document.addEventListener('click', e => {
    const k = e.target.closest('[data-kv-qr]'); if (!k) return;
    const karte = k.closest('.kv-karte'), d = karte ? karte.dataset : k.dataset;
    $('kv-qr-bild').src = '/vorschauen/qr/' + encodeURIComponent(d.id) + '?v=' + Date.now();
    $('kv-qr-download').href = '/vorschauen/qr/' + encodeURIComponent(d.id) + '?g=2&download=1';
    $('kv-qr-text').textContent = (d.bezeichnung ? d.bezeichnung + ' · ' : '') + 'gültig bis ' + d.gueltigBis;
    $('kv-qr-adresse').textContent = d.adresse;
    qr.showModal();
  });
  document.querySelectorAll('[data-kv-zu]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));

  // Aktionen (§42)
  const form = $('kv-formular'), dlg = $('kv-form'), nameFeld = $('kv-form-name-feld'), dauerFeld = $('kv-form-dauer-feld');
  const TEXTE = {
    umbenennen: {titel: 'Bezeichnung ändern', text: 'Die Bezeichnung hilft Ihnen, den Link später wiederzuerkennen. Empfänger sehen sie nicht.', ok: 'Speichern', felder: ['name']},
    verlaengern: {titel: 'Gültigkeit anpassen', text: 'Die neue Frist gilt ab jetzt. Die Adresse bleibt unverändert.', ok: 'Gültigkeit setzen', felder: ['dauer']},
    aktivieren: {titel: 'Vorschaulink erneut aktivieren', text: 'Die Adresse bleibt dieselbe; wer sie kennt, kann den aktuellen Arbeitsstand wieder ansehen.', ok: 'Erneut aktivieren', felder: ['dauer']},
    deaktivieren: {titel: 'Vorschaulink deaktivieren?', text: 'Die Adresse ist dann vorübergehend nicht erreichbar. Sie können den Link jederzeit erneut aktivieren – die Adresse bleibt gleich.', ok: 'Deaktivieren', felder: []},
    widerrufen: {titel: 'Vorschaulink dauerhaft widerrufen?', text: 'Diese Adresse wird nie wieder gültig – auch nicht durch erneutes Aktivieren. Für eine spätere Freigabe erstellen Sie einen neuen Link.', ok: 'Dauerhaft widerrufen', felder: []}
  };
  document.addEventListener('click', e => {
    const k = e.target.closest('[data-kv]'); if (!k) return;
    const karte = k.closest('.kv-karte'), art = k.dataset.kv, t = TEXTE[art]; if (!karte || !t) return;
    form.elements.id.value = karte.dataset.id; form.elements.aktion.value = art;
    $('kv-form-titel').textContent = t.titel; $('kv-form-text').textContent = (karte.dataset.bezeichnung ? '„' + karte.dataset.bezeichnung + '“ – ' : '') + t.text;
    nameFeld.hidden = !t.felder.includes('name'); dauerFeld.hidden = !t.felder.includes('dauer');
    form.elements.bezeichnung.value = karte.dataset.bezeichnung || '';
    const ok = $('kv-form-ok'); ok.textContent = t.ok; ok.classList.toggle('gefahr', art === 'widerrufen');
    dlg.showModal(); if (!nameFeld.hidden) { form.elements.bezeichnung.focus(); form.elements.bezeichnung.select(); }
  });
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(form); fd.set(csrf.name, csrf.hash);
    const ok = $('kv-form-ok'); ok.disabled = true;
    let d = null;
    try { const r = await fetch('/vorschauen/aktion', {method: 'POST', body: fd, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}); d = await r.json().catch(() => null); } catch (err) { d = null; }
    ok.disabled = false;
    if (d && d.csrf) Object.entries(d.csrf).forEach(([n, v]) => { csrf = {name: n, hash: v}; form.querySelector('input[name="' + n + '"]') && (form.querySelector('input[name="' + n + '"]').value = v); });
    if (!d) { melden('Keine Antwort vom Server.', 'fehler'); return; }
    if (!d.ok) { melden(d.meldung || 'Das hat nicht geklappt.', 'fehler'); dlg.close(); return; }
    try { sessionStorage.setItem('sw-kv-meldung', JSON.stringify({t: d.meldung, a: 'ok'})); } catch (err) {}
    location.href = '/vorschauen';
  });
})();
