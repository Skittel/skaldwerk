<?= view('editor/kopf', ['seite' => 'ki']) ?>
<?php
/**
 * KI-Assistent, eigenständige Seite (Stefan, 20.12.2026, Auftrag „Neugestaltung des KI-Assistenten“; seit dem
 * Editor-Umbau vom 20.12.2026 nutzt sie die Komponente editor/_ki_assistent, dieselbe wie im Editor): links die
 * Komponente mit Auftragsverlauf und Eingabe, rechts die Vorschau. Breite der linken Spalte ziehbar (Griff),
 * gemerkt in localStorage; Doppelklick stellt die Vorgabe wieder her.
 */
?>
<main class="ki-seite" id="ki-seite" data-gewaehlt="<?= esc($gewaehlt, 'attr') ?>">
  <?= view('editor/_ki_assistent', ['kompakt' => false, 'quelle' => 'assistent', 'gewaehlt' => $gewaehlt, 'laeufe' => $laeufe, 'weitere' => $weitere, 'stufen' => $stufen, 'limit' => $limit, 'vorgabe' => $vorgabe, 'referenzen' => $referenzen, 'maxBilder' => $maxBilder, 'kiStand' => $kiStand, 'haelt' => $haelt, 'kiAktiv' => $kiAktiv, 'rechte' => $rechte, 'sperre' => $sperre, 'webseite' => $webseite, 'arbeitsordner' => $arbeitsordner]) ?>

  <div class="griff ki-griff" id="ki-griff" title="Spaltenbreite ziehen · Doppelklick: Vorgabe" role="separator" aria-orientation="vertical"></div>

  <section class="ki-rechts" aria-label="Vorschau">
    <?php // Gemeinsame Vorschau-Komponente (UI-Auftrag Phase 2), Kontext „ki“ mit eigenem Speicher; „Assistent ausblenden“ als Zusatzknopf ?>
    <?php if ($vorschauUrl): ?>
      <div id="ki-vorschau" class="vs kompakt" data-url="<?= esc((string) ($vorschauUrl ?? ''), 'attr') ?>" data-kennung="<?= esc($webseite['kennung'], 'attr') ?>" data-geraete="<?= esc(json_encode(\App\Controllers\Editor\Vorschauseite::GERAETE, JSON_UNESCAPED_UNICODE), 'attr') ?>" data-standard="<?= esc(json_encode(\App\Controllers\Editor\Vorschauseite::STANDARD), 'attr') ?>"></div>
    <?php else: ?>
      <p class="mut" style="padding:1rem">Keine Vorschau verfügbar.</p>
    <?php endif; ?>
  </section>
</main>
<style>body{overflow:hidden}</style>
<script src="/assets/vorschau.js?v=<?= filemtime(FCPATH . 'assets/vorschau.js') ?>"></script>
<script src="/assets/spalten.js?v=<?= filemtime(FCPATH . 'assets/spalten.js') ?>"></script>
<script src="/assets/galerie.js?v=<?= filemtime(FCPATH . 'assets/galerie.js') ?>"></script>
<script src="/assets/ki.js?v=<?= filemtime(FCPATH . 'assets/ki.js') ?>"></script>
</body>
</html>
