<?= view('editor/kopf', ['seite' => 'editor']) ?>
<?php
// Editor für alle Textdateien mit Speichern-Knopf und Syntaxhervorhebung (Stefan, 20.12.2026; die Nur-lesen-Fassung
// vom 19.12. ist damit Geschichte). Daneben: Hochladen, neue Datei, umbenennen/verschieben (auch mit der Maus), löschen, ZIP.
$schreiben = $haelt && ! $kiAktiv && in_array('bearbeiten', $rechte, true);
$hochladen = $haelt && ! $kiAktiv && in_array('hochladen', $rechte, true);
// Verschieben mit der Maus (Stefan, 20.12.2026): Dateien und Ordner sind ziehbar, Ordner und die Wurzel nehmen sie an
$zieh = $schreiben ? ' draggable="true"' : '';
// Kleine Strich-Icons (Stefan, 20.12.2026: Leiste und Dateiaktionen als Icons)
$ikon = static fn (string $name): string => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
    'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
    'upload'   => '<path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M5 21h14"/>',
    'loeschen' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m6 6 1 14h10l1-14"/><path d="M10 11v6M14 11v6"/>',
    'neu'      => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/><path d="M12 12v6M9 15h6"/>',
    'zip-ab'   => '<rect x="3" y="3" width="18" height="4" rx="1"/><path d="M5 7v13h14V7"/><path d="M12 10v6"/><path d="m9.5 13.5 2.5 2.5 2.5-2.5"/>',
    'zip-auf'  => '<rect x="3" y="3" width="18" height="4" rx="1"/><path d="M5 7v13h14V7"/><path d="M12 16v-6"/><path d="m9.5 12.5 2.5-2.5 2.5 2.5"/>',
    'stift'    => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
][$name] . '</svg>';
$baumZeichnen = static function (array $knoten, string $aktiv, int $tiefe = 0) use (&$baumZeichnen, $zieh, $schreiben, $ikon): void {
    foreach ($knoten as $k) {
        if ($k['typ'] === 'ordner') {
            $offen = $aktiv !== '' && str_starts_with($aktiv, $k['pfad'] . '/');
            echo '<details class="ordner"', $offen || $tiefe === 0 ? ' open' : '', ' data-pfad="', esc($k['pfad'], 'attr'), '"><summary', $zieh, ' data-pfad="', esc($k['pfad'], 'attr'), '"', $schreiben ? ' data-ziel="' . esc($k['pfad'], 'attr') . '"' : '', '><span class="sym">▸</span>', esc($k['name']), '</summary>';
            $baumZeichnen($k['kinder'], $aktiv, $tiefe + 1);
            echo '</details>';
        } else {
            // Beim Überfahren erscheinen rechts Herunterladen und Löschen (Stefan, 20.12.2026)
            echo '<div class="datei-zeile', $k['pfad'] === $aktiv ? ' aktiv' : '', '"><a class="datei', $k['pfad'] === $aktiv ? ' aktiv' : '', '"', $zieh, ' data-pfad="', esc($k['pfad'], 'attr'), '" href="/dateien?datei=', rawurlencode($k['pfad']), '" title="', esc(\App\Libraries\Dateien::groesse((int) $k['bytes']), 'attr'), '">', esc($k['name']), '</a>',
                '<span class="datei-aktionen"><a class="ikon" href="/datei/laden?pfad=', rawurlencode($k['pfad']), '&amp;download=1" title="', esc($k['name'], 'attr'), ' herunterladen" aria-label="Herunterladen">', $ikon('download'), '</a>',
                $schreiben ? '<button type="button" class="ikon" data-umbenennen title="' . esc($k['name'], 'attr') . ' umbenennen" aria-label="Umbenennen">' . $ikon('stift') . '</button>' : '',
                $schreiben ? '<button type="button" class="ikon warnung" data-loeschen="' . esc($k['pfad'], 'attr') . '" title="' . esc($k['name'], 'attr') . ' löschen" aria-label="Löschen">' . $ikon('loeschen') . '</button>' : '',
                '</span></div>';
        }
    }
};
?>
<?php $mitSeite = $datei !== '' && $art === 'text' && $vorschauUrl; // rechte Spalte Vorschau + KI (Stefan, 20.12.2026) ?>
<div class="raum<?= $mitSeite ? ' mit-seite' : '' ?>" id="raum">
<script>(function(r){try{var a=sessionStorage.getItem('sw-b1'),b=sessionStorage.getItem('sw-b2');if(a)r.style.setProperty('--b1',a);if(b)r.style.setProperty('--b2',b);}catch(e){}})(document.getElementById('raum'));</script>
  <aside class="baum">
    <div class="baum-kopf">
      <strong>Dateien</strong>
      <?php // Leiste nur mit Icons (Stefan, 20.12.2026); „Grafik mit KI“ entfällt, Herunterladen/Löschen stehen an der Datei ?>
      <?php if ($schreiben): ?>
        <button type="button" class="knopf klein ikon-knopf" data-dialog="neu" title="Neue leere Textdatei anlegen" aria-label="Neue Datei"><?= $ikon('neu') ?></button>
      <?php endif; ?>
      <?php if ($hochladen): ?>
        <button type="button" class="knopf klein ikon-knopf" data-dialog="hochladen" title="Dateien hochladen" aria-label="Hochladen"><?= $ikon('upload') ?></button>
      <?php endif; ?>
      <a class="knopf klein ikon-knopf" href="/arbeitsstand.zip" title="Alle Dateien als ZIP herunterladen" aria-label="ZIP herunterladen"><?= $ikon('zip-ab') ?></a>
      <?php if ($hochladen): ?>
        <button type="button" class="knopf klein ikon-knopf" data-dialog="zip" title="Ganzen Arbeitsstand durch ein ZIP ersetzen" aria-label="ZIP hochladen"><?= $ikon('zip-auf') ?></button>
      <?php endif; ?>
    </div>
    <nav class="baum-liste"<?= $schreiben ? ' data-ziel=""' : '' ?>>
      <?php if ($baum === []): ?><p class="mut">Noch keine Dateien.</p><?php else: $baumZeichnen($baum, $datei); endif; ?>
    </nav>
    <?php if ($schreiben && $baum !== []): ?><div class="baum-fuss">Doppelklick auf einen Namen benennt um. Ziehen verschiebt in einen Ordner, auf die Liste ziehen legt in die Wurzel. Dateien vom Rechner hierher ziehen lädt sie hoch.</div><?php endif; ?>
    <?php if ($schreiben): ?><form method="post" action="/datei/loeschen" id="form-loeschen" hidden><?= csrf_field() ?><input type="hidden" name="pfad"></form><?php endif; ?>
    <?php if ($schreiben): ?><form method="post" action="/datei/umbenennen" id="form-verschieben" hidden><?= csrf_field() ?><input type="hidden" name="von"><input type="hidden" name="nach"></form><?php endif; ?>
  </aside>
  <div class="griff" data-griff="1" title="Spaltenbreite ziehen"></div>

  <main class="blatt">
    <?php if ($datei === ''): ?>
      <div class="leer">
        <h2>Wähle links eine Datei</h2>
        <p class="mut">Inhalte ändert die <a href="/ki">KI</a>. Für Handarbeit: alles als ZIP herunterladen, außerhalb bearbeiten und als ZIP wieder hochladen.</p>
      </div>
    <?php else: ?>
      <div class="blatt-kopf">
        <h2 class="pfad"><?= esc($datei) ?> <span class="mut"><?= esc(\App\Libraries\Dateien::groesse($bytes)) ?></span></h2>
        <?php if ($mitSeite): ?><button type="button" class="knopf klein ms-auto" id="seite-knopf" title="Rechte Spalte mit Vorschau und KI ein- oder ausblenden">Vorschau &amp; KI ⟩</button><?php endif; ?>
      </div>
      <?php if ($art === 'text'): ?>
        <?php
        // Sprache für die Hervorhebung nach Endung (Stefan, 20.12.2026: „besonders für html“)
        $sprache = ['html' => 'xml', 'htm' => 'xml', 'xml' => 'xml', 'svg' => 'xml', 'rss' => 'xml', 'atom' => 'xml', 'webmanifest' => 'json', 'css' => 'css', 'js' => 'javascript', 'mjs' => 'javascript', 'json' => 'json', 'map' => 'json', 'md' => 'markdown', 'yml' => 'yaml', 'yaml' => 'yaml', 'toml' => 'ini', 'ini' => 'ini', 'htaccess' => 'apache'][\App\Libraries\Dateien::endung($datei)] ?? 'plaintext';
        ?>
        <form method="post" action="/datei/speichern" class="editorform" id="editorform" data-sprache="<?= $sprache ?>"><?= csrf_field() ?><input type="hidden" name="pfad" value="<?= esc($datei, 'attr') ?>">
          <div class="code"><div class="zeilen" aria-hidden="true"></div>
            <div class="flaeche"><pre class="hl" aria-hidden="true"><code class="language-<?= $sprache ?>"></code></pre><textarea name="inhalt" spellcheck="false" wrap="off" autocomplete="off" autocapitalize="off" aria-label="Dateiinhalt"<?= $schreiben ? '' : ' readonly' ?>><?= esc($inhalt) ?></textarea></div>
          </div>
          <div class="editor-fuss">
            <?php if ($schreiben): ?>
              <button class="knopf primaer" type="submit" id="speichern">Speichern</button><span class="mut klein" id="editor-zustand">Strg+S speichert.</span>
            <?php else: ?>
              <span class="mut klein"><?= $haelt ? ($kiAktiv ? 'Ein KI-Lauf läuft – solange nur lesen.' : 'Zum Bearbeiten fehlt das Recht „bearbeiten“.') : 'Zum Bearbeiten bitte zuerst „' . (($sperre['art'] ?? 'frei') === 'frei' ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen') . '“ auswählen.' ?></span>
            <?php endif; ?>
          </div>
        </form>
        <link rel="stylesheet" href="/assets/hljs/github.min.css"><script src="/assets/hljs/highlight.min.js"></script>
      <?php elseif ($art === 'bild'): // Bildansicht (Stefan, 20.12.2026): gemeinsame Vorschau wie in der Bilderverwaltung; KI-Bearbeitung und Größenvarianten dort
          [$mB, $mH] = $masse ?? [null, null];
          $zIkon = static fn (string $d): string => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>'; ?>
        <div class="bild-ansicht" id="bild-ansicht">
          <div class="ki-werkzeuge bl-werkzeuge">
            <span class="bl-vorschau-name" title="<?= esc('/' . $datei, 'attr') ?>">/<?= esc($datei) ?></span>
            <div class="ki-werkzeuge-rechts">
              <button type="button" class="ikon" data-zoom="aus" data-tipp="Bild verkleinern" aria-label="Bild verkleinern"><?= $zIkon('<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/>') ?></button>
              <button type="button" class="bl-zoom-wert" data-zoom-wert data-tipp="Bild in Originalgröße anzeigen">100 %</button>
              <button type="button" class="ikon" data-zoom="ein" data-tipp="Bild vergrößern" aria-label="Bild vergrößern"><?= $zIkon('<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/><path d="M11 8v6"/>') ?></button>
              <button type="button" class="ikon" data-zoom="original" data-tipp="Bild in Originalgröße anzeigen" aria-label="Originalgröße"><?= $zIkon('<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 12h8"/><path d="M12 8v8"/>') ?></button>
              <button type="button" class="ikon" data-zoom="einpassen" data-tipp="Bild auf die verfügbare Fläche vergrößern oder verkleinern" aria-label="Einpassen"><?= $zIkon('<path d="M15 3h6v6"/><path d="M9 21H3v-6"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/>') ?></button>
              <button type="button" class="ikon" data-kopieren="/<?= esc($datei, 'attr') ?>" data-tipp="Dateipfad kopieren" aria-label="Dateipfad kopieren"><?= $zIkon('<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>') ?></button>
              <a class="ikon" href="/datei/laden?pfad=<?= rawurlencode($datei) ?>&amp;download=1" data-tipp="Bild herunterladen" aria-label="Bild herunterladen"><?= $zIkon('<path d="M12 4v12"/><path d="m6 10 6 6 6-6"/><path d="M4 20h16"/>') ?></a>
              <a class="knopf klein" href="/bilder?bild=<?= rawurlencode($datei) ?>" data-tipp="Mit KI bearbeiten, Größe und Format ändern, umbenennen">In Bilderverwaltung öffnen</a>
              <?php if (in_array('ki', $rechte, true)): ?><a class="knopf klein primaer" href="/ki?bilder=<?= rawurlencode($datei) ?>" data-tipp="Dieses Bild dem nächsten KI-Auftrag beigeben"><?= $zIkon('<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/>') ?> Auf Website verwenden</a><?php endif; ?>
            </div>
          </div>
          <div class="bl-buehne" id="bild-buehne"><div class="bl-leinwand"><img id="bild-vorschau" class="<?= in_array(strtolower(pathinfo($datei, PATHINFO_EXTENSION)), ['png', 'webp', 'gif', 'svg', 'avif'], true) ? 'schach' : '' ?>" src="/datei/laden?pfad=<?= rawurlencode($datei) ?>" alt="<?= esc($datei, 'attr') ?>" draggable="false" data-breite="<?= (int) $mB ?>" data-hoehe="<?= (int) $mH ?>"></div></div>
          <div class="bild-werkzeuge bild-zeile">
            <span><?= esc(basename($datei)) ?></span>
            <?php if ($mB): ?><span class="mut"><?= (int) $mB ?> × <?= (int) $mH ?> px</span><?php endif; ?>
            <span class="mut"><?= esc(\App\Libraries\Dateien::groesse((int) $bytes)) ?></span>
            <span class="mut"><?= esc(strtoupper(pathinfo($datei, PATHINFO_EXTENSION))) ?></span>
            <?php if ($begleit): ?><span class="mut">KI-Bild<?= isset($begleit['modell']) ? ' · ' . esc($begleit['modell']) : '' ?><?= isset($begleit['prompt']) ? ' · „' . esc(mb_substr($begleit['prompt'], 0, 120)) . '“' : '' ?><?= isset($begleit['anweisung']) ? ' · Anweisung „' . esc(mb_substr($begleit['anweisung'], 0, 120)) . '“' : '' ?></span><?php endif; ?>
          </div>
        </div>
      <?php else: ?>
        <div class="leer"><p class="mut">Diese Datei lässt sich hier nicht anzeigen. Du kannst sie herunterladen oder ersetzen, indem du eine gleichnamige Datei hochlädst.</p></div>
      <?php endif; ?>
    <?php endif; ?>
  </main>
  <?php if ($mitSeite): ?><div class="griff" data-griff="2" title="Spaltenbreite ziehen"></div><?php endif; ?>
  <?php if ($mitSeite):
      $vorschauPfad = in_array(strtolower(pathinfo($datei, PATHINFO_EXTENSION)), ['html', 'htm'], true) ? $datei : '';
      $ansichten = \App\Controllers\Editor\Vorschauseite::ANSICHTEN; ?>
  <aside class="seite" id="seite">
    <div class="seite-leiste">
      <nav class="umschalter klein" aria-label="Ansicht" data-umschalter="#seite-geraet">
        <?php foreach ($ansichten as $k => [$b, $h, $name]): ?><button type="button" data-b="<?= $b ?>" data-h="<?= $h ?>" data-ansicht="<?= $k ?>" class="<?= $k === 'desktop' ? 'aktiv' : '' ?>"><?= esc($name) ?></button><?php endforeach; ?>
      </nav>
      <span class="mut klein rahmen-zeit" id="zeit-seite"></span>
      <a class="knopf klein still" data-gross="/vorschau?ansicht={a}<?= $vorschauPfad !== '' ? '&amp;pfad=' . rawurlencode($vorschauPfad) : '' ?>" href="/vorschau?ansicht=desktop<?= $vorschauPfad !== '' ? '&amp;pfad=' . rawurlencode($vorschauPfad) : '' ?>" title="Große Vorschau in neuem Tab, in der gewählten Ansicht" target="skaldwerk-vorschau">↗</a>
    </div>
    <div class="seite-vorschau rahmen-platz">
      <div class="geraet-auto" id="seite-geraet" style="--b:1280px;--h:800px"><iframe id="seite-rahmen" src="<?= esc($vorschauUrl . $vorschauPfad, 'attr') ?>" width="1280" height="800" title="Vorschau" data-zeit="zeit-seite"></iframe></div>
    </div>
    <?php if (in_array('ki', $rechte, true)): ?>
    <div class="seite-ki">
      <form method="post" action="/ki/starten" class="ki-datei" id="ki-datei"><?= csrf_field() ?><input type="hidden" name="stufe" value="standard"><input type="hidden" name="quelle" value="editor">
        <textarea name="prompt" rows="3" required minlength="3" aria-label="Auftrag an die KI zu dieser Datei"<?= $haelt && ! $kiAktiv ? '' : ' disabled' ?>>In der Datei /<?= esc($datei) ?>: </textarea>
        <button class="knopf primaer" type="submit"<?= $haelt && ! $kiAktiv ? '' : ' disabled' ?>>KI starten</button>
      </form>
      <div class="ki-stand" id="ki-stand" hidden></div>
      <?php if ($kiAktiv): ?><p class="mut klein">Ein KI-Lauf arbeitet gerade – <a href="/ki">zur KI-Seite</a>.</p><?php elseif (! $haelt): ?><p class="mut klein">Zum Starten bitte zuerst „<?= ($sperre['art'] ?? 'frei') === 'frei' ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen' ?>“ auswählen.</p><?php endif; ?>
    </div>
    <?php endif; ?>
  </aside>
  <?php endif; ?>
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
<?php if ($schreiben): ?>
<dialog id="dialog-neu">
  <form method="post" action="/datei/anlegen"><?= csrf_field() ?>
    <h3>Neue leere Datei</h3>
    <label>Pfad <input name="pfad" placeholder="z. B. impressum.html oder css/extra.css" required autocomplete="off" spellcheck="false"></label>
    <p class="mut">Legt eine leere Textdatei an (html, css, js, json, txt, md, xml, svg …) und öffnet sie im Editor. Ordner im Pfad werden angelegt.</p>
    <menu><button type="button" class="knopf still" value="cancel" data-schliessen>Abbrechen</button><button class="knopf primaer">Anlegen</button></menu>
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
<script src="/assets/editor.js?v=<?= filemtime(FCPATH . 'assets/editor.js') ?>"></script>
<script src="/assets/rahmen.js?v=<?= filemtime(FCPATH . 'assets/rahmen.js') ?>"></script>
<?php if ($art === 'bild'): ?><script src="/assets/bildzoom.js?v=<?= filemtime(FCPATH . 'assets/bildzoom.js') ?>"></script>
<script>window.swBildZoom(document.getElementById('bild-buehne'), document.getElementById('bild-vorschau'), document.getElementById('bild-ansicht'), {speicher: 'sw-bl-zoom'});
document.querySelectorAll('#bild-ansicht [data-kopieren]').forEach(function (k) { k.addEventListener('click', function () { navigator.clipboard.writeText(k.dataset.kopieren).then(function () { k.classList.add('ok'); setTimeout(function () { k.classList.remove('ok'); }, 1200); }); }); });</script><?php endif; ?>
</body>
</html>
