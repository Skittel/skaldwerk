// KI-Assistent (Stefan, 20.12.2026): Spaltenbreite, Auftragsverlauf, Eingabe, Start per fetch, Poller, Nachladen
(() => {
  const seite = document.getElementById('ki-seite'); if (!seite) return;
  const $ = id => document.getElementById(id);
  const verlauf = $('ki-verlauf'), liste = $('ki-liste'), form = $('ki-form'), ta = $('ki-prompt'), start = $('ki-start'), fehler = $('ki-fehler');
  let sendet = false; // true, solange ein Start übertragen wird oder ein Auftrag läuft
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

  // ---- Spaltenbreite: Vorgabe je Bildschirmbreite, gemerkt in localStorage, Doppelklick = Vorgabe ----
  // Vorgabe (Stefan, 20.12.2026): 36 % der Breite, mindestens 420, höchstens 800 px
  const vorgabe = () => Math.max(420, Math.min(800, Math.round(seite.clientWidth * 0.36)));
  const begrenzen = b => Math.max(420, Math.min(b, Math.floor(seite.clientWidth * 0.6)));
  const setzen = b => { seite.style.setProperty('--ki-b', begrenzen(b) + 'px'); if (window.swRahmenPassen) window.swRahmenPassen(); if (typeof kuerzen === 'function') kuerzen(liste); };
  let gemerkt = null; try { gemerkt = parseInt(localStorage.getItem('sw-ki-b') || '', 10) || null; } catch (e) {}
  setzen(gemerkt || vorgabe());
  addEventListener('resize', () => setzen(gemerkt || vorgabe()));
  const griff = $('ki-griff');
  if (griff) {
    griff.addEventListener('pointerdown', e => {
      e.preventDefault(); griff.setPointerCapture(e.pointerId); seite.classList.add('zieht');
      const links = seite.getBoundingClientRect().left;
      const bewegen = ev => setzen(ev.clientX - links);
      const ende = () => { griff.removeEventListener('pointermove', bewegen); griff.removeEventListener('pointerup', ende); seite.classList.remove('zieht'); gemerkt = parseInt(seite.style.getPropertyValue('--ki-b'), 10); try { localStorage.setItem('sw-ki-b', String(gemerkt)); } catch (err) {} };
      griff.addEventListener('pointermove', bewegen); griff.addEventListener('pointerup', ende);
    });
    griff.addEventListener('dblclick', () => { gemerkt = null; try { localStorage.removeItem('sw-ki-b'); } catch (e) {} setzen(vorgabe()); });
  }
  const breit = $('ki-breit');
  if (breit) breit.addEventListener('click', () => { const an = seite.classList.toggle('nur-vorschau'); breit.querySelector('.an').hidden = an; breit.querySelector('.aus').hidden = !an; breit.dataset.tipp = an ? 'Assistent wieder einblenden' : 'Vorschau vergrößern (Assistent ausblenden)'; if (window.swRahmenPassen) setTimeout(window.swRahmenPassen, 30); });
  const neuLaden = $('ki-neu-laden'), iframe = $('ki-iframe');
  if (neuLaden && iframe) neuLaden.addEventListener('click', () => { try { iframe.contentWindow.location.reload(); } catch (e) { iframe.src = iframe.src; } });

  // ---- Verlauf: unten beginnen, „Zum neuesten“, lange Texte kürzen, Details, Übernehmen, Bilder groß ----
  const unten = () => { verlauf.scrollTop = verlauf.scrollHeight; };
  const nahUnten = () => verlauf.scrollHeight - verlauf.scrollTop - verlauf.clientHeight < 80;
  const neuester = $('ki-neuester');
  verlauf.addEventListener('scroll', () => { neuester.hidden = nahUnten(); });
  neuester.addEventListener('click', () => { verlauf.scrollTo({top: verlauf.scrollHeight, behavior: 'smooth'}); });
  // „Mehr anzeigen“ nur, wenn wirklich Text abgeschnitten ist; wird nach Breitenänderungen neu geprüft
  const kuerzen = wurzel => wurzel.querySelectorAll('.le-text.lang').forEach(t => {
    const knopf = t.nextElementSibling; if (!knopf || !knopf.classList.contains('le-mehr')) return;
    if (!t.dataset.verdrahtet) { t.dataset.verdrahtet = '1'; knopf.addEventListener('click', () => { const offen = t.classList.toggle('offen'); knopf.textContent = offen ? 'Weniger anzeigen' : 'Mehr anzeigen'; }); }
    if (t.classList.contains('offen')) return;
    knopf.hidden = t.scrollHeight <= t.clientHeight + 2;
  });
  addEventListener('resize', () => kuerzen(liste));
  const verdrahten = wurzel => {
    kuerzen(wurzel);
    wurzel.querySelectorAll('[data-details]').forEach(b => b.addEventListener('click', () => { const d = b.closest('.le-antwort').querySelector('.le-details'); d.hidden = !d.hidden; b.textContent = d.hidden ? 'Details' : 'Details ausblenden'; }));
    wurzel.querySelectorAll('[data-uebernehmen]').forEach(b => b.addEventListener('click', () => uebernehmen(b.dataset.prompt || '')));
    wurzel.querySelectorAll('[data-kopieren]').forEach(b => { const alt = b.innerHTML; b.addEventListener('click', e => { e.preventDefault(); navigator.clipboard.writeText(b.dataset.kopieren).then(() => { b.classList.add('ok'); b.innerHTML = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>'; setTimeout(() => { b.classList.remove('ok'); b.innerHTML = alt; }, 1500); }); }); });
    wurzel.querySelectorAll('[data-gross]').forEach(a => { if (a.tagName !== 'A' || !a.querySelector('img')) return; a.addEventListener('click', e => { e.preventDefault(); const d = $('bild-gross'); d.querySelector('img').src = a.href; d.showModal(); }); });
    wurzel.querySelectorAll('form[data-abbrechen]').forEach(f => f.addEventListener('submit', async e => { e.preventDefault(); const r = await fetch(f.action, {method: 'POST', body: new FormData(f), headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(x => x.json()).catch(() => null); if (r && r.csrf) csrfSetzen(r.csrf); if (r && r.meldung) meldung(r.meldung, false); }));
    wurzel.querySelectorAll('.le-laeuft[data-id]').forEach(l => pollen(l.dataset.id));
  };
  const uebernehmen = text => {
    if (!text || ta.disabled) return;
    if (ta.value.trim() !== '' && ta.value.trim() !== text.trim() && !confirm('Den vorhandenen Eingabetext ersetzen?')) return;
    ta.value = text; eingabe(); ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length);
  };
  const beispiele = document.querySelectorAll('[data-beispiel]');
  beispiele.forEach(b => b.addEventListener('click', () => uebernehmen(b.dataset.beispiel)));
  verdrahten(liste);
  const gewaehlt = seite.dataset.gewaehlt && document.getElementById('lauf-' + seite.dataset.gewaehlt);
  if (gewaehlt) { gewaehlt.scrollIntoView({block: 'center'}); gewaehlt.classList.add('markiert'); } else unten();
  neuester.hidden = nahUnten();
  // Beim Laden ganz unten bleiben, auch wenn sich Höhen noch ändern (Eingabefeld, Bilder, Schriften) – bis der Nutzer selbst hochscrollt
  let amEnde = !gewaehlt;
  verlauf.addEventListener('scroll', () => { amEnde = nahUnten(); }, {passive: true});
  if (window.ResizeObserver) { const ro = new ResizeObserver(() => { if (amEnde) unten(); }); ro.observe(verlauf); ro.observe(liste); }
  addEventListener('load', () => { if (amEnde) unten(); });
  requestAnimationFrame(() => { if (amEnde) unten(); });

  // ---- Ältere Aufträge nachladen, Leseposition halten ----
  const aeltere = $('ki-aeltere');
  if (aeltere) aeltere.addEventListener('click', async () => {
    const erster = liste.querySelector('.lauf-eintrag'); if (!erster) return;
    aeltere.disabled = true; aeltere.textContent = 'Lädt …';
    const r = await fetch('/ki/laeufe?vor=' + encodeURIComponent(erster.dataset.zeit), {cache: 'no-store'});
    const html = await r.text(), vorher = verlauf.scrollHeight;
    const box = document.createElement('div'); box.innerHTML = html; const neu = Array.from(box.children);
    neu.reverse().forEach(n => liste.prepend(n)); // Fragment ist älteste→neueste; vor dem bisher ersten einfügen
    verdrahten(liste); verlauf.scrollTop += verlauf.scrollHeight - vorher;
    if (r.headers.get('X-Weitere') === '1') { aeltere.disabled = false; aeltere.textContent = 'Ältere Aufträge laden'; } else aeltere.remove();
  });

  // ---- Eingabe: automatische Höhe, Strg/Cmd+Enter, Knopf nur mit Text ----
  const maxHoehe = () => Math.max(100, Math.floor(document.querySelector('.ki-links').clientHeight * (seite.classList.contains('ki-gross-feld') ? 0.7 : 0.35)));
  const eingabe = () => { ta.style.height = 'auto'; ta.style.height = Math.min(Math.max(100, ta.scrollHeight + 2), maxHoehe()) + 'px'; start.disabled = ta.disabled || ta.value.trim().length < 3 || sendet; };
  ta.addEventListener('input', eingabe); addEventListener('resize', eingabe); eingabe();
  ta.addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); if (!start.disabled) form.requestSubmit(); } });
  const gross = $('ki-gross'); if (gross) gross.addEventListener('click', () => { seite.classList.toggle('ki-gross-feld'); eingabe(); });
  const csrfSetzen = c => Object.entries(c).forEach(([n, v]) => document.querySelectorAll('input[name="' + n + '"]').forEach(i => { i.value = v; }));
  const meldung = (text, ok) => { fehler.hidden = !text; fehler.textContent = text || ''; fehler.classList.toggle('ok', !!ok); };

  // ---- Start per fetch: laufender Eintrag, Poller, dann echtes Ergebnis ----
  form.addEventListener('submit', async e => {
    e.preventDefault(); if (sendet || start.disabled) return;
    sendet = true; start.disabled = true; meldung('');
    const text = ta.value;
    try {
      const r = await fetch('/ki/starten', {method: 'POST', body: new FormData(form), headers: {'X-Requested-With': 'XMLHttpRequest'}});
      const d = await r.json(); if (d.csrf) csrfSetzen(d.csrf);
      if (!r.ok || !d.lauf) { meldung(d.meldung || 'Der Auftrag konnte nicht gestartet werden.', false); sendet = false; eingabe(); return; }
      const w = $('ki-willkommen'); if (w) w.remove();
      const warUnten = nahUnten(), jetzt = new Date(), name = (document.querySelector('.menue-wer summary') || {}).textContent || '';
      const el = document.createElement('article'); el.className = 'lauf-eintrag laeuft'; el.id = 'lauf-' + d.lauf; el.dataset.id = d.lauf; el.dataset.zeit = jetzt.toISOString();
      el.innerHTML = '<div class="le-auftrag"><div class="le-meta"><strong>' + esc(name.replace(/\s*▾\s*$/, '').trim()) + '</strong> · ' + esc(jetzt.toLocaleDateString('de-DE') + ' · ' + jetzt.toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'}) + ' Uhr') + '</div><div class="le-blase"><div class="le-text lang">' + esc(text.replace(/\n{3,}/g, '\n\n')) + '</div><button type="button" class="le-mehr" hidden>Mehr anzeigen</button></div></div>'
        + '<div class="le-antwort"><div class="le-meta ki"><strong>Skaldwerk KI</strong></div><div class="le-laeuft" data-id="' + esc(d.lauf) + '"><div>Ihr Auftrag wird bearbeitet …</div><div class="le-status-zeile"><span class="puls klein"></span><span class="le-seit">Wartet auf den Start</span><span class="le-aktion mut"></span></div></div></div>';
      liste.appendChild(el); kuerzen(el); if (warUnten) unten();
      ta.value = ''; eingabe(); $('ki-hinweis').textContent = 'Ein Auftrag wird gerade bearbeitet.';
      pollen(d.lauf);
    } catch (err) { meldung('Übertragung fehlgeschlagen – der Text bleibt erhalten.', false); sendet = false; eingabe(); }
  });

  const laufend = new Set();
  async function pollen(id) {
    if (laufend.has(id)) return; laufend.add(id); sendet = true; start.disabled = true;
    const el = document.getElementById('lauf-' + id);
    const tick = async () => {
      const s = await fetch('/ki/status/' + encodeURIComponent(id), {cache: 'no-store'}).then(x => x.ok ? x.json() : null).catch(() => null);
      if (!s) { setTimeout(tick, 5000); return; }
      if (s.ergebnis === null) {
        const seit = el && el.querySelector('.le-seit'), akt = el && el.querySelector('.le-aktion');
        if (seit) seit.textContent = s.gestartet ? 'Seit ' + s.dauer_s + ' Sekunden' : 'Wartet auf den Start';
        if (akt) akt.textContent = s.letzte_aktion && s.gestartet ? ' · ' + s.letzte_aktion : '';
        setTimeout(tick, 3000); return;
      }
      const warUnten = nahUnten();
      const html = await fetch('/ki/lauf/' + encodeURIComponent(id), {cache: 'no-store'}).then(x => x.text()).catch(() => '');
      if (html && el) { const box = document.createElement('div'); box.innerHTML = html; const neu = box.firstElementChild; el.replaceWith(neu); verdrahten(neu); } else if (el) { el.classList.remove('laeuft'); }
      if (warUnten) unten();
      laufend.delete(id); sendet = false;
      $('ki-hinweis').textContent = ''; eingabe();
      standLaden();
    };
    tick();
  }
  async function standLaden() {
    const s = await fetch('/ki/stand', {cache: 'no-store'}).then(x => x.json()).catch(() => null); if (!s) return;
    $('ki-stand-text').textContent = s.verbraucht + (s.limit ? ' / ' + s.limit : '');
    document.querySelectorAll('[data-stand]').forEach(d => { if (s[d.dataset.stand] != null) d.textContent = s[d.dataset.stand]; });
    const b = document.querySelector('.ki-balken span'); if (b && s.prozent != null) { b.style.width = s.prozent + '%'; b.className = s.prozent >= 90 ? 'rot' : (s.prozent >= 75 ? 'orange' : ''); }
    if (s.erschoepft) { $('ki-hinweis').textContent = 'Monatslimit erschöpft, Rücksetzung am Monatsersten.'; ta.disabled = true; eingabe(); }
  }
})();
