<?= view('editor/kopf', ['seite' => 'start']) ?>
<?php
/** Startseite (UI-Auftrag Phase 8, 20.12.2026, §61–§69) */
use App\Libraries\Format;
use App\Libraries\Ikonen;
use App\Libraries\Verlauf;

$sprache = $webseite['sprache'] ?? 'de';
$vorname = explode(' ', trim((string) $sitzung['benutzer_name']))[0] ?? '';
$anrede  = $vorname !== '' ? ', ' . $vorname : '';
$karten  = [ // href, Icon, Titel, Text, sichtbar (§65) – gleiche Rechte wie die Hauptnavigation
    ['/ki', 'ki', 'KI-Assistent', 'Beschreiben Sie in eigenen Worten, was an Ihrer Website erstellt oder geändert werden soll.', in_array('ki', $rechte, true)],
    ['/bilder', 'bilder', 'Bilder', 'Erstellen, bearbeiten und verwalten Sie Bilder für Ihre Website.', true],
    ['/dateien', 'editor', 'Editor', 'Bearbeiten Sie Dateien, HTML, CSS und JavaScript direkt.', true],
    ['/vorschau', 'vorschau', 'Visueller Editor', 'Sehen Sie Ihre Website auf verschiedenen Geräten und ändern Sie einzelne Elemente direkt oder mit der KI.', true],
    ['/verlauf', 'verlauf', 'Verlauf', 'Vergleichen Sie Änderungen und stellen Sie frühere Arbeitsstände wieder her.', true],
    ['/vorschauen', 'vorschauen', 'Kundenvorschau', 'Teilen Sie den aktuellen Arbeitsstand über einen zeitlich begrenzten Link.', in_array('vorschau_kunde', $rechte, true)],
];
$monatName = Format::monatsname((int) date('n'));
?>
<?php ob_start(); ?>
  <section class="sw-karte st-aktivitaeten" aria-labelledby="st-letzte">
    <h3 id="st-letzte">Letzte Aktivitäten</h3>
    <?php if ($letzte === []): ?>
      <p class="sw-leer">Hier erscheinen die Änderungen an Ihrer Website, sobald Sie mit der Bearbeitung begonnen haben.</p>
    <?php else: ?>
    <ul class="st-liste">
      <?php foreach ($letzte as $s): $typ = Verlauf::typ($s); ?>
        <li>
          <a href="/verlauf?s=<?= (int) $s['id'] ?>" class="st-eintrag">
            <span class="st-typ st-typ-<?= $typ ?>" data-tipp="<?= esc(Verlauf::typName($s), 'attr') ?>"><?= Ikonen::svg(Verlauf::ikon($s), 15) ?></span>
            <span class="st-eintrag-titel"><?= esc(Verlauf::titel($s)) ?></span>
            <span class="mut st-eintrag-wer"><?= esc(Verlauf::akteur($s, $zugaenge, $verwaltungName)) ?></span>
            <time class="mut nowrap" datetime="<?= esc(substr((string) $s['zeit'], 0, 16), 'attr') ?>" title="<?= esc(Format::datum($s['zeit'], true, $sprache), 'attr') ?>"><?= esc(Format::relativ($s['zeit'], $sprache)) ?></time>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
    <p><a class="sw-pfeil-link" href="/verlauf">Gesamten Verlauf anzeigen</a></p>
    <?php endif; ?>
  </section>
