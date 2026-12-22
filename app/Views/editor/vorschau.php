<?= view('editor/kopf', ['seite' => ! empty($bearbeiten) ? 'visuell' : 'vorschau']) ?>
<?php
/**
 * Vorschauseite (UI-Auftrag Phase 2, 20.12.2026, §5–§14): die gemeinsame Komponente vorschau.js in voller Größe –
 * ohne Seitenleiste, ohne KI-Eingabe; Startmodus „Flexibel“, eigener Speicher (Kontext „vorschau“).
 * ?ansicht=flexibel|desktop|tablet|mobil|vergleich und ?geraet=<key> überschreiben den gemerkten Zustand, ?pfad= die Startseite.
 */
?>
<main class="vorschau-neu" aria-label="<?= ! empty($bearbeiten) ? 'Visueller Editor' : 'Vorschau' ?>">
  <?php if ($vorschauUrl): ?>
    <div id="vorschau" class="vs"
      data-url="<?= esc($vorschauUrl, 'attr') ?>" data-pfad="<?= esc($pfad, 'attr') ?>" data-kennung="<?= esc($webseite['kennung'], 'attr') ?>"
      data-ansicht="<?= esc((string) $ansicht, 'attr') ?>" data-geraet="<?= esc((string) $geraet, 'attr') ?>"
      data-geraete="<?= esc(json_encode($geraete, JSON_UNESCAPED_UNICODE), 'attr') ?>" data-standard="<?= esc(json_encode($standard), 'attr') ?>"
      data-ki="<?= ! empty($bearbeiten) && in_array('ki', $rechte, true) ? '1' : '0' ?>" data-direkt="<?= ! empty($bearbeiten) && in_array('bearbeiten', $rechte, true) ? '1' : '0' ?>" data-haelt="<?= $haelt ? '1' : '0' ?>" data-ki-aktiv="<?= $kiAktiv ? '1' : '0' ?>"
      data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>" data-stufen="<?= esc(json_encode(array_map(static fn ($s) => ['wert' => $s, 'name' => $s === 'gruendlich' ? 'Gründlich' : 'Standard'], $stufen ?? []), JSON_UNESCAPED_UNICODE), 'attr') ?>"></div>
  <?php else: ?>
    <div class="sw-seite"><div class="sw-leer">Für diese Sitzung gibt es keine Vorschau-Adresse. Bitte melden Sie sich erneut an.</div></div>
  <?php endif; ?>
</main>
<style>body{overflow:hidden}</style>
<script src="/assets/vorschau.js?v=<?= filemtime(FCPATH . 'assets/vorschau.js') ?>"></script>
<script src="/assets/galerie.js?v=<?= filemtime(FCPATH . 'assets/galerie.js') ?>"></script>
<script src="/assets/inspektor.js?v=<?= filemtime(FCPATH . 'assets/inspektor.js') ?>"></script>
<script>
(function () {
  var w = document.getElementById('vorschau'); if (!w || !window.swVorschau) return;
  var insp = null, darfKi = w.dataset.ki === '1', darfDirekt = w.dataset.direkt === '1', bearbeiten = (darfKi || darfDirekt) && !!window.swInspektor; // Reiter „Direkt“ (Phase B, 22.12.2026) braucht nur das Recht bearbeiten
  window.swVorschauSeite = window.swVorschau(w, {
    // Visueller Editor (Stefan, 22.12.2026): kein Knopf „Mit KI bearbeiten“ mehr – die Elementauswahl ist sofort aktiv (unten)
    url: w.dataset.url, pfad: w.dataset.pfad, kontext: 'vorschau', kennung: w.dataset.kennung,
    geraete: JSON.parse(w.dataset.geraete), standard: JSON.parse(w.dataset.standard),
    modi: ['flexibel', 'desktop', 'tablet', 'mobil', 'vergleich'], startModus: 'flexibel',
    ansicht: w.dataset.ansicht || null, geraetKey: w.dataset.geraet || null,
    onSeite: function (pfad) { try { var u = new URL(location.href); if (pfad) u.searchParams.set('pfad', pfad); else u.searchParams.delete('pfad'); history.replaceState(null, '', u); } catch (e) {} }
  });
  if (bearbeiten) insp = window.swInspektor(window.swVorschauSeite, {darf: darfKi, direkt: darfDirekt, haelt: w.dataset.haelt === '1', kiAktiv: w.dataset.kiAktiv === '1', csrf: {name: w.dataset.csrfName, hash: w.dataset.csrfHash}, stufen: JSON.parse(w.dataset.stufen || '[]')});
  // Stefan, 22.12.2026: Wer den Visuellen Editor öffnet, ist sofort im Bearbeitungsmodus (Elementauswahl an); die reine Vorschau (/vorschau) hat keinen Inspektor (data-ki=0)
  try { var u = new URL(location.href); if (u.searchParams.has('ki')) { u.searchParams.delete('ki'); history.replaceState(null, '', u); } } catch (e) {}
  if (insp) insp.umschalten(true);
})();
</script>
</body>
</html>
