<?= view('editor/kopf', ['seite' => 'editor']) ?>
<?php
// Kein Texteditor (Stefan, 19.12.2026): Inhalte ändert die KI; wer mehr will, lädt alles herunter,
// bearbeitet außerhalb und lädt das ZIP wieder hoch. „bearbeiten“ gilt noch für KI-Bildänderung und Größenvarianten.
$schreiben = $haelt && ! $kiAktiv && in_array('bearbeiten', $rechte, true);
$hochladen = $haelt && ! $kiAktiv && in_array('hochladen', $rechte, true);
$baumZeichnen = static function (array $knoten, string $aktiv, int $tiefe = 0) use (&$baumZeichnen): void {
    foreach ($knoten as $k) {
        if ($k['typ'] === 'ordner') {
            $offen = $aktiv !== '' && str_starts_with($aktiv, $k['pfad'] . '/');
            echo '<details class="ordner"', $offen || $tiefe === 0 ? ' open' : '', '><summary><span class="sym">▸</span>', esc($k['name']), '</summary>';
            $baumZeichnen($k['kinder'], $aktiv, $tiefe + 1);
            echo '</details>';
        } else {
            echo '<a class="datei', $k['pfad'] === $aktiv ? ' aktiv' : '', '" href="/?datei=', rawurlencode($k['pfad']), '" title="', esc(\App\Libraries\Dateien::groesse((int) $k['bytes']), 'attr'), '">', esc($k['name']), '</a>';
        }
    }
};
?>
<div class="raum">
  <aside class="baum">
    <div class="baum-kopf">
      <strong>Dateien</strong>
      <a class="knopf klein still" href="/arbeitsstand.zip" title="Alle Dateien als ZIP herunterladen">ZIP ↓</a>
      <?php if ($hochladen): ?>
        <button type="button" class="knopf klein" data-dialog="hochladen">Hochladen</button>
        <button type="button" class="knopf klein" data-dialog="zip" title="Ganzen Arbeitsstand durch ein ZIP ersetzen">ZIP ↑</button>
      <?php endif; ?>
    </div>
    <nav class="baum-liste">
      <?php if ($baum === []): ?><p class="mut">Noch keine Dateien.</p><?php else: $baumZeichnen($baum, $datei); endif; ?>
    </nav>
  </aside>

  <main class="blatt">
    <?php if ($datei === ''): ?>
      <div class="leer">
        <h2>Wähle links eine Datei</h2>
        <p class="mut">Inhalte ändert die <a href="/ki">KI</a>. Für Handarbeit: alles als ZIP herunterladen, außerhalb bearbeiten und als ZIP wieder hochladen.</p>
      </div>
    <?php else: ?>
      <div class="blatt-kopf">
        <h2 class="pfad"><?= esc($datei) ?> <span class="mut"><?= esc(\App\Libraries\Dateien::groesse($bytes)) ?></span></h2>
        <div class="aktionen">
          <a class="knopf klein still" href="/datei/laden?pfad=<?= rawurlencode($datei) ?>&amp;download=1">Herunterladen</a>
          <?php if ($schreiben): ?>
            <button type="button" class="knopf klein" data-dialog="umbenennen" title="Umbenennen oder in einen anderen Ordner verschieben">Umbenennen / verschieben</button>
            <form method="post" action="/datei/loeschen" class="inline" onsubmit="return confirm('<?= esc($datei, 'js') ?> löschen? Der vorige Stand bleibt im Verlauf.')"><?= csrf_field() ?><input type="hidden" name="pfad" value="<?= esc($datei, 'attr') ?>"><button class="knopf klein warnung" type="submit">Löschen</button></form>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($art === 'text'): ?>
        <div class="editorform">
          <div class="code"><div class="zeilen" aria-hidden="true"></div><textarea spellcheck="false" wrap="off" readonly aria-label="Dateiinhalt (nur lesen)"><?= esc($inhalt) ?></textarea></div>
        </div>
      <?php elseif ($art === 'bild'): ?>
        <div class="bild"><img src="/datei/laden?pfad=<?= rawurlencode($datei) ?>" alt="<?= esc($datei, 'attr') ?>"></div>

        <div class="bild-werkzeuge">
          <?php if ($begleit): ?><p class="mut klein">KI-Bild · <?= esc($begleit['modell'] ?? '') ?><?= isset($begleit['prompt']) ? ' · „' . esc(mb_substr($begleit['prompt'], 0, 160)) . '“' : '' ?><?= isset($begleit['anweisung']) ? ' · Anweisung „' . esc(mb_substr($begleit['anweisung'], 0, 160)) . '“' : '' ?></p><?php endif; ?>
          <?php if ($haelt && ! $kiAktiv && in_array('ki', $rechte, true)): ?>
          <form method="post" action="/bilder/bearbeiten" class="zeile-form"><?= csrf_field() ?><input type="hidden" name="pfad" value="<?= esc($datei, 'attr') ?>">
            <input name="anweisung" placeholder="Mit KI ändern: z. B. „Himmel blauer“, „Person entfernen“" required minlength="3">
            <label class="zeile"><input type="checkbox" name="ersetzen" value="1"> ersetzen</label>
            <button class="knopf klein" type="submit">Bearbeiten</button>
          </form>
          <?php endif; ?>
          <?php if ($schreiben): ?>
          <form method="post" action="/bilder/ableiten" class="zeile-form"><?= csrf_field() ?><input type="hidden" name="pfad" value="<?= esc($datei, 'attr') ?>">
            <label>Breite <input name="breite" type="number" min="16" max="4096" step="1" value="960" size="5"></label>
            <label>als <select name="endung"><option>webp</option><option>jpg</option><option>png</option></select></label>
            <button class="knopf klein" type="submit">Größenvariante anlegen</button>
          </form>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="leer"><p class="mut">Diese Datei lässt sich hier nicht anzeigen. Du kannst sie herunterladen oder ersetzen, indem du eine gleichnamige Datei hochlädst.</p></div>
      <?php endif; ?>
    <?php endif; ?>
  </main>
