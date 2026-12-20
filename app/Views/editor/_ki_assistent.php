<?php
/**
 * KI-Assistent als wiederverwendbare Komponente (Auftrag 20.12.2026, §18–§20): Auftragsverlauf, Eingabe mit
 * Betriebsart (Bearbeiten | Fragen), Kontextauswahl (Aktuelle Datei, Markierter Quellcode, Geöffnete Dateien,
 * Dateiauswahl, Gesamtes Projekt), Bildreferenzen, Verbrauch. Eingebunden vom eigenständigen Assistenten (/ki)
 * und vom Werkzeugbereich des Editors (kompakt). Verdrahtet durch ki.js (window.swKiAssistent).
 *
 * @var bool   $kompakt      im Editor: kleinere Abstände, kurzer Willkommenstext
 * @var string $quelle       assistent | editor (Herkunft im Verlauf)
 * @var array  $laeufe       Zeilen aus ki_laeufe (älteste zuerst)   @var bool $weitere  ältere Läufe vorhanden
 * @var array  $stufen       erlaubte Modellstufen                   @var array $limit   Kosten::limitStand
 * @var string $vorgabe      vorbelegter Auftragstext                @var array $referenzen  geprüfte Bildreferenzen
 * @var int    $maxBilder    Höchstzahl Bilder je Auftrag            @var array $kiStand Ki::standDaten
 * @var bool   $haelt        Sitzung hält die Bearbeitung            @var bool  $kiAktiv ein Bearbeiten-Lauf läuft
 * @var array  $rechte       Rechte der Sitzung                      @var array $sperre  Sperre::lesen
 * @var array  $webseite                                             @var string $arbeitsordner
 */
