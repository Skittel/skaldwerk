<?= view('editor/kopf', ['seite' => 'vorschau']) ?>
<?php
/**
 * Vorschauseite (UI-Auftrag Phase 2, 20.12.2026, §5–§14): die gemeinsame Komponente vorschau.js in voller Größe –
 * ohne Seitenleiste, ohne KI-Eingabe; Startmodus „Flexibel“, eigener Speicher (Kontext „vorschau“).
 * ?ansicht=flexibel|desktop|tablet|mobil|vergleich und ?geraet=<key> überschreiben den gemerkten Zustand, ?pfad= die Startseite.
 */
?>
<main class="vorschau-neu" aria-label="Visueller Editor">
  <?php if ($vorschauUrl): ?>
    <div id="vorschau" class="vs"
      data-url="<?= esc($vorschauUrl, 'attr') ?>" data-pfad="<?= esc($pfad, 'attr') ?>" data-kennung="<?= esc($webseite['kennung'], 'attr') ?>"
      data-ansicht="<?= esc((string) $ansicht, 'attr') ?>" data-geraet="<?= esc((string) $geraet, 'attr') ?>"
      data-geraete="<?= esc(json_encode($geraete, JSON_UNESCAPED_UNICODE), 'attr') ?>" data-standard="<?= esc(json_encode($standard), 'attr') ?>"
      data-ki="<?= in_array('ki', $rechte, true) ? '1' : '0' ?>" data-haelt="<?= $haelt ? '1' : '0' ?>" data-ki-aktiv="<?= $kiAktiv ? '1' : '0' ?>"
      data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>" data-stufen="<?= esc(json_encode(array_map(static fn ($s) => ['wert' => $s, 'name' => $s === 'gruendlich' ? 'Gründlich' : 'Standard'], $stufen ?? []), JSON_UNESCAPED_UNICODE), 'attr') ?>"></div>
  <?php else: ?>
    <div class="sw-seite"><div class="sw-leer">Für diese Sitzung gibt es keine Vorschau-Adresse. Bitte melden Sie sich erneut an.</div></div>
  <?php endif; ?>
</main>
<style>body{overflow:hidden}</style>
<script src="/assets/vorschau.js?v=<?= filemtime(FCPATH . 'assets/vorschau.js') ?>"></script>
<script src="/assets/inspektor.js?v=<?= filemtime(FCPATH . 'assets/inspektor.js') ?>"></script>
<script>
(function () {
  var w = document.getElementById('vorschau'); if (!w || !window.swVorschau) return;
  var insp = null, darfKi = w.dataset.ki === '1' && !!window.swInspektor;
  window.swVorschauSeite = window.swVorschau(w, {
    // KI-Inspektor (UI-Auftrag Phase 3): Knopf nur mit Recht „ki“, Standard aus
    ki: darfKi ? function () { if (insp) insp.umschalten(); } : null,
    url: w.dataset.url, pfad: w.dataset.pfad, kontext: 'vorschau', kennung: w.dataset.kennung,
    geraete: JSON.parse(w.dataset.geraete), standard: JSON.parse(w.dataset.standard),
    modi: ['flexibel', 'desktop', 'tablet', 'mobil', 'vergleich'], startModus: 'flexibel',
    ansicht: w.dataset.ansicht || null, geraetKey: w.dataset.geraet || null,
    onSeite: function (pfad) { try { var u = new URL(location.href); if (pfad) u.searchParams.set('pfad', pfad); else u.searchParams.delete('pfad'); history.replaceState(null, '', u); } catch (e) {} }
  });
  if (darfKi) insp = window.swInspektor(window.swVorschauSeite, {darf: true, haelt: w.dataset.haelt === '1', kiAktiv: w.dataset.kiAktiv === '1', csrf: {name: w.dataset.csrfName, hash: w.dataset.csrfHash}, stufen: JSON.parse(w.dataset.stufen || '[]')});
  // Direkter Einstieg von der Startseite (K1 §3.6, §7.2): ?ki=1 startet nur die Elementauswahl, nie einen Auftrag
  if (/[?&]ki=1(&|$)/.test(location.search)) {
    try { var u = new URL(location.href); u.searchParams.delete('ki'); history.replaceState(null, '', u); } catch (e) {}
    if (insp && w.dataset.haelt === '1') insp.umschalten(true);
    else if (window.swMelden) window.swMelden(insp ? 'Zum Bearbeiten mit der KI müssen Sie zuerst die Bearbeitung übernehmen.' : 'Für die KI-Bearbeitung fehlt das Recht „ki“.', 'fehler');
  }
})();
</script>
</body>
</html>
