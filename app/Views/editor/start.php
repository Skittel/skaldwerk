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
    ['/vorschau', 'vorschau', 'Vorschau', 'Prüfen Sie Ihre Website auf unterschiedlichen Bildschirmgrößen.', true],
    ['/verlauf', 'verlauf', 'Verlauf', 'Vergleichen Sie Änderungen und stellen Sie frühere Arbeitsstände wieder her.', true],
    ['/vorschauen', 'vorschauen', 'Kundenvorschau', 'Teilen Sie den aktuellen Arbeitsstand über einen zeitlich begrenzten Link.', in_array('vorschau_kunde', $rechte, true)],
];
$monatName = Format::monatsname((int) date('n'));
?>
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
  <section class="st-geraete" id="st-geraete" aria-label="Aktueller Arbeitsstand auf drei Bildschirmgrößen">
    <?php foreach (['desktop', 'tablet', 'mobil'] as $k): [$b, $h, $name] = $ansichten[$k]; ?>
      <a class="st-geraet st-<?= $k ?>" href="/vorschau?ansicht=<?= $k ?>" data-tipp="<?= esc($name . ' · ' . $b . ' × ' . $h . ' – in der Vorschau öffnen', 'attr') ?>" aria-label="<?= esc($name . '-Ansicht in der Vorschau öffnen', 'attr') ?>">
        <span class="vs-geraet vs-<?= $k ?>" style="--b:<?= $b ?>px;--h:<?= $h ?>px"><iframe src="<?= esc($vorschauUrl, 'attr') ?>" width="<?= $b ?>" height="<?= $h ?>" tabindex="-1" aria-hidden="true" loading="eager" title="<?= esc($name) ?>" sandbox="allow-same-origin"></iframe><span class="st-lupe" aria-hidden="true"><?= Ikonen::svg('lupe', 22) ?></span></span>
        <span class="st-geraet-name"><?= Ikonen::svg($k, 15) ?> <?= esc($name) ?></span>
      </a>
    <?php endforeach; ?>
    <p class="st-stand mut klein">Arbeitsstand vom <?= esc(Format::datum($zahlen['geaendert_am'], true, $sprache)) ?> · Klick öffnet die Vorschau in der jeweiligen Ansicht</p>
  </section>
  <?php endif; ?>

  <div class="st-spalten">
    <section class="st-links" aria-labelledby="st-tun">
      <h3 id="st-tun">Was möchten Sie tun?</h3>
      <div class="st-karten">
        <?php foreach ($karten as [$href, $ikon, $titel, $text, $zeigen]): if (! $zeigen) { continue; } ?>
          <a class="sw-karte st-karte st-karte-<?= $ikon ?>" href="<?= $href ?>">
            <span class="st-ikon"><?= Ikonen::svg($ikon, 20) ?></span>
            <span class="st-karte-text"><strong><?= esc($titel) ?></strong><span class="mut"><?= esc($text) ?></span></span>
            <span class="st-pfeil" aria-hidden="true"><?= Ikonen::svg('pfeil-rechts', 16) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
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
          <p class="mut klein"><?= esc(Format::prozent((float) $limit['prozent'], 2)) ?> verbraucht</p>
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
</main>
<script src="/assets/start.js?v=<?= filemtime(FCPATH . 'assets/start.js') ?>"></script>
</body>
</html>
