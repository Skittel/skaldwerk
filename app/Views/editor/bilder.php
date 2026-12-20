<?= view('editor/kopf', ['seite' => 'bilder']) ?>
<?php
/**
 * Bilderverwaltung (Stefan, 20.12.2026): links „Bild erstellen“ oder „Bild bearbeiten“, rechts Galerie,
 * große Vorschau oder Variantenauswahl. Aufbau und Spaltenlogik wie der KI-Assistent (eigener Speicher-
 * schlüssel sw-bl-b). Alles Weitere steuert bilder.js; die Galerie ist die gemeinsame Komponente galerie.js.
 */
$darfKi    = $haelt && ! $kiAktiv && in_array('ki', $rechte, true);
$schreiben = $haelt && ! $kiAktiv && in_array('bearbeiten', $rechte, true);
$sparkles  = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 14c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/><path d="M5 16c.2 1.2.9 1.9 2 2-1.1.2-1.8.9-2 2-.2-1.1-.9-1.8-2-2 1.1-.2 1.8-.9 2-2Z"/></svg>';
$ikon = static fn (string $n, int $g = 16): string => '<svg viewBox="0 0 24 24" width="' . $g . '" height="' . $g . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
    'gross'    => '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
    'zurueck'  => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
    'suche'    => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
    'hochladen' => '<path d="M12 16V4"/><path d="m6 10 6-6 6 6"/><path d="M4 20h16"/>',
    'download' => '<path d="M12 4v12"/><path d="m6 10 6 6 6-6"/><path d="M4 20h16"/>',
    'kopie'    => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
    'zoomaus'  => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/>',
    'zoomein'  => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/><path d="M11 8v6"/>',
    'einpassen' => '<path d="M15 3h6v6"/><path d="M9 21H3v-6"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/>',
    'original' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 12h8"/><path d="M12 8v8"/>',
    'mehr'     => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
    'links'    => '<path d="m15 18-6-6 6-6"/>',
    'rechts'   => '<path d="m9 18 6-6-6-6"/>',
    'tipps'    => '<path d="M9 18h6"/><path d="M10 21h4"/><path d="M8 13a6 6 0 1 1 8 0c-1 1-1.5 2-1.5 3h-5c0-1-.5-2-1.5-3Z"/>',
    'stil-auto' => '<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 15c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/>',
    'stil-foto' => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
    'stil-illustration' => '<path d="M12 20c4 0 7-3 7-7 0-2-1-3-2-3s-2 1-2 2c0 1-1 2-2 2-2 0-2-2-1-3 1-2 2-5 2-6-5 0-9 4-9 9 0 3 3 6 7 6Z"/>',
    'stil-3d'  => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5"/><path d="M12 12v9"/>',
    'stil-minimal' => '<circle cx="8" cy="8" r="4"/><rect x="12" y="12" width="8" height="8" rx="1"/>',
    'stil-zeichnung' => '<path d="m3 21 4-1 11-11-3-3L4 17z"/><path d="m14 7 3 3"/>',
    'stil-aquarell' => '<path d="M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11Z"/>',
    'stil-isometrisch' => '<path d="M12 2 3 7v10l9 5 9-5V7z"/><path d="m3 7 9 5 9-5"/><path d="M12 12v10"/><path d="m7.5 9.5 9-5"/>',
][$n] . '</svg>';
$formatSvg = static function (int $b, int $h): string { // kleine Darstellung des Seitenverhältnisses
    $maxB = 44; $maxH = 30; $s = min($maxB / $b, $maxH / $h); $w = round($b * $s, 1); $hh = round($h * $s, 1);
    return '<svg class="bl-format-svg" viewBox="0 0 48 34" width="48" height="34" aria-hidden="true"><rect class="bl-format-rect" x="' . (24 - $w / 2) . '" y="' . (17 - $hh / 2) . '" width="' . $w . '" height="' . $hh . '" rx="2.5" stroke-width="1"/></svg>';
};
$kostenJson = json_encode(array_map(static fn ($c) => round($c, 4), $kostenCent));
$infoJson   = $info === null ? 'null' : json_encode($info + ['kosten_cent' => $info['breite'] && $info['hoehe'] && $info['format'] !== 'SVG' ? \App\Libraries\Ki\Kosten::vkCent(\App\Libraries\Bild\Bilder::anbieter('standard')->ekCent((int) $info['breite'], (int) $info['hoehe']), (float) $webseite['faktor']) : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$bilderJson = json_encode($bilder, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
// Beispielbilder der Stile (Stefan, 20.12.2026): statische Dateien unter public/assets/stile/, fehlt eine → Symbol
$stilBilder = ['foto' => 'photorealistic', 'illustration' => 'illustration', '3d' => '3d', 'minimal' => 'minimalistic', 'zeichnung' => 'drawing', 'aquarell' => 'watercolor', 'isometrisch' => 'isometric'];
$stilBild = static function (string $k) use ($stilBilder): ?string {
    if (! isset($stilBilder[$k])) { return null; }
    $voll = FCPATH . 'assets/stile/' . $stilBilder[$k] . '.webp';
    return is_file($voll) ? '/assets/stile/' . $stilBilder[$k] . '.webp?v=' . filemtime($voll) : null;
};
$sperreKnopf = ($sperre['art'] ?? 'frei') === 'frei' ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen';
?>
<main class="ki-seite bilder-seite" id="bilder-seite"
      data-darf-ki="<?= $darfKi ? '1' : '0' ?>" data-schreiben="<?= $schreiben ? '1' : '0' ?>" data-ki-aktiv="<?= $kiAktiv ? '1' : '0' ?>"
      data-lauf="<?= esc((string) ($aktiverLauf ?? ''), 'attr') ?>" data-gezeigt="<?= esc($lauf, 'attr') ?>" data-kosten="<?= esc($kostenJson, 'attr') ?>"
      data-ki-recht="<?= in_array('ki', $rechte, true) ? '1' : '0' ?>" data-haelt="<?= $haelt ? '1' : '0' ?>" data-sperre-knopf="<?= esc($sperreKnopf, 'attr') ?>" data-erschoepft="<?= $limit['erschoepft'] ? '1' : '0' ?>">
  <section class="ki-links" aria-label="Bild erstellen oder bearbeiten">
    <div class="bl-ansicht" id="bl-erstellen"<?= $info !== null ? ' hidden' : '' ?>>
      <header class="ki-kopf"><div class="ki-kopf-zeile"><h2><?= $sparkles ?> Bild erstellen</h2></div></header>
      <div class="bl-inhalt">
        <form method="post" action="/bilder/erzeugen" id="bl-form-erzeugen" autocomplete="off">
          <?= csrf_field() ?>
          <label class="bl-label" for="bl-prompt">Was soll auf dem Bild zu sehen sein?</label>
          <p class="bl-hilfe">Beschreiben Sie das gewünschte Motiv. Berücksichtigen Sie beispielsweise Personen, Umgebung, Perspektive und Lichtverhältnisse.</p>
          <div class="ki-feld">
            <textarea name="prompt" id="bl-prompt" class="bl-textarea" rows="4" placeholder="Beschreiben Sie Ihr gewünschtes Bild möglichst genau …" maxlength="4000"<?= $darfKi ? '' : ' disabled' ?>><?= esc($vorgabe) ?></textarea>
            <button type="button" class="ikon ki-gross" id="bl-gross" data-tipp="Eingabefeld vergrößern" aria-label="Eingabefeld vergrößern"><?= $ikon('gross') ?></button>
          </div>
          <details class="bl-klapp">
            <summary>Beispiele für gute Bildbeschreibungen</summary>
            <div class="ki-beispiele bl-beispiele">
              <?php foreach ([
                  'Modernes Büro mit großen Fenstern, natürlichen Materialien und warmem Tageslicht, professionelle Architekturfotografie.',
                  'Freundlicher IT-Techniker bei der Arbeit in einem Serverraum, dezente blaue Beleuchtung, realistische Fotografie.',
                  'Minimalistischer abstrakter Hintergrund mit geometrischen Formen in Türkis und Dunkelblau.',
                  'Helles, freundliches Café mit Holztischen, Pflanzen und warmem Morgenlicht.',
                  'Hochwertige Produktfotografie vor einem neutralen Hintergrund mit weichen Schatten.',
              ] as $b): ?><button type="button" data-beispiel="<?= esc($b, 'attr') ?>"><?= esc($b) ?></button><?php endforeach; ?>
            </div>
          </details>

          <div class="bl-label">Bildstil</div>
          <div class="bl-kacheln bl-stile" role="radiogroup" aria-label="Bildstil">
            <?php foreach ($stile as $k => [$name, , $tipp]): ?>
              <?php $bildUrl = $stilBild($k); ?>
              <label class="bl-kachel bl-stil"<?= $bildUrl !== null ? ' data-beschreibung="' . esc($tipp, 'attr') . '"' : ' data-tipp="' . esc($tipp, 'attr') . '"' ?>><input type="radio" name="stil" value="<?= $k ?>"<?= $k === 'auto' ? ' checked' : '' ?>><span class="bl-stil-bild"><?php if ($bildUrl !== null): ?><img src="<?= esc($bildUrl, 'attr') ?>" alt="" width="84" height="56" loading="lazy" decoding="async" onerror="this.remove()"><?php endif; ?><?= $ikon('stil-' . $k, $k === 'auto' ? 30 : 22) ?></span><span class="bl-stil-name"><?= esc($name) ?></span></label>
            <?php endforeach; ?>
          </div>
          <details class="bl-klapp">
            <summary>Individuelle Stilvorgaben (optional)</summary>
            <textarea name="stilvorgabe" id="bl-stilvorgabe" class="bl-textarea klein" rows="2" maxlength="2000" placeholder="Beispielsweise warme Erdtöne, natürliches Licht, dezente Farben, keine Comic-Optik."<?= $darfKi ? '' : ' disabled' ?>></textarea>
            <p class="bl-hilfe">Ergänzt den gewählten Bildstil und gilt nur für diese Bildgenerierung.<?php if ($stilVorlage !== ''): ?> <button type="button" class="le-link" id="bl-vorlage" data-vorlage="<?= esc($stilVorlage, 'attr') ?>">Gespeicherte Vorlage der Website übernehmen</button><?php endif; ?></p>
          </details>

          <div class="bl-label">Bildformat</div>
          <div class="bl-kacheln bl-formate" role="radiogroup" aria-label="Bildformat">
            <?php foreach ($formate as $k => [$b, $h]): [$name, $ratio, $tipp] = $formatTexte[$k]; ?>
              <label class="bl-kachel bl-format" data-tipp="<?= esc($tipp, 'attr') ?>"><input type="radio" name="format" value="<?= $k ?>"<?= $k === 'quer' ? ' checked' : '' ?>><?= $formatSvg($b, $h) ?><span><?= esc($name) ?></span><small><?= $ratio ?> · <?= $b ?> × <?= $h ?></small></label>
            <?php endforeach; ?>
          </div>

          <div class="bl-label">Anzahl der Varianten</div>
          <div class="bl-segment" role="radiogroup" aria-label="Anzahl der Varianten">
            <?php for ($i = 1; $i <= 4; $i++): ?><label><input type="radio" name="anzahl" value="<?= $i ?>"<?= $i === 1 ? ' checked' : '' ?>><span><?= $i ?></span></label><?php endfor; ?>
          </div>
          <p class="bl-hilfe">Erstellen Sie mehrere Varianten und wählen Sie anschließend Ihr bevorzugtes Bild aus.</p>

          <label class="bl-label" for="bl-dateiname">Dateiname (optional)</label>
          <div class="bl-dateiname"><input name="dateiname" id="bl-dateiname" placeholder="Automatisch vergeben" maxlength="60" data-tipp="Gespeichert wird im Ordner bilder/ der Website"><span class="bl-endung">.webp</span></div>
          <input type="hidden" name="ueberschreiben" value="0">
          <?php if (count($stufen) > 1): ?>
            <label class="bl-label" for="bl-stufe">Modell</label><select name="stufe" id="bl-stufe" class="bl-select"><?php foreach ($stufen as $s): ?><option value="<?= esc($s, 'attr') ?>"><?= $s === 'gruendlich' ? 'Gründlich' : 'Standard' ?></option><?php endforeach; ?></select>
          <?php else: ?><input type="hidden" name="stufe" value="<?= esc($stufen[0] ?? 'standard', 'attr') ?>"><?php endif; ?>
        </form>
      </div>
    </div>

    <div class="bl-ansicht" id="bl-bearbeiten"<?= $info === null ? ' hidden' : '' ?>>
      <header class="ki-kopf">
        <button type="button" class="le-link bl-zurueck" id="bl-zurueck"><?= $ikon('zurueck', 15) ?> Zurück zur Galerie</button>
        <div class="ki-kopf-zeile"><h2><?= $sparkles ?> Bild bearbeiten</h2></div>
      </header>
      <div class="bl-inhalt" id="bl-bearbeiten-inhalt"></div>
    </div>

    <div class="ki-eingabe bl-fuss">
      <div class="ki-fuss">
        <a class="tipps-knopf" href="/tipps" data-tipp="Tipps zur Verwendung der Bilderverwaltung" aria-label="Tipps"><?= $ikon('tipps', 18) ?></a>
        <div class="ki-mitte">
          <details class="menue-verbrauch oben">
            <summary data-tipp="KI-Verbrauch in diesem Monat"><span id="ki-stand-text"><?= esc($stand['verbraucht']) ?><?= $stand['limit'] !== null ? ' / ' . esc($stand['limit']) : '' ?></span>
              <?php if ($stand['prozent'] !== null): ?><span class="ki-balken" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $stand['prozent'] ?>" aria-label="Anteil am Monatslimit"><span class="<?= $stand['prozent'] >= 90 ? 'rot' : ($stand['prozent'] >= 75 ? 'orange' : '') ?>" style="width:<?= (int) $stand['prozent'] ?>%"></span></span><?php endif; ?>
            </summary>
            <div class="menue" id="ki-stand-menue">
              <dl>
                <dt>Abrechnungsmonat</dt><dd data-stand="monat"><?= esc($stand['monat']) ?></dd>
                <dt>Bisheriger Verbrauch</dt><dd data-stand="verbraucht"><?= esc($stand['verbraucht']) ?></dd>
                <?php if ($stand['limit'] !== null): ?><dt>Verfügbar</dt><dd data-stand="frei"><?= esc((string) $stand['frei']) ?></dd><dt>Monatslimit</dt><dd data-stand="limit"><?= esc($stand['limit']) ?></dd><?php else: ?><dt>Monatslimit</dt><dd>unbegrenzt</dd><?php endif; ?>
              </dl>
              <a class="menue-eintrag" href="/verbrauch">Detaillierte Verbrauchsübersicht</a>
            </div>
          </details>
        </div>
        <span class="bl-kosten" id="bl-kosten" data-tipp="Geschätzte Kosten nach der tatsächlichen Preisliste des Bildanbieters"></span>
        <button class="knopf primaer ki-start" type="submit" form="bl-form-erzeugen" id="bl-start" data-tipp="Strg + Enter" disabled><?= $sparkles ?> <span class="bl-start-text">Bild erstellen</span></button>
      </div>
      <div class="ki-hinweis mut" id="bl-hinweis"><?php if (! in_array('ki', $rechte, true)): ?>Für KI-Aufträge fehlt dieser Sitzung das Recht.<?php elseif ($kiAktiv): ?>Ein KI-Auftrag wird gerade bearbeitet.<?php elseif (! $haelt): ?>Zum Erstellen bitte zuerst „<?= esc($sperreKnopf) ?>“ auswählen.<?php elseif ($limit['erschoepft']): ?>Monatslimit erschöpft, Rücksetzung am Monatsersten.<?php endif; ?></div>
      <div class="ki-fehler" id="bl-fehler" hidden></div>
    </div>
  </section>

  <div class="griff ki-griff" id="bl-griff" title="Spaltenbreite ziehen · Doppelklick: Vorgabe" role="separator" aria-orientation="vertical"></div>

  <section class="ki-rechts" aria-label="Bilder">
    <div class="bl-rechts" id="bl-galerie-ansicht"<?= $info !== null ? ' hidden' : '' ?>>
      <div class="ki-werkzeuge bl-werkzeuge">
        <h3 class="bl-titel">Bilder der Website <span class="mut" id="bl-anzahl"></span></h3>
        <div class="ki-werkzeuge-rechts bl-galerie-werkzeuge">
          <label class="bl-suche"><?= $ikon('suche', 15) ?><input type="search" id="bl-suche" placeholder="Suchen …" aria-label="Bilder suchen"></label>
          <select id="bl-sortierung" class="bl-select" aria-label="Sortierung" data-tipp="Sortierung">
            <option value="neu">Neueste zuerst</option><option value="alt">Älteste zuerst</option><option value="az">Dateiname A–Z</option><option value="za">Dateiname Z–A</option><option value="gross">Dateigröße</option>
          </select>
          <select id="bl-filter" class="bl-select" aria-label="Filter" data-tipp="Filter">
            <option value="alle">Alle Bilder</option><option value="ki">KI-generiert</option><option value="ki_bearbeitet">KI-bearbeitet</option><option value="hochgeladen">Hochgeladen</option><option value="entwurf">Entwürfe</option>
          </select>
          <?php if ($schreiben): ?><button type="button" class="knopf klein bl-hochladen" id="bl-hochladen"><?= $ikon('hochladen', 15) ?> Hochladen</button><input type="file" id="bl-datei" accept="image/*,.svg" multiple hidden><input type="file" id="bl-datei-ersetzen" accept="image/*,.svg" hidden><?php endif; ?>
        </div>
      </div>
      <div class="bl-auswahlleiste" id="bl-auswahlleiste" hidden>
        <strong id="bl-auswahl-text">0 Bilder ausgewählt</strong>
        <button type="button" class="le-link" id="bl-auswahl-aufheben">Auswahl aufheben</button>
        <button type="button" class="knopf primaer klein" id="bl-auswahl-verwenden"><?= $sparkles ?> Auf Website verwenden</button>
      </div>
      <div class="bl-upload-stand" id="bl-upload-stand" hidden></div>
      <?php if ($schreiben): ?><div class="bl-ablage" id="bl-ablage" hidden aria-hidden="true"><div><?= $ikon('hochladen', 36) ?><p id="bl-ablage-text">Bilder hier ablegen, um sie hochzuladen</p></div></div><?php endif; ?>
      <div class="bl-galerie-flaeche" id="bl-galerie" tabindex="-1"></div>
    </div>

    <div class="bl-rechts" id="bl-vorschau-ansicht"<?= $info === null ? ' hidden' : '' ?>>
      <div class="ki-werkzeuge bl-werkzeuge">
        <span class="bl-titel bl-vorschau-name" id="bl-vorschau-name"></span>
        <nav class="bl-nav" id="bl-nav" aria-label="Bild wechseln" hidden>
          <button type="button" class="ikon" data-nav="-1" data-tipp="Vorheriges Bild (Pfeil links)" aria-label="Vorheriges Bild"><?= $ikon('links', 18) ?></button><span id="bl-nav-text"></span><button type="button" class="ikon" data-nav="1" data-tipp="Nächstes Bild (Pfeil rechts)" aria-label="Nächstes Bild"><?= $ikon('rechts', 18) ?></button>
        </nav>
        <nav class="umschalter klein" id="bl-ansichten" aria-label="Darstellung" hidden>
          <button type="button" data-ansicht="ergebnis" class="aktiv" data-tipp="Das bearbeitete Bild">Ergebnis</button><button type="button" data-ansicht="original" id="bl-ansicht-original">Original</button><button type="button" data-ansicht="vergleich" data-tipp="Beide Bilder übereinander mit verschiebbarem Trennregler">Vergleich</button>
        </nav>
        <div class="ki-werkzeuge-rechts">
          <button type="button" class="ikon" data-zoom="aus" data-tipp="Bild verkleinern" aria-label="Bild verkleinern"><?= $ikon('zoomaus') ?></button>
          <button type="button" class="bl-zoom-wert" id="bl-zoom-wert" data-zoom-wert data-tipp="Bild in Originalgröße anzeigen">100 %</button>
          <button type="button" class="ikon" data-zoom="ein" data-tipp="Bild vergrößern" aria-label="Bild vergrößern"><?= $ikon('zoomein') ?></button>
          <button type="button" class="ikon" data-zoom="original" data-tipp="Bild in Originalgröße anzeigen" aria-label="Originalgröße"><?= $ikon('original') ?></button>
          <button type="button" class="ikon" data-zoom="einpassen" data-tipp="Bild auf die verfügbare Fläche vergrößern oder verkleinern" aria-label="Einpassen"><?= $ikon('einpassen') ?></button>
          <button type="button" class="ikon" id="bl-vollbild" data-tipp="Bild im Vollbild anzeigen" aria-label="Vollbild"><?= $ikon('gross') ?></button>
          <a class="ikon" id="bl-download" href="#" download data-tipp="Bild herunterladen" aria-label="Bild herunterladen"><?= $ikon('download') ?></a>
          <button type="button" class="ikon" id="bl-vorschau-mehr" data-tipp="Weitere Bildaktionen" aria-label="Weitere Bildaktionen"><?= $ikon('mehr') ?></button>
          <button type="button" class="knopf primaer klein" id="bl-vorschau-verwenden"><?= $sparkles ?> Auf Website verwenden</button>
        </div>
      </div>
      <div class="bl-buehne" id="bl-buehne"><div class="bl-leinwand" id="bl-leinwand">
        <div class="bl-bildwrap" id="bl-bildwrap">
          <img id="bl-vorschau-bild" alt="" draggable="false">
          <div class="bl-vergleich" id="bl-vergleich" hidden>
            <img id="bl-vergleich-bild" alt="" draggable="false">
            <span class="bl-vergleich-label links" id="bl-vergleich-label-links">Original</span><span class="bl-vergleich-label rechts">Ergebnis</span>
            <div class="bl-vergleich-griff" id="bl-vergleich-griff" role="slider" tabindex="0" aria-label="Trennregler zwischen Original und Ergebnis" aria-valuemin="0" aria-valuemax="100" aria-valuenow="50"><span>‹ ›</span></div>
          </div>
        </div>
        <div class="bl-nebenbild" id="bl-nebenbild" hidden><img id="bl-neben-bild" alt="" draggable="false"><span class="bl-vergleich-label links" id="bl-neben-label">Original</span></div>
      </div></div>
    </div>

    <div class="bl-rechts" id="bl-varianten-ansicht" hidden>
      <div class="ki-werkzeuge bl-werkzeuge">
        <h3 class="bl-titel">Wählen Sie Ihr bevorzugtes Bild <span class="mut" id="bl-varianten-anzahl"></span></h3>
        <div class="ki-werkzeuge-rechts"><button type="button" class="le-link" id="bl-varianten-zurueck"><?= $ikon('zurueck', 14) ?> Zur Galerie</button></div>
      </div>
      <p class="bl-hilfe bl-varianten-hinweis">Übernommene Bilder wandern in die Galerie. Nicht übernommene Entwürfe bleiben unter „Entwürfe“ erreichbar, bis Sie sie verwerfen.</p>
      <div class="bl-galerie-flaeche bl-varianten" id="bl-varianten"></div>
    </div>
  </section>

  <dialog id="bild-gross" class="bild-gross"><img alt=""><form method="dialog"><button class="knopf klein">Schließen</button></form></dialog>
  <dialog id="bl-dialog-name" class="bl-dialog"><form method="dialog"><h4 id="bl-dialog-name-titel">Umbenennen</h4><p class="mut klein" id="bl-dialog-name-text"></p><input id="bl-dialog-name-feld" maxlength="120" required><menu><button value="abbrechen" class="knopf klein still">Abbrechen</button><button value="ok" class="knopf klein primaer" id="bl-dialog-name-ok">Übernehmen</button></menu></form></dialog>
  <dialog id="bl-dialog-frage" class="bl-dialog"><form method="dialog"><h4 id="bl-dialog-frage-titel"></h4><p id="bl-dialog-frage-text"></p><menu><button value="abbrechen" class="knopf klein still">Abbrechen</button><button value="ok" class="knopf klein primaer" id="bl-dialog-frage-ok">Ja</button></menu></form></dialog>
  <div class="bk-menue" id="bk-menue" hidden role="menu"></div>
  <script type="application/json" id="bl-daten"><?= str_replace('</', '<\/', $bilderJson) ?></script>
  <script type="application/json" id="bl-info"><?= str_replace('</', '<\/', $infoJson) ?></script>
</main>
<style>body{overflow:hidden}</style>
<script src="/assets/spalten.js?v=<?= filemtime(FCPATH . 'assets/spalten.js') ?>"></script>
<script src="/assets/galerie.js?v=<?= filemtime(FCPATH . 'assets/galerie.js') ?>"></script>
<script src="/assets/bildzoom.js?v=<?= filemtime(FCPATH . 'assets/bildzoom.js') ?>"></script>
<script src="/assets/bilder.js?v=<?= filemtime(FCPATH . 'assets/bilder.js') ?>"></script>
</body>
</html>
