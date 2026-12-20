<?= view('editor/kopf', ['seite' => 'editor']) ?>
<?php
/**
 * Editor (Modernisierung, Auftrag Stefan 20.12.2026): drei Spalten – Dateibaum, Quellcode mit Tabs (CodeMirror 5),
 * Werkzeugbereich mit Vorschau und KI. Baum und Startdatei kommen als JSON mit; alles Weitere lädt editor.js per fetch.
 * Rechte, Sperre und KI-Lauf entscheiden serverseitig (DateiAktionen); hier nur, was angezeigt wird.
 */
$schreiben = $haelt && ! $kiAktiv && in_array('bearbeiten', $rechte, true);
$hochladen = $haelt && ! $kiAktiv && in_array('hochladen', $rechte, true);
$darfKi    = in_array('ki', $rechte, true);
$knopfText = (($sperre['art'] ?? 'frei') === 'frei') ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen';
$lesehinweis = $haelt
    ? ($kiAktiv ? 'Ein KI-Auftrag wird gerade bearbeitet – solange nur lesen.' : 'Zum Bearbeiten fehlt das Recht „bearbeiten“.')
    : 'Zum Bearbeiten bitte zuerst „' . $knopfText . '“ auswählen.';
$ikon = static fn (string $n, int $g = 16): string => '<svg viewBox="0 0 24 24" width="' . $g . '" height="' . $g . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
    'neu'        => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/><path d="M12 12v6M9 15h6"/>',
    'ordner-neu' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M12 11v6M9 14h6"/>',
    'upload'     => '<path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M5 21h14"/>',
    'filter'     => '<path d="M3 5h18"/><path d="M6 12h12"/><path d="M10 19h4"/>',
    'mehr'       => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
    'vergleich' => '<path d="M12 3v18"/><rect x="3" y="6" width="6" height="12" rx="1"/><rect x="15" y="6" width="6" height="12" rx="1"/>',
    'speichern'  => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v6h8V3"/><path d="M8 21v-7h8v7"/>',
    'alle'       => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v6h8V3"/><path d="M8 21v-7h8v7"/><path d="M21 8v13H9"/>',
    'undo'       => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>',
    'redo'       => '<path d="m15 14 5-5-5-5"/><path d="M20 9H10a6 6 0 0 0 0 12h3"/>',
    'suche'      => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
    'ersetzen'   => '<path d="M4 7h9"/><path d="m10 4 3 3-3 3"/><path d="M20 17h-9"/><path d="m14 14-3 3 3 3"/>',
    'umbruch'    => '<path d="M3 6h18"/><path d="M3 12h13a3 3 0 0 1 0 6h-4"/><path d="m14 16-2 2 2 2"/><path d="M3 18h5"/>',
    'format'     => '<path d="M4 6h16"/><path d="M8 12h12"/><path d="M4 18h16"/>',
    'mond'       => '<path d="M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10Z"/>',
    'baum'       => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
    'seite'      => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M15 4v16"/>',
    'maxi'       => '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
    'mini'       => '<path d="M4 14h6v6"/><path d="M20 10h-6V4"/><path d="M14 10l7-7"/><path d="M3 21l7-7"/>',
    'zu'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    'hoch'       => '<path d="m18 15-6-6-6 6"/>',
    'runter'     => '<path d="m6 9 6 6 6-6"/>',
    'tab'        => '<path d="M7 17 17 7"/><path d="M8 7h9v9"/>',
    'neu-laden'  => '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/>',
    'sparkles'   => '<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/>',
    'ablage'     => '<path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M4 17v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
][$n] . '</svg>';
$ansichten  = \App\Controllers\Editor\Vorschauseite::ANSICHTEN;
$daten = ['baum' => $baum, 'datei' => $datei, 'start' => $start];
?>
<div class="raum ed" id="raum"
  data-schreiben="<?= $schreiben ? '1' : '0' ?>" data-hochladen="<?= $hochladen ? '1' : '0' ?>" data-ki="<?= $darfKi ? '1' : '0' ?>"
  data-haelt="<?= $haelt ? '1' : '0' ?>" data-ki-aktiv="<?= $kiAktiv ? '1' : '0' ?>"
  data-webseite="<?= esc($webseite['kennung'], 'attr') ?>" data-benutzer="<?= esc((string) $sitzung['benutzer_id'], 'attr') ?>"
  data-vorschau="<?= esc((string) ($vorschauUrl ?? ''), 'attr') ?>" data-lesehinweis="<?= esc($lesehinweis, 'attr') ?>"
  data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>">
