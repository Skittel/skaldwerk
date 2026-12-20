<?= view('editor/kopf', ['seite' => 'ki']) ?>
<?php
/**
 * KI-Assistent, eigenständige Seite (Stefan, 20.12.2026, Auftrag „Neugestaltung des KI-Assistenten“; seit dem
 * Editor-Umbau vom 20.12.2026 nutzt sie die Komponente editor/_ki_assistent, dieselbe wie im Editor): links die
 * Komponente mit Auftragsverlauf und Eingabe, rechts die Vorschau. Breite der linken Spalte ziehbar (Griff),
 * gemerkt in localStorage; Doppelklick stellt die Vorgabe wieder her.
 */
$ikon = static fn (string $n): string => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
    'neu'    => '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/>',
    'tab'    => '<path d="M7 17 17 7"/><path d="M8 7h9v9"/>',
    'breit'  => '<path d="M15 3h6v6"/><path d="M9 21H3v-6"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/>',
    'schmal' => '<path d="M4 14h6v6"/><path d="M20 10h-6V4"/><path d="M14 10l7-7"/><path d="M3 21l7-7"/>',
][$n] . '</svg>';
?>
<main class="ki-seite" id="ki-seite" data-gewaehlt="<?= esc($gewaehlt, 'attr') ?>">
  <?= view('editor/_ki_assistent', ['kompakt' => false, 'quelle' => 'assistent', 'gewaehlt' => $gewaehlt, 'laeufe' => $laeufe, 'weitere' => $weitere, 'stufen' => $stufen, 'limit' => $limit, 'vorgabe' => $vorgabe, 'referenzen' => $referenzen, 'maxBilder' => $maxBilder, 'kiStand' => $kiStand, 'haelt' => $haelt, 'kiAktiv' => $kiAktiv, 'rechte' => $rechte, 'sperre' => $sperre, 'webseite' => $webseite, 'arbeitsordner' => $arbeitsordner]) ?>

  <div class="griff ki-griff" id="ki-griff" title="Spaltenbreite ziehen · Doppelklick: Vorgabe" role="separator" aria-orientation="vertical"></div>

  <section class="ki-rechts" aria-label="Vorschau">
    <div class="ki-werkzeuge">
      <nav class="umschalter klein" aria-label="Ansicht" data-umschalter="#ki-geraet">
        <?php foreach ($ansichten as $k => [$b, $h, $name]): ?><button type="button" data-b="<?= $b ?>" data-h="<?= $h ?>" data-ansicht="<?= $k ?>" class="<?= $k === 'desktop' ? 'aktiv' : '' ?>" data-tipp="<?= esc($name) ?> · <?= $b ?> × <?= $h ?>"><?= esc($name) ?></button><?php endforeach; ?>
      </nav>
      <span class="mut klein rahmen-zeit" id="zeit-ki"></span>
      <div class="ki-werkzeuge-rechts">
        <button type="button" class="ikon" id="ki-neu-laden" data-tipp="Vorschau aktualisieren" aria-label="Vorschau aktualisieren"><?= $ikon('neu') ?></button>
        <a class="ikon" data-gross="/vorschau?ansicht={a}" href="/vorschau?ansicht=desktop" target="skaldwerk-vorschau" data-tipp="Vorschau in neuem Tab öffnen" aria-label="In neuem Tab öffnen"><?= $ikon('tab') ?></a>
        <button type="button" class="ikon" id="ki-breit" data-tipp="Vorschau vergrößern (Assistent ausblenden)" aria-label="Vorschau vergrößern"><span class="an"><?= $ikon('breit') ?></span><span class="aus" hidden><?= $ikon('schmal') ?></span></button>
      </div>
    </div>
    <div class="ki-rahmen rahmen-platz">
      <?php if ($vorschauUrl): ?>
        <div class="geraet-auto" id="ki-geraet" style="--b:1280px;--h:800px"><iframe id="ki-iframe" src="<?= esc($vorschauUrl, 'attr') ?>" width="1280" height="800" title="Vorschau des Arbeitsstands" data-zeit="zeit-ki"></iframe></div>
      <?php else: ?>
        <p class="mut" style="padding:1rem">Keine Vorschau verfügbar.</p>
      <?php endif; ?>
    </div>
  </section>
</main>
<style>body{overflow:hidden}</style>
<script src="/assets/rahmen.js?v=<?= filemtime(FCPATH . 'assets/rahmen.js') ?>"></script>
<script src="/assets/spalten.js?v=<?= filemtime(FCPATH . 'assets/spalten.js') ?>"></script>
<script src="/assets/galerie.js?v=<?= filemtime(FCPATH . 'assets/galerie.js') ?>"></script>
<script src="/assets/ki.js?v=<?= filemtime(FCPATH . 'assets/ki.js') ?>"></script>
</body>
</html>
