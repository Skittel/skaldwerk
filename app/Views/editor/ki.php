<?= view('editor/kopf', ['seite' => 'ki']) ?>
<?php
/**
 * KI-Assistent (Stefan, 20.12.2026, Auftrag „Neugestaltung des KI-Assistenten“): links schmale Spalte mit
 * Kopf (Verbrauch), chronologischem Auftragsverlauf und Eingabe unten; rechts die Vorschau so groß wie möglich.
 * Breite der linken Spalte ziehbar (Griff), gemerkt in localStorage; Doppelklick stellt die Vorgabe wieder her.
 */
$darfKi   = $haelt && ! $kiAktiv && in_array('ki', $rechte, true);
$stand    = \App\Controllers\Editor\Ki::standDaten($webseite);
$aktiver  = null;
foreach ($laeufe as $l) { if (in_array($l['status'], ['wartet', 'laeuft'], true)) { $aktiver = $l; } }
$sparkles = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 14c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/><path d="M5 16c.2 1.2.9 1.9 2 2-1.1.2-1.8.9-2 2-.2-1.1-.9-1.8-2-2 1.1-.2 1.8-.9 2-2Z"/></svg>';
$ikon = static fn (string $n): string => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
    'neu'      => '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/>',
    'tab'      => '<path d="M7 17 17 7"/><path d="M8 7h9v9"/>',
    'breit'    => '<path d="M15 3h6v6"/><path d="M9 21H3v-6"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/>',
    'schmal'   => '<path d="M4 14h6v6"/><path d="M20 10h-6V4"/><path d="M14 10l7-7"/><path d="M3 21l7-7"/>',
    'gross'    => '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
    'web'      => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18Z"/>',
    'kontakt'  => '<path d="M4 4h16v16H4z"/><path d="m4 7 8 6 8-6"/>',
    'layout'   => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/>',
    'text'     => '<path d="M4 7V4h16v3"/><path d="M9 20h6"/><path d="M12 4v16"/>',
][$n] . '</svg>';
?>
<main class="ki-seite" id="ki-seite" data-weitere="<?= $weitere ? '1' : '0' ?>" data-gewaehlt="<?= esc($gewaehlt, 'attr') ?>">
  <section class="ki-links" aria-label="KI-Assistent">
    <header class="ki-kopf">
      <div class="ki-kopf-zeile">
        <h2><?= $sparkles ?> KI-Assistent</h2>
      </div>
    </header>

    <div class="ki-verlauf" id="ki-verlauf" tabindex="0">
      <?php if ($weitere): ?><button type="button" class="ki-aeltere" id="ki-aeltere">Ältere Aufträge laden</button><?php endif; ?>
      <?php if ($laeufe === []): ?>
        <div class="ki-willkommen" id="ki-willkommen">
          <h3>Willkommen beim KI-Assistenten</h3>
          <p>Beschreiben Sie in eigenen Worten, wie Ihre Website aussehen oder was geändert werden soll. Sie benötigen keine Programmierkenntnisse.</p>
          <p class="mut">Probieren Sie beispielsweise:</p>
          <div class="ki-beispiele">
            <button type="button" data-beispiel="Erstellen Sie eine moderne Website für einen IT-Dienstleister."><?= $ikon('web') ?> Erstellen Sie eine moderne Website für einen IT-Dienstleister.</button>
            <button type="button" data-beispiel="Ergänzen Sie eine Kontaktseite mit unseren Öffnungszeiten."><?= $ikon('kontakt') ?> Ergänzen Sie eine Kontaktseite mit unseren Öffnungszeiten.</button>
            <button type="button" data-beispiel="Gestalten Sie die Startseite moderner und übersichtlicher."><?= $ikon('layout') ?> Gestalten Sie die Startseite moderner und übersichtlicher.</button>
            <button type="button" data-beispiel="Überarbeiten Sie alle Texte in einem professionellen Schreibstil."><?= $ikon('text') ?> Überarbeiten Sie alle Texte in einem professionellen Schreibstil.</button>
          </div>
        </div>
      <?php endif; ?>
      <div id="ki-liste">
        <?php foreach ($laeufe as $l): ?><?= view('editor/_ki_lauf', ['l' => $l, 'webseite' => $webseite, 'rechte' => $rechte, 'arbeitsordner' => $arbeitsordner]) ?><?php endforeach; ?>
      </div>
    </div>
    <button type="button" class="ki-neuester" id="ki-neuester" hidden>↓ Zum neuesten Auftrag</button>

    <div class="ki-eingabe">
      <form method="post" action="/ki/starten" id="ki-form" class="ki-form-neu">
        <?= csrf_field() ?>
        <input type="hidden" name="quelle" value="assistent">
        <div class="ki-referenzen" id="ki-referenzen" data-max="<?= (int) $maxBilder ?>"<?= $referenzen === [] ? ' hidden' : '' ?>>
          <div class="ki-ref-liste" id="ki-ref-liste">
            <?php foreach ($referenzen as $r): ?>
              <span class="ki-ref" data-pfad="<?= esc($r['pfad'], 'attr') ?>"><input type="hidden" name="bilder[]" value="<?= esc($r['pfad'], 'attr') ?>"><img src="/datei/laden?pfad=<?= rawurlencode($r['pfad']) ?>" alt=""><b><?= (int) $r['nummer'] ?></b><span class="ki-ref-name" title="<?= esc('/' . $r['pfad'], 'attr') ?>"><?= esc($r['name']) ?></span><button type="button" class="ki-ref-weg" data-tipp="Bild aus dem Auftrag entfernen" aria-label="Bild <?= (int) $r['nummer'] ?> entfernen">×</button></span>
            <?php endforeach; ?>
          </div>
          <div class="ki-ref-fuss"><span class="mut" id="ki-ref-text"></span><button type="button" class="le-link" id="ki-ref-alle">Alle entfernen</button></div>
        </div>
        <div class="ki-feld">
          <textarea name="prompt" id="ki-prompt" rows="3" placeholder="Was möchten Sie an Ihrer Website ändern oder erstellen?" data-platzhalter="Was möchten Sie an Ihrer Website ändern oder erstellen?" data-platzhalter-bilder="Wie möchten Sie dieses Bild auf Ihrer Website verwenden?" data-platzhalter-mehrere="Wie möchten Sie diese Bilder auf Ihrer Website verwenden?" maxlength="20000"<?= $darfKi ? '' : ' disabled' ?>><?= esc($vorgabe) ?></textarea>
          <button type="button" class="ikon ki-gross" id="ki-gross" data-tipp="Eingabefeld vergrößern" aria-label="Eingabefeld vergrößern"><?= $ikon('gross') ?></button>
        </div>
        <div class="ki-fuss">
          <button type="button" class="tipps-knopf" id="ki-bilder-knopf" data-tipp="Bilder aus der Website auswählen" aria-label="Bilder aus der Website auswählen"<?= $darfKi ? '' : ' disabled' ?>><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg></button>
          <a class="tipps-knopf" href="/tipps" data-tipp="Tipps zur Verwendung des KI-Assistenten" aria-label="Tipps zur Verwendung des KI-Assistenten"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18h6"/><path d="M10 21h4"/><path d="M8 13a6 6 0 1 1 8 0c-1 1-1.5 2-1.5 3h-5c0-1-.5-2-1.5-3Z"/></svg></a>
          <?php if (count($stufen) > 1): ?>
            <label class="ki-stufe">Modell <select name="stufe"<?= $darfKi ? '' : ' disabled' ?>><?php foreach ($stufen as $s): ?><option value="<?= esc($s, 'attr') ?>"><?= $s === 'gruendlich' ? 'Gründlich' : 'Standard' ?></option><?php endforeach; ?></select></label>
          <?php else: ?>
            <input type="hidden" name="stufe" value="<?= esc($stufen[0] ?? 'standard', 'attr') ?>">
          <?php endif; ?>
          <div class="ki-mitte">
            <details class="menue-verbrauch oben">
              <summary data-tipp="KI-Verbrauch in diesem Monat"><span id="ki-stand-text"><?= esc($stand['verbraucht']) ?><?= $stand['limit'] !== null ? ' / ' . esc($stand['limit']) : '' ?></span>
                <?php if ($stand['prozent'] !== null): ?>
                  <span class="ki-balken" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $stand['prozent'] ?>" aria-label="Anteil am Monatslimit"><span class="<?= $stand['prozent'] >= 90 ? 'rot' : ($stand['prozent'] >= 75 ? 'orange' : '') ?>" style="width:<?= (int) $stand['prozent'] ?>%"></span></span>
                <?php endif; ?>
              </summary>
              <div class="menue" id="ki-stand-menue">
                <dl>
                  <dt>Abrechnungsmonat</dt><dd data-stand="monat"><?= esc($stand['monat']) ?></dd>
                  <dt>Bisheriger Verbrauch</dt><dd data-stand="verbraucht"><?= esc($stand['verbraucht']) ?></dd>
                  <?php if ($stand['limit'] !== null): ?>
                    <dt>Verfügbar</dt><dd data-stand="frei"><?= esc((string) $stand['frei']) ?></dd>
                    <dt>Monatslimit</dt><dd data-stand="limit"><?= esc($stand['limit']) ?></dd>
                  <?php else: ?>
                    <dt>Monatslimit</dt><dd>unbegrenzt</dd>
                  <?php endif; ?>
                </dl>
                <a class="menue-eintrag" href="/verbrauch">Detaillierte Verbrauchsübersicht</a>
              </div>
            </details>
          </div>
          <button class="knopf primaer ki-start" type="submit" id="ki-start" data-tipp="Strg + Enter" disabled><?= $sparkles ?> Auftrag starten</button>
        </div>
        <div class="ki-hinweis mut" id="ki-hinweis"><?php if (! in_array('ki', $rechte, true)): ?>Für KI-Aufträge fehlt dieser Sitzung das Recht.<?php elseif ($kiAktiv): ?>Ein Auftrag wird gerade bearbeitet.<?php elseif (! $haelt): ?>Zum Starten bitte zuerst „<?= ($sperre['art'] ?? 'frei') === 'frei' ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen' ?>“ auswählen.<?php elseif ($limit['erschoepft']): ?>Monatslimit erschöpft, Rücksetzung am Monatsersten.<?php endif; ?></div>
        <div class="ki-fehler" id="ki-fehler" hidden></div>
      </form>
    </div>
  </section>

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

  <dialog id="bild-gross" class="bild-gross"><img alt=""><form method="dialog"><button class="knopf klein">Schließen</button></form></dialog>
  <dialog id="dialog-bilder" class="bl-dialog dialog-bilder">
    <div class="dialog-bilder-kopf"><h4>Bilder aus der Website auswählen</h4>
      <label class="bl-suche"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg><input type="search" id="dialog-bilder-suche" placeholder="Suchen …" aria-label="Bilder suchen"></label>
      <a class="le-link" href="/bilder" data-tipp="Zur Bilderverwaltung: hochladen, erstellen, bearbeiten">Bilderverwaltung</a>
    </div>
    <div class="bl-galerie-flaeche dialog-bilder-galerie" id="dialog-bilder-galerie"><div class="bk-leer">Lädt …</div></div>
    <div class="dialog-bilder-fuss"><span class="mut" id="dialog-bilder-text">Klicken Sie auf Bilder, um sie auszuwählen.</span><button type="button" class="knopf klein still" id="dialog-bilder-abbrechen">Abbrechen</button><button type="button" class="knopf klein primaer" id="dialog-bilder-ok" disabled>Hinzufügen</button></div>
  </dialog>
</main>
<style>body{overflow:hidden}</style>
<script src="/assets/rahmen.js?v=<?= filemtime(FCPATH . 'assets/rahmen.js') ?>"></script>
<script src="/assets/spalten.js?v=<?= filemtime(FCPATH . 'assets/spalten.js') ?>"></script>
<script src="/assets/galerie.js?v=<?= filemtime(FCPATH . 'assets/galerie.js') ?>"></script>
<script src="/assets/ki.js?v=<?= filemtime(FCPATH . 'assets/ki.js') ?>"></script>
</body>
</html>