<script type="application/json" id="ed-daten"><?= json_encode($daten, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script>(function(r){try{var k='sw-ed-'+r.dataset.webseite+'-'+r.dataset.benutzer,a=localStorage.getItem(k+'-b1'),b=localStorage.getItem(k+'-b2'),l=localStorage.getItem(k+'-layout');if(a)r.style.setProperty('--b1',JSON.parse(a)+'px');if(b){var t=JSON.parse(b);r.style.setProperty('--b2',t+'fr');r.style.setProperty('--b3',(1-t).toFixed(3)+'fr');}if(l){var o=JSON.parse(l);if(o.baum===false)r.classList.add('ohne-baum');if(o.seite===false)r.classList.add('ohne-seite');}}catch(e){}})(document.getElementById('raum'));</script>

  <aside class="baum" id="baum" aria-label="Dateien">
    <div class="baum-kopf">
      <strong>Dateien</strong>
      <div class="baum-knoepfe">
        <?php if ($schreiben): ?>
          <button type="button" class="ikon" data-aktion="neu" data-tipp="Neue Datei" aria-label="Neue Datei"><?= $ikon('neu') ?></button>
          <button type="button" class="ikon" data-aktion="ordner" data-tipp="Neuer Ordner" aria-label="Neuer Ordner"><?= $ikon('ordner-neu') ?></button>
        <?php endif; ?>
        <?php if ($hochladen): ?>
          <button type="button" class="ikon" data-dialog="hochladen" data-tipp="Dateien hochladen" aria-label="Hochladen"><?= $ikon('upload') ?></button>
        <?php endif; ?>
        <button type="button" class="ikon" data-aktion="filtern" data-tipp="Dateien filtern" aria-label="Dateien filtern"><?= $ikon('filter') ?></button>
        <button type="button" class="ikon" data-aktion="baum-mehr" data-tipp="Weitere Aktionen" aria-label="Weitere Aktionen"><?= $ikon('mehr') ?></button>
      </div>
    </div>
    <div class="baum-filter" id="baum-filter" hidden><input type="search" id="baum-suche" placeholder="Dateien filtern …" aria-label="Dateien filtern" autocomplete="off" spellcheck="false"></div>
    <nav class="baum-liste" id="baum-liste" data-ziel="" role="tree" aria-label="Dateibaum"></nav>
    <?php if ($hochladen): ?><div class="bl-ablage ed-ablage" id="baum-ablage" hidden><div><?= $ikon('ablage', 28) ?><p>Dateien hier ablegen, um sie hochzuladen</p><p class="bl-ablage-zaehler" hidden></p></div></div><?php endif; ?>
  </aside>
  <div class="griff" data-griff="1" title="Spaltenbreite ziehen · Doppelklick: Vorgabe" role="separator" aria-orientation="vertical"></div>

  <main class="blatt" id="blatt">
    <div class="tabs" id="tabs" role="tablist" aria-label="Geöffnete Dateien"></div>
    <div class="ed-leiste" id="ed-leiste">
      <div class="ed-leiste-knoepfe" id="ed-leiste-knoepfe">
        <?php if ($schreiben): ?>
          <button type="button" class="ikon" data-befehl="speichern" data-tipp="Speichern (Strg + S)" aria-label="Speichern"><?= $ikon('speichern') ?></button>
          <button type="button" class="ikon" data-befehl="alle-speichern" data-tipp="Alle geänderten Dateien speichern (Strg + Umschalt + S)" aria-label="Alle speichern"><?= $ikon('alle') ?></button>
          <button type="button" class="ikon" data-befehl="aenderungen" data-tipp="Änderungen der aktuellen Datei anzeigen (ungespeichert gegenüber gespeichert)" aria-label="Änderungen anzeigen" disabled><?= $ikon('vergleich') ?></button>
          <span class="ed-trenner"></span>
          <button type="button" class="ikon" data-befehl="rueckgaengig" data-tipp="Rückgängig (Strg + Z)" aria-label="Rückgängig"><?= $ikon('undo') ?></button>
          <button type="button" class="ikon" data-befehl="wiederholen" data-tipp="Wiederholen (Strg + Y)" aria-label="Wiederholen"><?= $ikon('redo') ?></button>
          <span class="ed-trenner"></span>
        <?php endif; ?>
        <button type="button" class="ikon" data-befehl="suchen" data-tipp="Suchen (Strg + F)" aria-label="Suchen"><?= $ikon('suche') ?></button>
        <?php if ($schreiben): ?><button type="button" class="ikon" data-befehl="ersetzen" data-tipp="Suchen und Ersetzen (Strg + H)" aria-label="Suchen und Ersetzen"><?= $ikon('ersetzen') ?></button><?php endif; ?>
        <span class="ed-trenner"></span>
        <button type="button" class="ikon" data-befehl="umbruch" data-tipp="Zeilenumbruch umschalten (Alt + Z)" aria-label="Zeilenumbruch" aria-pressed="false"><?= $ikon('umbruch') ?></button>
        <?php if ($schreiben): ?><button type="button" class="ikon" data-befehl="formatieren" data-tipp="Quellcode formatieren (HTML, CSS, JavaScript, JSON)" aria-label="Formatieren"><?= $ikon('format') ?></button><?php endif; ?>
        <button type="button" class="ikon" data-befehl="dunkel" data-tipp="Dark Mode für den Quellcode umschalten" aria-label="Dark Mode" aria-pressed="false"><?= $ikon('mond') ?></button>
      </div>
      <div class="ed-leiste-rechts">
        <button type="button" class="ikon" data-befehl="baum" data-tipp="Dateibaum ein- oder ausblenden (Strg + B)" aria-label="Dateibaum" aria-pressed="true"><?= $ikon('baum') ?></button>
        <button type="button" class="ikon" data-befehl="seite" data-tipp="Werkzeuge (Vorschau und KI) ein- oder ausblenden" aria-label="Werkzeuge" aria-pressed="true"><?= $ikon('seite') ?></button>
        <button type="button" class="ikon" data-befehl="maximieren" data-tipp="Editor maximieren" aria-label="Editor maximieren"><span class="an"><?= $ikon('maxi') ?></span><span class="aus" hidden><?= $ikon('mini') ?></span></button>
        <button type="button" class="ikon" data-befehl="mehr" data-tipp="Weitere Einstellungen" aria-label="Weitere Einstellungen"><?= $ikon('mehr') ?></button>
      </div>
    </div>
    <div class="ed-suche" id="ed-suche" hidden>
      <div class="ed-suche-zeile">
        <label class="ed-suche-feld"><?= $ikon('suche', 14) ?><input type="text" id="ed-such-begriff" placeholder="Suchen …" aria-label="Suchbegriff" autocomplete="off" spellcheck="false"><span class="ed-such-zahl" id="ed-such-zahl"></span></label>
        <button type="button" class="ed-such-opt" data-such-opt="gross" data-tipp="Groß-/Kleinschreibung beachten" aria-pressed="false">Aa</button>
        <button type="button" class="ed-such-opt" data-such-opt="wort" data-tipp="Nur ganze Wörter" aria-pressed="false"><u>ab</u></button>
        <button type="button" class="ed-such-opt" data-such-opt="regex" data-tipp="Regulärer Ausdruck" aria-pressed="false">.*</button>
        <button type="button" class="ed-such-opt" data-such-opt="auswahl" data-tipp="Nur in der Auswahl suchen" aria-pressed="false">≡</button>
        <button type="button" class="ikon" data-such="zurueck" data-tipp="Vorheriger Treffer (Umschalt + F3)" aria-label="Vorheriger Treffer"><?= $ikon('hoch') ?></button>
        <button type="button" class="ikon" data-such="weiter" data-tipp="Nächster Treffer (F3)" aria-label="Nächster Treffer"><?= $ikon('runter') ?></button>
        <button type="button" class="ikon" data-such="zu" data-tipp="Schließen (Escape)" aria-label="Suche schließen"><?= $ikon('zu') ?></button>
      </div>
      <?php if ($schreiben): ?>
      <div class="ed-suche-zeile ed-ersetzen" id="ed-ersetzen" hidden>
        <label class="ed-suche-feld"><?= $ikon('ersetzen', 14) ?><input type="text" id="ed-ersatz" placeholder="Ersetzen durch …" aria-label="Ersetzen durch" autocomplete="off" spellcheck="false"></label>
        <button type="button" class="knopf klein" data-such="ersetzen">Ersetzen</button>
        <button type="button" class="knopf klein" data-such="alle-ersetzen">Alle ersetzen</button>
      </div>
      <?php endif; ?>
    </div>
    <div class="ed-flaeche" id="ed-flaeche">
      <div class="ed-leer" id="ed-leer">
        <h2>Wählen Sie links eine Datei</h2>
        <p class="mut">Klicken Sie im Dateibaum auf eine Datei oder öffnen Sie eine mit <kbd>Strg</kbd> + <kbd>P</kbd> über die Schnellauswahl.</p>
      </div>
      <div class="ed-code" id="ed-code" hidden></div>
      <div class="ed-bilder" id="ed-bilder"></div>
    </div>
    <div class="ed-status" id="ed-status">
      <span class="ed-status-links" id="ed-status-links"><?= $schreiben ? '' : esc($lesehinweis) ?></span>
      <span class="ed-status-rechts" id="ed-status-rechts"></span>
    </div>
  </main>
  <div class="griff" data-griff="2" title="Spaltenbreite ziehen · Doppelklick: Vorgabe" role="separator" aria-orientation="vertical"></div>

  <aside class="seite" id="seite" aria-label="Werkzeuge">
    <div class="seite-leiste">
      <nav class="umschalter klein" id="seite-werkzeuge" aria-label="Werkzeugbereich">
        <button type="button" data-werkzeug="vorschau" aria-pressed="false">Vorschau</button>
        <button type="button" data-werkzeug="ki" aria-pressed="false">KI-Assistent</button>
        <button type="button" data-werkzeug="beides" class="aktiv" aria-pressed="true">Beides</button>
        <button type="button" data-werkzeug="suche" aria-pressed="false">Suche</button>
      </nav>
      <button type="button" class="ikon seite-zu" data-befehl="seite" data-tipp="Werkzeugbereich ausblenden" aria-label="Werkzeugbereich ausblenden"><?= $ikon('zu') ?></button>
    </div>
    <div class="seite-koerper" id="seite-koerper">
      <section class="seite-vorschau-block" id="seite-vorschau-block" aria-label="Vorschau">
        <div class="vorschau-leiste">
          <nav class="umschalter klein" aria-label="Ansicht" data-umschalter="#seite-geraet">
            <?php foreach ($ansichten as $k => [$b, $h, $name]): ?><button type="button" data-b="<?= $b ?>" data-h="<?= $h ?>" data-ansicht="<?= $k ?>" class="<?= $k === 'desktop' ? 'aktiv' : '' ?>" data-tipp="<?= esc($name) ?> · <?= $b ?> × <?= $h ?>"><?= esc($name) ?></button><?php endforeach; ?>
          </nav>
          <span class="mut klein rahmen-zeit" id="zeit-seite"></span>
          <div class="ki-werkzeuge-rechts">
            <button type="button" class="ikon" id="seite-diese" data-tipp="Bearbeitete Seite in der Vorschau anzeigen" aria-label="Bearbeitete Seite in der Vorschau anzeigen" disabled><?= $ikon('seite') ?></button>
            <button type="button" class="ikon" id="seite-neu-laden" data-tipp="Vorschau aktualisieren" aria-label="Vorschau aktualisieren"><?= $ikon('neu-laden') ?></button>
            <a class="ikon" id="seite-gross" data-gross="/vorschau?ansicht={a}" href="/vorschau?ansicht=desktop" target="skaldwerk-vorschau" data-tipp="Vorschau in neuem Tab öffnen" aria-label="Vorschau in neuem Tab öffnen"><?= $ikon('tab') ?></a>
          </div>
        </div>
        <div class="seite-vorschau rahmen-platz">
          <?php if ($vorschauUrl): ?>
            <div class="geraet-auto" id="seite-geraet" style="--b:1280px;--h:800px"><iframe id="seite-rahmen" src="<?= esc($vorschauUrl, 'attr') ?>" width="1280" height="800" title="Vorschau" data-zeit="zeit-seite"></iframe></div>
          <?php else: ?>
            <p class="mut" style="padding:1rem">Keine Vorschau verfügbar.</p>
          <?php endif; ?>
        </div>
      </section>
      <div class="griff-h" id="seite-griff" role="separator" aria-orientation="horizontal" title="Höhe ziehen · Doppelklick: Vorgabe"></div>
      <section class="seite-ki-block" id="seite-ki-block" aria-label="KI-Assistent">
        <?php if ($darfKi): ?>
          <?= view('editor/_ki_assistent', ['kompakt' => true, 'quelle' => 'editor', 'laeufe' => $laeufe, 'weitere' => $weitere, 'stufen' => $stufen, 'limit' => $limit, 'vorgabe' => $vorgabe, 'referenzen' => $referenzen, 'maxBilder' => $maxBilder, 'kiStand' => $kiStand, 'haelt' => $haelt, 'kiAktiv' => $kiAktiv, 'rechte' => $rechte, 'sperre' => $sperre, 'webseite' => $webseite, 'arbeitsordner' => $arbeitsordner]) ?>
        <?php else: ?>
          <p class="mut klein" style="padding:1rem">Für KI-Aufträge fehlt dieser Sitzung das Recht.</p>
        <?php endif; ?>
      </section>
      <section class="seite-suche-block" id="seite-suche-block" aria-label="Suche" hidden>
        <div class="ps-kopf">
          <nav class="umschalter klein" id="ps-tabs" aria-label="Suchbereich">
            <button type="button" data-ps="text" class="aktiv" aria-pressed="true">Textsuche</button>
            <button type="button" data-ps="farben" aria-pressed="false">Farben</button>
          </nav>
        </div>
        <div class="ps-teil" id="ps-text">
          <div class="ps-zeile">
            <div class="ed-suche-feld ps-feld">
              <input id="ps-begriff" placeholder="Projekt durchsuchen …" aria-label="Projekt durchsuchen" autocomplete="off" spellcheck="false">
              <button type="button" class="ed-such-opt" data-ps-opt="gross" aria-pressed="false" data-tipp="Groß-/Kleinschreibung beachten">Aa</button>
              <button type="button" class="ed-such-opt" data-ps-opt="wort" aria-pressed="false" data-tipp="Nur ganze Wörter">Wort</button>
              <button type="button" class="ed-such-opt" data-ps-opt="regex" aria-pressed="false" data-tipp="Regulärer Ausdruck">.*</button>
            </div>
          </div>
          <div class="ps-zeile ps-filterzeile">
            <input id="ps-filter" class="ps-filter" placeholder="Dateifilter, z. B. *.html, *.css" aria-label="Dateifilter" autocomplete="off" spellcheck="false">
            <label class="ps-system"><input type="checkbox" id="ps-system"> Systemdateien</label>
          </div>
          <div class="ps-stand mut" id="ps-stand" aria-live="polite"></div>
          <div class="ps-ergebnis" id="ps-ergebnis"></div>
        </div>
        <div class="ps-teil" id="ps-farben" hidden>
          <div class="ps-zeile ps-farbsuche">
            <input id="pf-wert" placeholder="Farbe suchen, z. B. #0DBFAF oder rgb(13 191 175)" aria-label="Farbe suchen" autocomplete="off" spellcheck="false">
            <input type="color" id="pf-picker" aria-label="Farbe wählen" value="#0dbfaf">
            <button type="button" class="knopf klein" id="pf-suchen">Suchen</button>
          </div>
          <div class="ps-zeile ps-farboptionen">
            <label><input type="checkbox" id="pf-aehnlich" checked> Ähnliche Farben vorschlagen</label>
            <span class="ps-kopieren" id="pf-kopieren" hidden><button type="button" class="le-link" data-pf-kopie="hex">HEX kopieren</button> · <button type="button" class="le-link" data-pf-kopie="rgb">RGB kopieren</button></span>
          </div>
          <div class="ps-ergebnis ps-farbtreffer" id="pf-treffer" hidden></div>
          <div class="ps-zeile ps-farbkopf">
            <h3>Farben der Website</h3>
            <label class="ps-sort">Sortierung <select id="pf-sort"><option value="anzahl">Häufigkeit</option><option value="ton">Farbton</option><option value="hell">Helligkeit</option><option value="hex">HEX-Wert</option></select></label>
            <button type="button" class="ikon" id="pf-neu" data-tipp="Neu analysieren" aria-label="Neu analysieren"><?= $ikon('neu-laden') ?></button>
          </div>
          <div class="ps-stand mut" id="pf-stand" aria-live="polite"></div>
          <div class="ps-ergebnis" id="pf-liste"></div>
        </div>
      </section>
    </div>
  </aside>
</div>

<div class="ed-menue" id="ed-menue" hidden role="menu"></div>
<div class="ed-farbe" id="ed-farbe" hidden></div>

<dialog id="dialog-frage" class="ed-dialog"><h3 id="dialog-frage-titel"></h3><p id="dialog-frage-text"></p><menu id="dialog-frage-knoepfe"></menu></dialog>
<dialog id="dialog-eingabe" class="ed-dialog"><form method="dialog"><h3 id="dialog-eingabe-titel"></h3><p class="mut" id="dialog-eingabe-text"></p><label><span id="dialog-eingabe-label">Pfad</span><input id="dialog-eingabe-feld" autocomplete="off" spellcheck="false"></label><p class="ed-dialog-fehler" id="dialog-eingabe-fehler" hidden></p><menu><button type="button" class="knopf still" value="cancel" data-schliessen>Abbrechen</button><button class="knopf primaer" value="ok" id="dialog-eingabe-ok">OK</button></menu></form></dialog>
<dialog id="dialog-schnell" class="ed-dialog ed-schnell"><input id="schnell-feld" placeholder="Datei öffnen … (Name oder Pfad)" aria-label="Datei öffnen" autocomplete="off" spellcheck="false"><div id="schnell-liste" class="ed-schnell-liste" role="listbox"></div></dialog>

<?php if ($hochladen): ?>
<dialog id="dialog-hochladen">
  <form method="post" action="/datei/hochladen" enctype="multipart/form-data" id="form-hochladen"><?= csrf_field() ?>
    <h3>Dateien hochladen</h3>
    <label>In Ordner <input name="ordner" id="hochladen-ordner" value="" placeholder="leer = Wurzel" autocomplete="off" spellcheck="false"></label>
    <label>Dateien <input type="file" name="dateien[]" multiple required></label>
    <p class="mut">Gleichnamige Dateien werden ersetzt. Keine Skripte für den Server (php, cgi …).</p>
    <menu><button type="button" class="knopf still" value="cancel" data-schliessen>Abbrechen</button><button class="knopf primaer">Hochladen</button></menu>
  </form>
</dialog>
<dialog id="dialog-zip">
  <form method="post" action="/arbeitsstand/ersetzen" enctype="multipart/form-data" id="form-zip"><?= csrf_field() ?>
    <h3>Arbeitsstand aus ZIP ersetzen</h3>
    <label>ZIP-Datei <input type="file" name="zip" accept=".zip,application/zip" required></label>
    <p class="mut">Ersetzt <strong>alle</strong> Dateien durch den Inhalt des ZIP – so, wie „ZIP herunterladen“ sie geliefert hat. Ordner im ZIP bleiben Ordner; Serverskripte werden abgelehnt. Der jetzige Stand bleibt im Verlauf.</p>
    <menu><button type="button" class="knopf still" value="cancel" data-schliessen>Abbrechen</button><button class="knopf primaer">Ersetzen</button></menu>
  </form>
</dialog>
<?php endif; ?>

<link rel="stylesheet" href="/assets/codemirror/lib/codemirror.min.css">
<link rel="stylesheet" href="/assets/codemirror/addon/fold/foldgutter.min.css">
<link rel="stylesheet" href="/assets/codemirror/addon/search/matchesonscrollbar.min.css">
<script src="/assets/codemirror/lib/codemirror.min.js"></script>
<?php foreach (['mode/xml/xml', 'mode/javascript/javascript', 'mode/css/css', 'mode/htmlmixed/htmlmixed', 'mode/markdown/markdown', 'mode/yaml/yaml', 'mode/toml/toml', 'mode/properties/properties',
    'addon/search/searchcursor', 'addon/search/match-highlighter', 'addon/scroll/annotatescrollbar', 'addon/search/matchesonscrollbar', 'addon/edit/matchbrackets', 'addon/edit/matchtags', 'addon/fold/xml-fold',
    'addon/fold/foldcode', 'addon/fold/foldgutter', 'addon/fold/brace-fold', 'addon/fold/indent-fold', 'addon/fold/comment-fold', 'addon/comment/comment', 'addon/selection/active-line', 'addon/display/placeholder', 'keymap/sublime'] as $s): ?>
<script src="/assets/codemirror/<?= $s ?>.min.js"></script>
<?php endforeach; ?>
<script src="/assets/js-beautify/beautify.min.js"></script><script src="/assets/js-beautify/beautify-css.min.js"></script><script src="/assets/js-beautify/beautify-html.min.js"></script>
<script src="/assets/farben.js?v=<?= filemtime(FCPATH . 'assets/farben.js') ?>"></script>
<script src="/assets/bildzoom.js?v=<?= filemtime(FCPATH . 'assets/bildzoom.js') ?>"></script>
<script src="/assets/rahmen.js?v=<?= filemtime(FCPATH . 'assets/rahmen.js') ?>"></script>
<script src="/assets/galerie.js?v=<?= filemtime(FCPATH . 'assets/galerie.js') ?>"></script>
<script src="/assets/jsdiff/diff.min.js"></script><script src="/assets/vergleich.js?v=<?= filemtime(FCPATH . 'assets/vergleich.js') ?>"></script>
<script src="/assets/ki.js?v=<?= filemtime(FCPATH . 'assets/ki.js') ?>"></script>
<script src="/assets/editor.js?v=<?= filemtime(FCPATH . 'assets/editor.js') ?>"></script>
</body>
</html>
