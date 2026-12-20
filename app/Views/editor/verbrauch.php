<?= view('editor/kopf', ['seite' => 'verbrauch']) ?>
<?php
/** KI-Verbrauch (UI-Auftrag Phase 7, 20.12.2026, §52–§60): tarifneutrale Informationsseite, nur vorhandene Werte. */
use App\Libraries\Format;
use App\Libraries\Ikonen;

$sprache = $webseite['sprache'] ?? 'de';
$akt = $aktuell; $t = $technik; $l = $limit;
$unbegrenzt = $l['limit'] === null;
$hist = array_reverse($monate); // älteste zuerst für Diagramm und Tabelle
$max  = max(1.0, ...array_map(static fn ($m) => (float) $m['vk_cent'], $hist));
$csvBasis = '/verbrauch/csv?art=auftraege';
?>
<main class="sw-seite vb-seite" id="vb-seite" style="--sw-max:1280px" data-filter="<?= esc(json_encode($filter), 'attr') ?>">
  <header class="sw-intro">
    <h2>KI-Verbrauch</h2>
    <p class="mut">Übersicht der KI-Nutzung und des bisherigen Verbrauchs dieser Website. Berücksichtigt werden alle Benutzer und API-Zugänge.</p>
  </header>

  <section class="vb-kennzahlen" aria-label="Kennzahlen <?= esc($akt['name'], 'attr') ?>">
    <article class="sw-karte vb-kpi">
      <h3>Monatsverbrauch</h3>
      <p class="vb-wert"><?= esc(Format::euro($l['verbraucht'])) ?></p>
      <p class="mut klein"><?= esc($akt['name']) ?></p>
    </article>
    <article class="sw-karte vb-kpi">
      <h3>Monatslimit</h3>
      <p class="vb-wert"><?= $unbegrenzt ? 'Unbegrenzt' : esc(Format::euro((float) $l['limit'])) ?></p>
      <p class="mut klein"><?= $unbegrenzt ? 'Für diese Website ist kein Monatslimit hinterlegt.' : 'Wird am ' . esc(Format::datum($l['reset'], false, $sprache)) . ' zurückgesetzt.' ?></p>
    </article>
    <article class="sw-karte vb-kpi">
      <h3>Noch verfügbar</h3>
      <?php if ($unbegrenzt): ?><p class="vb-wert mut">–</p><p class="mut klein">Kein Limit, kein Restbetrag.</p>
      <?php else: ?><p class="vb-wert<?= $l['erschoepft'] ? ' rot' : '' ?>"><?= esc(Format::euro((float) $l['frei'])) ?></p><p class="mut klein"><?= $l['erschoepft'] ? 'Limit erreicht' : esc(Format::prozent(max(0.0, 100 - (float) $l['prozent']), 1)) . ' verfügbar' ?></p><?php endif; ?>
    </article>
    <article class="sw-karte vb-kpi">
      <h3>KI-Aufträge</h3>
      <p class="vb-wert"><?= (int) $akt['laeufe'] ?></p>
      <p class="mut klein"><?= $akt['bilder'] ? 'Davon ' . Format::anzahl($akt['bilder'], 'Bildauftrag', 'Bildaufträge') : 'Keine Bildaufträge' ?><?= $t['fehlgeschlagen'] ? ' · ' . Format::anzahl($t['fehlgeschlagen'], 'fehlgeschlagener Auftrag', 'fehlgeschlagene Aufträge') . ' (kostenfrei)' : '' ?></p>
    </article>
  </section>
  <?php if (! $unbegrenzt): ?>
  <div class="vb-balken"><?= view('editor/_verbrauch_balken', ['prozent' => $l['prozent'], 'klasse' => 'gross', 'label' => 'Anteil am Monatslimit']) ?><span class="mut klein"><?= esc(Format::euro($l['verbraucht'])) ?> von <?= esc(Format::euro((float) $l['limit'])) ?></span></div>
  <?php endif; ?>
  <p class="mut klein vb-hinweis">Der angezeigte Verbrauch wird auf Grundlage der für Ihre Website hinterlegten Konditionen berechnet. Die tatsächliche Abrechnung richtet sich nach Ihrem vereinbarten Tarif. Alle Beträge verstehen sich netto zuzüglich der jeweils geltenden gesetzlichen Umsatzsteuer.</p>

  <section class="sw-karte vb-historie">
    <div class="vb-kopfzeile"><h3>Verbrauch nach Monaten</h3><a class="knopf klein" href="/verbrauch/csv?art=monate"><?= Ikonen::svg('herunter-csv', 14) ?> Monatsübersicht als CSV</a></div>
    <?php if (count($hist) === 1 && $hist[0]['laeufe'] === 0): ?>
      <p class="sw-leer">In diesem Monat wurden noch keine kostenpflichtigen KI-Aufträge ausgeführt.</p>
    <?php endif; ?>
    <?php if (count($hist) < 2): ?>
      <?php if (! (count($hist) === 1 && $hist[0]['laeufe'] === 0)): ?><p class="mut klein">Das Diagramm erscheint, sobald Verbrauchswerte aus mindestens zwei Monaten vorliegen.</p><?php endif; ?>
    <?php else:
      $n = count($hist); $bw = $n <= 2 ? 72 : ($n <= 4 ? 60 : 48); $gap = 28; $links = 56; $breite = $links + $n * ($bw + $gap) + 16; $hoehe = 200; $oben = 28; $unten = 36; $plot = $hoehe - $oben - $unten;
      // Achse (K2 §11.1): „schöne“ Schrittweite 1·2·2,5·5·10 × 10^n Cent, Beschriftung je nach Schritt mit oder ohne Nachkommastellen
      $roh = max(1.0, $max) / 4; $mag = 10 ** floor(log10($roh)); $f = $roh / $mag;
      $schritt = ($f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 2.5 ? 2.5 : ($f <= 5 ? 5 : 10)))) * $mag;
      $top = max($schritt, ceil($max / $schritt) * $schritt); $schritte = (int) round($top / $schritt);
      $dez = $schritt >= 100 ? 0 : ($schritt >= 10 ? 1 : 2);
      $y = static fn (float $v) => $oben + $plot - ($v / $top) * $plot;
    ?>
    <figure class="vb-diagramm" aria-label="Säulendiagramm des Monatsverbrauchs">
      <svg viewBox="0 0 <?= $breite ?> <?= $hoehe ?>" width="<?= $breite ?>" height="<?= $hoehe ?>" role="img" class="vb-svg">
        <?php for ($i = 0; $i <= $schritte; $i++): $v = $top / $schritte * $i; ?>
          <line x1="<?= $links ?>" x2="<?= $breite - 8 ?>" y1="<?= round($y($v), 1) ?>" y2="<?= round($y($v), 1) ?>" class="vb-raster"/>
          <text x="<?= $links - 6 ?>" y="<?= round($y($v) + 4, 1) ?>" class="vb-achse" text-anchor="end"><?= esc(number_format($v / 100, $dez, ',', '.')) ?> €</text>
        <?php endfor; ?>
        <?php foreach ($hist as $i => $m): $x = $links + $gap / 2 + $i * ($bw + $gap); $h = max(0, $plot * ((float) $m['vk_cent'] / $top)); $yo = $oben + $plot - $h; ?>
          <g class="vb-saeule<?= $m['aktuell'] ? ' aktuell' : '' ?>" tabindex="0" data-tipp="<?= esc($m['name'] . ': ' . Format::euro($m['vk_cent']) . ' · ' . Format::anzahl($m['laeufe'], 'KI-Auftrag', 'KI-Aufträge') . ($m['bilder'] ? ', davon ' . $m['bilder'] . ' Bild' : ''), 'attr') ?>">
            <rect x="<?= $x ?>" y="<?= round($yo, 1) ?>" width="<?= $bw ?>" height="<?= round(max($h, $m['vk_cent'] > 0 ? 2 : 0), 1) ?>" rx="4" class="vb-balkenform"/>
            <rect x="<?= $x ?>" y="<?= $oben ?>" width="<?= $bw ?>" height="<?= $plot ?>" class="vb-treffer"/>
            <text x="<?= $x + $bw / 2 ?>" y="<?= round($yo - 6, 1) ?>" text-anchor="middle" class="vb-wertlabel"><?= esc(Format::euro($m['vk_cent'])) ?></text>
            <text x="<?= $x + $bw / 2 ?>" y="<?= $hoehe - 14 ?>" text-anchor="middle" class="vb-achse"><?= esc(mb_substr($m['name'], 0, 3) . '. ' . $m['von']->format('Y')) ?></text>
          </g>
        <?php endforeach; ?>
      </svg>
      <figcaption class="mut klein"><span class="vb-legende aktuell"></span> laufender Monat <span class="vb-legende"></span> abgeschlossene Monate – festgeschriebene Monate sind in der Tabelle gekennzeichnet, alle anderen Werte werden aus den Einzelaufträgen berechnet.</figcaption>
    </figure>
    <?php endif; ?>
    <?php if (! (count($hist) === 1 && $hist[0]['laeufe'] === 0)): ?>
    <table class="sw-tabelle vb-monate">
      <thead><tr><th>Monat</th><th class="zahl">KI-Aufträge</th><th class="zahl">Bildaufträge</th><th class="zahl">Verbrauch</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach (array_reverse($hist) as $m): ?>
        <tr<?= $m['aktuell'] ? ' class="aktuell"' : '' ?>><td><?= esc($m['name']) ?></td><td class="zahl"><?= (int) $m['laeufe'] ?></td><td class="zahl"><?= (int) $m['bilder'] ?></td><td class="zahl"><?= esc(Format::euro($m['vk_cent'])) ?></td>
          <td><?php if ($m['aktuell']): ?><span class="sw-status tuerkis klein" data-tipp="Aktueller Kalendermonat – die Werte ändern sich noch">Laufend</span>
            <?php elseif (! empty($m['festgeschrieben'])): ?><span class="sw-status gruen klein" data-tipp="Am <?= esc(Format::datum($m['festgeschrieben'], true, $sprache), 'attr') ?> dauerhaft festgeschrieben">Festgeschrieben</span>
            <?php else: ?><span class="sw-status klein" data-tipp="Abgeschlossener Monat, aus den Einzelaufträgen berechnet – wird nach der Karenzzeit festgeschrieben">Berechnet</span><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="sw-karte vb-monat">
    <div class="vb-kopfzeile">
      <h3><?= esc($akt['name']) ?></h3>
      <div class="vb-reiter" role="tablist">
        <button type="button" role="tab" class="aktiv" aria-selected="true" data-reiter="benutzer">Nach Benutzer</button>
        <button type="button" role="tab" aria-selected="false" data-reiter="auftraege">Einzelne Aufträge</button>
      </div>
    </div>
    <div class="vb-tafel" data-tafel="benutzer">
      <?php if ($akt['personen'] === []): ?><p class="sw-leer">In diesem Monat wurden noch keine kostenpflichtigen KI-Aufträge ausgeführt.</p>
      <?php else: ?>
      <table class="sw-tabelle">
        <thead><tr><th>Benutzer</th><th class="zahl">KI-Aufträge</th><th class="zahl">Davon Bildaufträge</th><th class="zahl">Verbrauch</th></tr></thead>
        <tbody>
        <?php foreach ($akt['personen'] as $p): ?>
          <tr><td><?= esc($p['name']) ?><?= $p['api'] ? ' <span class="sw-status tuerkis klein">API</span>' : '' ?><?= $p['person'] !== '' ? '<span class="mut klein vb-person">angelegt von ' . esc($p['person']) . '</span>' : '' ?></td><td class="zahl"><?= (int) $p['laeufe'] ?></td><td class="zahl"><?= (int) $p['bilder'] ?></td><td class="zahl"><?= esc(Format::euro($p['vk_cent'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th>Summe</th><th class="zahl"><?= (int) $akt['laeufe'] ?></th><th class="zahl"><?= (int) $akt['bilder'] ?></th><th class="zahl"><?= esc(Format::euro($akt['vk_cent'])) ?></th></tr></tfoot>
      </table>
      <?php endif; ?>
    </div>
    <div class="vb-tafel" data-tafel="auftraege" hidden>
      <form class="vb-filter" id="vb-filter" method="get" action="/verbrauch">
        <select name="benutzer" aria-label="Benutzer"><option value="">Alle Benutzer</option><?php foreach ($filterwerte['benutzer'] as $id => $name): ?><option value="<?= esc($id, 'attr') ?>"<?= $filter['benutzer'] === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option><?php endforeach; ?></select>
        <select name="zugang" aria-label="API-Zugang"><option value="">Benutzer und API</option><option value="alle"<?= $filter['zugang'] === 'alle' ? ' selected' : '' ?>>Nur API-Zugänge</option><?php foreach ($filterwerte['zugaenge'] as $id => $name): ?><option value="<?= esc($id, 'attr') ?>"<?= $filter['zugang'] === (string) $id ? ' selected' : '' ?>>API: <?= esc($name) ?></option><?php endforeach; ?></select>
        <select name="typ" aria-label="Typ"><option value="">Alle Typen</option><option value="text"<?= $filter['typ'] === 'text' ? ' selected' : '' ?>>Text und Seiten</option><option value="bild"<?= $filter['typ'] === 'bild' ? ' selected' : '' ?>>Bilder</option></select>
        <input type="search" name="q" value="<?= esc($filter['q'], 'attr') ?>" placeholder="Suchbegriff" aria-label="Suchbegriff">
        <label class="mut klein">von <input type="date" name="von" value="<?= esc($filter['von'], 'attr') ?>" min="<?= $akt['von']->format('Y-m-d') ?>" max="<?= $akt['bis']->subDays(1)->format('Y-m-d') ?>"></label>
        <label class="mut klein">bis <input type="date" name="bis" value="<?= esc($filter['bis'], 'attr') ?>" min="<?= $akt['von']->format('Y-m-d') ?>" max="<?= $akt['bis']->subDays(1)->format('Y-m-d') ?>"></label>
        <label class="vb-kostenfrei"><input type="checkbox" name="kostenfrei" value="1"<?= $filter['kostenfrei'] ? ' checked' : '' ?>> Kostenfreie Vorgänge anzeigen</label>
        <button type="submit" class="knopf klein">Filtern</button>
        <span class="mut klein" id="vb-treffer" data-gesamt="<?= (int) $auftraege['gesamt'] ?>"><?= Format::anzahl((int) $auftraege['gesamt'], 'Auftrag', 'Aufträge') ?></span>
        <a class="knopf klein vb-csv" id="vb-csv" href="<?= esc($csvBasis, 'attr') ?>"><?= Ikonen::svg('herunter-csv', 14) ?> Als CSV</a>
      </form>
      <table class="sw-tabelle vb-auftraege">
        <thead><tr><th>Zeitpunkt</th><th>Benutzer</th><th>Funktion</th><th>Auftrag</th><th class="zahl">Verbrauch</th></tr></thead>
        <tbody id="vb-liste"><?= view('editor/_verbrauch_auftraege', ['zeilen' => $auftraege['zeilen'], 'seite' => 0, 'sprache' => $sprache]) ?></tbody>
      </table>
      <p class="sw-knopfzeile" id="vb-mehr-wrap"<?= $auftraege['weitere'] ? '' : ' hidden' ?>><button type="button" class="knopf" id="vb-mehr" data-seite="1">Weitere Aufträge laden</button></p>
      <p class="mut klein">Kostenfreie Vorgänge – Zusammenfassungen beim Speichern von Versionen sowie fehlgeschlagene oder abgebrochene Aufträge – sind standardmäßig ausgeblendet und werden ohne Betrag gezeigt.</p>
    </div>
  </section>

</main>
<script src="/assets/verbrauch.js?v=<?= filemtime(FCPATH . 'assets/verbrauch.js') ?>"></script>
</body>
</html>
