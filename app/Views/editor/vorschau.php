<?= view('editor/kopf', ['seite' => 'vorschau']) ?>
<?php
/**
 * Vorschauseite (UI-Auftrag Phase 2, 20.12.2026, §5–§14): die gemeinsame Komponente vorschau.js in voller Größe –
 * ohne Seitenleiste, ohne KI-Eingabe; Startmodus „Flexibel“, eigener Speicher (Kontext „vorschau“).
 * ?ansicht=flexibel|desktop|tablet|mobil|vergleich und ?geraet=<key> überschreiben den gemerkten Zustand, ?pfad= die Startseite.
 */
?>
<main class="vorschau-neu" aria-label="Vorschau">
  <?php if ($vorschauUrl): ?>
    <div id="vorschau" class="vs"
      data-url="<?= esc($vorschauUrl, 'attr') ?>" data-pfad="<?= esc($pfad, 'attr') ?>" data-kennung="<?= esc($webseite['kennung'], 'attr') ?>"
      data-ansicht="<?= esc((string) $ansicht, 'attr') ?>" data-geraet="<?= esc((string) $geraet, 'attr') ?>"
      data-geraete="<?= esc(json_encode($geraete, JSON_UNESCAPED_UNICODE), 'attr') ?>" data-standard="<?= esc(json_encode($standard), 'attr') ?>"></div>
  <?php else: ?>
    <div class="sw-seite"><div class="sw-leer">Für diese Sitzung gibt es keine Vorschau-Adresse. Bitte melden Sie sich erneut an.</div></div>
  <?php endif; ?>
</main>
<style>body{overflow:hidden}</style>
<script src="/assets/vorschau.js?v=<?= filemtime(FCPATH . 'assets/vorschau.js') ?>"></script>
<script>
(function () {
  var w = document.getElementById('vorschau'); if (!w || !window.swVorschau) return;
  window.swVorschauSeite = window.swVorschau(w, {
    url: w.dataset.url, pfad: w.dataset.pfad, kontext: 'vorschau', kennung: w.dataset.kennung,
    geraete: JSON.parse(w.dataset.geraete), standard: JSON.parse(w.dataset.standard),
    modi: ['flexibel', 'desktop', 'tablet', 'mobil', 'vergleich'], startModus: 'flexibel',
    ansicht: w.dataset.ansicht || null, geraetKey: w.dataset.geraet || null,
    onSeite: function (pfad) { try { var u = new URL(location.href); if (pfad) u.searchParams.set('pfad', pfad); else u.searchParams.delete('pfad'); history.replaceState(null, '', u); } catch (e) {} }
  });
})();
</script>
</body>
</html>