$kompakt  = ! empty($kompakt);
$quelle   = ($quelle ?? 'assistent') === 'editor' ? 'editor' : 'assistent';
$gewaehlt = (string) ($gewaehlt ?? '');
$kiRecht  = in_array('ki', $rechte, true);
$erschoepft = ! empty($limit['erschoepft']);
$darfBearbeiten = $kiRecht && $haelt && ! $kiAktiv && ! $erschoepft;
$darfFragen     = $kiRecht && ! $kiAktiv && ! $erschoepft;
$uebernehmen = ($sperre['art'] ?? 'frei') === 'frei' ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen';
$sparkles = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 14c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/><path d="M5 16c.2 1.2.9 1.9 2 2-1.1.2-1.8.9-2 2-.2-1.1-.9-1.8-2-2 1.1-.2 1.8-.9 2-2Z"/></svg>';
$kIkon = static fn (string $n, int $g = 16): string => '<svg viewBox="0 0 24 24" width="' . $g . '" height="' . $g . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
    'gross'   => '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
    'web'     => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18Z"/>',
    'kontakt' => '<path d="M4 4h16v16H4z"/><path d="m4 7 8 6 8-6"/>',
    'layout'  => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/>',
    'text'    => '<path d="M4 7V4h16v3"/><path d="M9 20h6"/><path d="M12 4v16"/>',
    'frage'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7"/><path d="M12 17h.01"/>',
    'pfeil'   => '<path d="m6 9 6 6 6-6"/>',
    'datei'   => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/>',
    'bild'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
    'tipps'   => '<path d="M9 18h6"/><path d="M10 21h4"/><path d="M8 13a6 6 0 1 1 8 0c-1 1-1.5 2-1.5 3h-5c0-1-.5-2-1.5-3Z"/>',
    'suche'   => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
][$n] . '</svg>';
?>
<section class="ki-links ki-assistent<?= $kompakt ? ' kompakt' : '' ?>" id="ki-assistent" aria-label="KI-Assistent"
  data-quelle="<?= $quelle ?>" data-weitere="<?= $weitere ? '1' : '0' ?>" data-gewaehlt="<?= esc($gewaehlt, 'attr') ?>" data-max="<?= (int) $maxBilder ?>"
  data-recht="<?= $kiRecht ? '1' : '0' ?>" data-haelt="<?= $haelt ? '1' : '0' ?>" data-ki-aktiv="<?= $kiAktiv ? '1' : '0' ?>" data-erschoepft="<?= $erschoepft ? '1' : '0' ?>"
  data-uebernehmen="<?= esc($uebernehmen, 'attr') ?>" data-standard-kontext="<?= $quelle === 'editor' ? 'datei' : 'projekt' ?>">
  <?php if (! $kompakt): ?>
  <header class="ki-kopf"><div class="ki-kopf-zeile"><h2><?= $sparkles ?> KI-Assistent</h2></div></header>
  <?php endif; ?>

  <div class="ki-verlauf" id="ki-verlauf" tabindex="0">
    <?php if ($weitere): ?><button type="button" class="ki-aeltere" id="ki-aeltere">Ältere Aufträge laden</button><?php endif; ?>
    <?php if ($laeufe === []): ?>
      <div class="ki-willkommen" id="ki-willkommen">
        <?php if ($kompakt): ?>
          <h3>Noch keine Aufträge</h3>
          <p>Beschreiben Sie unten, was die KI an dieser Website ändern soll – oder wechseln Sie auf „Fragen“ und lassen Sie sich den Quellcode erklären. Der Kontext über dem Eingabefeld legt fest, worauf sich der Auftrag bezieht.</p>
        <?php else: ?>
          <h3>Willkommen beim KI-Assistenten</h3>
          <p>Beschreiben Sie in eigenen Worten, wie Ihre Website aussehen oder was geändert werden soll. Sie benötigen keine Programmierkenntnisse.</p>
          <p class="mut">Probieren Sie beispielsweise:</p>
          <div class="ki-beispiele">
            <button type="button" data-beispiel="Erstellen Sie eine moderne Website für einen IT-Dienstleister."><?= $kIkon('web') ?> Erstellen Sie eine moderne Website für einen IT-Dienstleister.</button>
            <button type="button" data-beispiel="Ergänzen Sie eine Kontaktseite mit unseren Öffnungszeiten."><?= $kIkon('kontakt') ?> Ergänzen Sie eine Kontaktseite mit unseren Öffnungszeiten.</button>
            <button type="button" data-beispiel="Gestalten Sie die Startseite moderner und übersichtlicher."><?= $kIkon('layout') ?> Gestalten Sie die Startseite moderner und übersichtlicher.</button>
            <button type="button" data-beispiel="Überarbeiten Sie alle Texte in einem professionellen Schreibstil."><?= $kIkon('text') ?> Überarbeiten Sie alle Texte in einem professionellen Schreibstil.</button>
            <button type="button" data-beispiel="Welche Dateien muss ich für eine Änderung der Navigation bearbeiten?" data-modus="fragen"><?= $kIkon('frage') ?> Welche Dateien muss ich für eine Änderung der Navigation bearbeiten?</button>
          </div>
        <?php endif; ?>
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
      <input type="hidden" name="quelle" value="<?= $quelle ?>">
      <input type="hidden" name="modus" id="ki-modus-feld" value="bearbeiten">
      <input type="hidden" name="kontext" id="ki-kontext-feld" value="">
      <div class="ki-kopfzeile">
        <nav class="umschalter klein ki-modus" id="ki-modus" aria-label="Betriebsart">
          <button type="button" class="aktiv" data-modus="bearbeiten" aria-pressed="true" data-tipp="Die KI ändert die Website im gewählten Kontext">Bearbeiten</button>
          <button type="button" data-modus="fragen" aria-pressed="false" data-tipp="Die KI beantwortet Fragen und ändert nichts">Fragen</button>
        </nav>
        <div class="ki-kontext" id="ki-kontext" aria-label="Kontext des Auftrags">
          <span class="ki-kontext-chips" id="ki-kontext-chips"></span>
          <div class="ki-kontext-wahl">
            <button type="button" class="ki-kontext-knopf" id="ki-kontext-knopf" aria-haspopup="menu" aria-expanded="false" data-tipp="Worauf sich der Auftrag bezieht">Kontext <?= $kIkon('pfeil', 13) ?></button>
            <div class="ki-kontext-menue" id="ki-kontext-menue" role="menu" hidden>
              <button type="button" role="menuitem" data-kontext="datei" data-nur-editor>Aktuelle Datei</button>
              <button type="button" role="menuitem" data-kontext="auswahl" data-nur-editor>Markierter Quellcode</button>
              <button type="button" role="menuitem" data-kontext="offene" data-nur-editor>Geöffnete Dateien</button>
              <button type="button" role="menuitem" data-kontext="dateien">Dateiauswahl …</button>
              <button type="button" role="menuitem" data-kontext="projekt">Gesamtes Projekt</button>
            </div>
          </div>
        </div>
      </div>
      <div class="ki-kontext-hinweis mut" id="ki-kontext-hinweis" hidden></div>
      <div class="ki-referenzen" id="ki-referenzen" data-max="<?= (int) $maxBilder ?>"<?= $referenzen === [] ? ' hidden' : '' ?>>
        <div class="ki-ref-liste" id="ki-ref-liste">
          <?php foreach ($referenzen as $r): ?>
            <span class="ki-ref" data-pfad="<?= esc($r['pfad'], 'attr') ?>"><input type="hidden" name="bilder[]" value="<?= esc($r['pfad'], 'attr') ?>"><img src="/datei/laden?pfad=<?= rawurlencode($r['pfad']) ?>" alt=""><b><?= (int) $r['nummer'] ?></b><span class="ki-ref-name" title="<?= esc('/' . $r['pfad'], 'attr') ?>"><?= esc($r['name']) ?></span><button type="button" class="ki-ref-weg" data-tipp="Bild aus dem Auftrag entfernen" aria-label="Bild <?= (int) $r['nummer'] ?> entfernen">×</button></span>
          <?php endforeach; ?>
        </div>
        <div class="ki-ref-fuss"><span class="mut" id="ki-ref-text"></span><button type="button" class="le-link" id="ki-ref-alle">Alle entfernen</button></div>
      </div>
      <div class="ki-feld">
        <textarea name="prompt" id="ki-prompt" rows="3" placeholder="Was möchten Sie ändern oder erstellen?"
          data-platzhalter-bearbeiten="Was möchten Sie ändern oder erstellen?" data-platzhalter-fragen="Was möchten Sie über Ihre Website oder den Quellcode wissen?"
          data-platzhalter-bilder="Wie möchten Sie dieses Bild auf Ihrer Website verwenden?" data-platzhalter-mehrere="Wie möchten Sie diese Bilder auf Ihrer Website verwenden?" maxlength="20000"<?= $darfBearbeiten ? '' : ' disabled' ?>><?= esc($vorgabe) ?></textarea>
        <button type="button" class="ikon ki-gross" id="ki-gross" data-tipp="Eingabefeld vergrößern" aria-label="Eingabefeld vergrößern"><?= $kIkon('gross') ?></button>
      </div>
      <div class="ki-fuss">
        <button type="button" class="tipps-knopf" id="ki-bilder-knopf" data-tipp="Bilder aus der Website auswählen" aria-label="Bilder aus der Website auswählen"<?= $darfBearbeiten ? '' : ' disabled' ?>><?= $kIkon('bild', 18) ?></button>
        <a class="tipps-knopf" href="/tipps" data-tipp="Tipps zur Verwendung des KI-Assistenten" aria-label="Tipps zur Verwendung des KI-Assistenten"><?= $kIkon('tipps', 18) ?></a>
        <?php if (count($stufen) > 1): ?>
          <label class="ki-stufe">Modell <select name="stufe"<?= $darfBearbeiten ? '' : ' disabled' ?>><?php foreach ($stufen as $s): ?><option value="<?= esc($s, 'attr') ?>"><?= $s === 'gruendlich' ? 'Gründlich' : 'Standard' ?></option><?php endforeach; ?></select></label>
        <?php else: ?>
          <input type="hidden" name="stufe" value="<?= esc($stufen[0] ?? 'standard', 'attr') ?>">
        <?php endif; ?>
        <div class="ki-mitte">
          <details class="menue-verbrauch oben">
            <summary data-tipp="KI-Verbrauch in diesem Monat"><span id="ki-stand-text"><?= esc($kiStand['verbraucht']) ?><?= $kiStand['limit'] !== null ? ' / ' . esc($kiStand['limit']) : '' ?></span>
              <?php if ($kiStand['prozent'] !== null): ?>
                <span class="ki-balken" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $kiStand['prozent'] ?>" aria-label="Anteil am Monatslimit"><span class="<?= $kiStand['prozent'] >= 90 ? 'rot' : ($kiStand['prozent'] >= 75 ? 'orange' : '') ?>" style="width:<?= (int) $kiStand['prozent'] ?>%"></span></span>
              <?php endif; ?>
            </summary>
            <div class="menue" id="ki-stand-menue">
              <dl>
                <dt>Abrechnungsmonat</dt><dd data-stand="monat"><?= esc($kiStand['monat']) ?></dd>
                <dt>Bisheriger Verbrauch</dt><dd data-stand="verbraucht"><?= esc($kiStand['verbraucht']) ?></dd>
                <?php if ($kiStand['limit'] !== null): ?>
                  <dt>Verfügbar</dt><dd data-stand="frei"><?= esc((string) $kiStand['frei']) ?></dd>
                  <dt>Monatslimit</dt><dd data-stand="limit"><?= esc($kiStand['limit']) ?></dd>
                <?php else: ?>
                  <dt>Monatslimit</dt><dd>unbegrenzt</dd>
                <?php endif; ?>
              </dl>
              <a class="menue-eintrag" href="/verbrauch">Detaillierte Verbrauchsübersicht</a>
            </div>
          </details>
        </div>
        <button class="knopf primaer ki-start" type="submit" id="ki-start" data-tipp="Strg + Enter" disabled><?= $sparkles ?> <span id="ki-start-text">Auftrag starten</span></button>
      </div>
      <div class="ki-hinweis mut" id="ki-hinweis"><?php if (! $kiRecht): ?>Für KI-Aufträge fehlt dieser Sitzung das Recht.<?php elseif ($kiAktiv): ?>Ein Auftrag wird gerade bearbeitet.<?php elseif ($erschoepft): ?>Monatslimit erschöpft, Rücksetzung am Monatsersten.<?php elseif (! $haelt): ?>Zum Bearbeiten bitte zuerst „<?= esc($uebernehmen) ?>“ auswählen – Fragen sind auch so möglich.<?php endif; ?></div>
      <div class="ki-fehler" id="ki-fehler" hidden></div>
    </form>
  </div>

  <dialog id="bild-gross" class="bild-gross"><img alt=""><form method="dialog"><button class="knopf klein">Schließen</button></form></dialog>
  <dialog id="dialog-bilder" class="bl-dialog dialog-bilder">
    <div class="dialog-bilder-kopf"><h4>Bilder aus der Website auswählen</h4>
      <label class="bl-suche"><?= $kIkon('suche', 15) ?><input type="search" id="dialog-bilder-suche" placeholder="Suchen …" aria-label="Bilder suchen"></label>
      <a class="le-link" href="/bilder" data-tipp="Zur Bilderverwaltung: hochladen, erstellen, bearbeiten">Bilderverwaltung</a>
    </div>
    <div class="bl-galerie-flaeche dialog-bilder-galerie" id="dialog-bilder-galerie"><div class="bk-leer">Lädt …</div></div>
    <div class="dialog-bilder-fuss"><span class="mut" id="dialog-bilder-text">Klicken Sie auf Bilder, um sie auszuwählen.</span><button type="button" class="knopf klein still" id="dialog-bilder-abbrechen">Abbrechen</button><button type="button" class="knopf klein primaer" id="dialog-bilder-ok" disabled>Hinzufügen</button></div>
  </dialog>
  <dialog id="dialog-kontext" class="ed-dialog ki-kontext-dialog">
    <h3>Dateien für den Kontext auswählen</h3>
    <p class="mut">Die KI liest alle Dateien, die sie braucht; ändern darf sie nur die hier gewählten. Bis zu 50 Dateien, Textdateien und Bilder.</p>
    <input type="search" id="dialog-kontext-suche" placeholder="Dateien filtern …" aria-label="Dateien filtern">
    <div class="ki-kontext-liste" id="dialog-kontext-liste" role="listbox" aria-multiselectable="true"></div>
    <menu><span class="mut" id="dialog-kontext-text"></span><button type="button" class="knopf klein still" data-schliessen-kontext>Abbrechen</button><button type="button" class="knopf klein primaer" id="dialog-kontext-ok">Übernehmen</button></menu>
  </dialog>
</section>