</div>

<?php if ($hochladen): ?>
<dialog id="dialog-hochladen">
  <form method="post" action="/datei/hochladen" enctype="multipart/form-data"><?= csrf_field() ?>
    <h3>Dateien hochladen</h3>
    <label>In Ordner <input name="ordner" value="<?= esc($datei !== '' && str_contains($datei, '/') ? dirname($datei) : '', 'attr') ?>" placeholder="leer = Wurzel"></label>
    <label>Dateien <input type="file" name="dateien[]" multiple required></label>
    <p class="mut">Gleichnamige Dateien werden ersetzt. Keine Skripte für den Server (php, cgi …).</p>
    <menu><button type="button" class="knopf still" value="cancel" data-schliessen>Abbrechen</button><button class="knopf primaer">Hochladen</button></menu>
  </form>
</dialog>
<?php if ($datei !== '' && $schreiben): ?>
<dialog id="dialog-umbenennen">
  <form method="post" action="/datei/umbenennen"><?= csrf_field() ?><input type="hidden" name="von" value="<?= esc($datei, 'attr') ?>">
    <h3>Umbenennen / verschieben</h3>
    <label>Neuer Pfad <input name="nach" value="<?= esc($datei, 'attr') ?>" required pattern="[^\\]+" autocomplete="off" spellcheck="false"></label>
    <p class="mut">Ein anderer Ordner im Pfad verschiebt die Datei dorthin (Ordner werden angelegt). Verweise im HTML oder CSS auf den alten Pfad musst du danach anpassen – oder die KI darum bitten.</p>
    <menu><button type="button" class="knopf still" value="cancel" data-schliessen>Abbrechen</button><button class="knopf primaer">Übernehmen</button></menu>
  </form>
</dialog>
<?php endif; ?>
<dialog id="dialog-zip">
  <form method="post" action="/arbeitsstand/ersetzen" enctype="multipart/form-data" onsubmit="return confirm('Alle Dateien durch den Inhalt des ZIP ersetzen? Der jetzige Stand bleibt im Verlauf.')"><?= csrf_field() ?>
    <h3>Arbeitsstand aus ZIP ersetzen</h3>
    <label>ZIP-Datei <input type="file" name="zip" accept=".zip,application/zip" required></label>
    <p class="mut">Ersetzt <strong>alle</strong> Dateien durch den Inhalt des ZIP – so, wie „ZIP ↓“ sie geliefert hat. Ordner im ZIP bleiben Ordner; Serverskripte werden abgelehnt.</p>
    <menu><button type="button" class="knopf still" value="cancel" data-schliessen>Abbrechen</button><button class="knopf primaer">Ersetzen</button></menu>
  </form>
</dialog>
<?php endif; ?>
<script src="/assets/editor.js?v=<?= esc(SKALDWERK_VERSION) ?>"></script>
</body>
</html>