<?php $aktivitaeten = ob_get_clean(); ?>
<main class="sw-seite st-seite" id="st-seite" style="--sw-max:1280px">
  <header class="st-gruss">
    <?php if (! $bearbeitet): ?>
      <h2>Willkommen bei Skaldwerk<?= esc($anrede) ?>.</h2>
      <p class="mut">Ihre Website <strong><?= esc($webseite['name']) ?></strong> ist eingerichtet. Beginnen Sie mit dem KI-Assistenten oder erstellen Sie Ihre Website direkt im Editor.</p>
    <?php else: ?>
      <h2>Willkommen zurück<?= esc($anrede) ?>.</h2>
      <p class="mut">Hier finden Sie den aktuellen Entwicklungsstand Ihrer Website <strong><?= esc($webseite['name']) ?></strong> und einen Überblick über die letzten Änderungen.</p>
    <?php endif; ?>
  </header>

  <?php if ($vorschauUrl): ?>
  <section class="st-geraete" aria-label="Aktueller Arbeitsstand auf drei Bildschirmgrößen">
    <div class="st-geraete-reihe" id="st-geraete">
    <?php foreach (['desktop', 'tablet', 'mobil'] as $k): [$b, $h, $name] = $ansichten[$k]; ?>
      <a class="st-geraet st-<?= $k ?>" href="/vorschau?ansicht=<?= $k ?>" data-tipp="<?= esc($name . ' · ' . $b . ' × ' . $h . ' – im Visuellen Editor öffnen', 'attr') ?>" aria-label="<?= esc($name . '-Ansicht in der Vorschau öffnen', 'attr') ?>">
        <span class="vs-geraet vs-<?= $k ?>" style="--b:<?= $b ?>px;--h:<?= $h ?>px"><iframe src="<?= esc($vorschauUrl, 'attr') ?>" width="<?= $b ?>" height="<?= $h ?>" tabindex="-1" aria-hidden="true" loading="eager" title="<?= esc($name) ?>" sandbox="allow-same-origin"></iframe><span class="st-lupe" aria-hidden="true"><?= Ikonen::svg('lupe', 22) ?></span></span>
        <span class="st-geraet-name"><?= Ikonen::svg($k, 15) ?> <?= esc($name) ?> <span class="mut">· <?= $b ?> × <?= $h ?></span></span>
      </a>
    <?php endforeach; ?>
    </div>
    <p class="st-stand mut klein">Arbeitsstand vom <?= esc(Format::datum($zahlen['geaendert_am'], true, $sprache)) ?> · Klick öffnet den Visuellen Editor in der jeweiligen Ansicht</p>
  </section>
  <?php endif; ?>

  <div class="st-spalten">
    <section class="st-links" aria-labelledby="st-tun">
      <h3 id="st-tun">Was möchten Sie tun?</h3>
      <div class="st-karten">
        <?php foreach ($karten as [$href, $ikon, $titel, $text, $zeigen]): if (! $zeigen) { continue; } ?>
          <?php if ($ikon === 'vorschau'): // Vorschau & Bearbeitung (K1 §3.6): zwei Zugänge, „Mit KI bearbeiten“ startet nur die Elementauswahl ?>
          <div class="sw-karte st-karte st-karte-vorschau st-karte-doppel">
            <span class="st-ikon"><?= Ikonen::svg($ikon, 20) ?></span>
            <span class="st-karte-text"><strong><?= esc($titel) ?></strong><span class="mut"><?= esc($text) ?></span>
              <span class="st-karte-links"><a class="knopf klein" href="/vorschau">Visuellen Editor öffnen</a><?php if (in_array('ki', $rechte, true)): ?><a class="knopf klein primaer" href="/vorschau?ki=1" data-tipp="Öffnet die Vorschau und startet die Elementauswahl – es wird noch kein KI-Auftrag ausgelöst"><?= Ikonen::svg('cursor-ki', 14) ?> Mit KI bearbeiten</a><?php endif; ?></span>
            </span>
          </div>
          <?php else: ?>
          <a class="sw-karte st-karte st-karte-<?= $ikon ?>" href="<?= $href ?>">
            <span class="st-ikon"><?= Ikonen::svg($ikon, 20) ?></span>
            <span class="st-karte-text"><strong><?= esc($titel) ?></strong><span class="mut"><?= esc($text) ?></span></span>
            <span class="st-pfeil" aria-hidden="true"><?= Ikonen::svg('pfeil-rechts', 16) ?></span>
          </a>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
      <?php /* Letzte Aktivitäten direkt unter den Schnellzugriffen (K1 §3.4) */ ?>
      <?= $aktivitaeten ?>
    </section>
    <aside class="st-rechts">
      <section class="sw-karte st-info">
        <h3>Aktueller Arbeitsstand</h3>
        <p class="st-gross"><?= Format::anzahl((int) $zahlen['dateien'], 'Datei', 'Dateien') ?> · <?= esc(Format::bytes((int) $zahlen['bytes'])) ?></p>
        <?php if ($zahlen['seiten'] || $zahlen['bilder']): ?><p class="mut klein"><?= Format::anzahl((int) $zahlen['seiten'], 'HTML-Seite', 'HTML-Seiten') ?> · <?= Format::anzahl((int) $zahlen['bilder'], 'Bild', 'Bilder') ?></p><?php endif; ?>
        <dl class="sw-dl st-dl">
          <div><dt>Letzte Änderung</dt><dd><?= $letzter ? esc(Format::datum($letzter['zeit'], true, $sprache)) : '–' ?></dd></div>
          <div><dt>Benutzer</dt><dd><?= $letzter ? esc(Verlauf::akteur($letzter, $zugaenge, $verwaltungName)) : '–' ?></dd></div>
        </dl>
        <?php
          // Bearbeitungsstatus (K1 §3.5) aus Sperre und Rechten – nicht aus der letzten gespeicherten Änderung
          if (! in_array('bearbeiten', $rechte, true)) { $st = ['', 'Sie besitzen ausschließlich Leserechte.']; }
          elseif ($haelt) { $st = ['gruen', 'Sie bearbeiten diese Website.']; }
          elseif ($sperre['art'] === 'api_zugang') { $st = ['orange', 'Ein externer API-Zugang bearbeitet diese Website' . ($apiAktiv ? ' („' . $apiAktiv['bemerkung'] . '“)' : '') . '.']; }
          elseif ($sperre['art'] === 'sitzung') { $st = ['orange', $sperre['inhaber'] . ' bearbeitet diese Website.']; }
          else { $st = ['gruen', 'Die Bearbeitung ist frei.']; }
        ?>
        <p class="st-bearbeitung"><span class="sw-status <?= $st[0] ?>"><?= esc($st[1]) ?></span></p>
        <p><a class="sw-pfeil-link" href="#" data-projektinfo>Projektinformationen</a></p>
      </section>
      <section class="sw-karte st-info">
        <h3>KI-Verbrauch im <?= esc($monatName) ?></h3>
        <?php if ($limit['limit'] === null): ?>
          <p class="st-gross"><?= esc(Format::euro($limit['verbraucht'])) ?></p>
          <p class="mut klein">Kein Monatslimit · <?= Format::anzahl((int) $monat['laeufe'], 'KI-Auftrag', 'KI-Aufträge') ?></p>
        <?php else: ?>
          <p class="st-gross"><?= esc(Format::euro($limit['verbraucht'])) ?> <span class="mut">von <?= esc(Format::euro((float) $limit['limit'])) ?></span></p>
          <?= view('editor/_verbrauch_balken', ['prozent' => $limit['prozent'], 'klasse' => '', 'label' => 'Anteil am Monatslimit']) ?>
          <p class="mut klein"><?= esc(Format::prozent((float) $limit['prozent'], 1)) ?> verbraucht</p>
          <p class="mut klein"><?= esc(Format::euro((float) $limit['frei'])) ?> verfügbar · <?= Format::anzahl((int) $monat['laeufe'], 'KI-Auftrag', 'KI-Aufträge') ?></p>
        <?php endif; ?>
        <p><a class="sw-pfeil-link" href="/verbrauch">Verbrauch anzeigen</a></p>
      </section>
      <?php if ($freigaben !== null): ?>
      <section class="sw-karte st-info">
        <h3>Freigaben und Zugänge</h3>
        <ul class="st-freigaben">
          <?php if ($freigaben['vorschauen'] !== null): ?><li><a href="/vorschauen"><?= Ikonen::svg('vorschauen', 15) ?> <?= Format::anzahl($freigaben['vorschauen'], 'aktive Kundenvorschau', 'aktive Kundenvorschauen') ?></a></li><?php endif; ?>
          <?php if ($freigaben['zugaenge'] !== null): ?><li<?= $freigaben['zugaenge'] > 0 ? ' class="hervor"' : '' ?>><a href="/zugaenge"><?= Ikonen::svg('zugaenge', 15) ?> <?= Format::anzahl($freigaben['zugaenge'], 'aktiver API-Zugang', 'aktive API-Zugänge') ?></a><?= $freigaben['zugaenge'] > 0 ? ' <span class="sw-status gruen klein">heute aktiv</span>' : '' ?></li><?php endif; ?>
        </ul>
      </section>
      <?php endif; ?>
    </aside>
  </div>

</main>
<script src="/assets/start.js?v=<?= filemtime(FCPATH . 'assets/start.js') ?>"></script>
</body>
</html>
