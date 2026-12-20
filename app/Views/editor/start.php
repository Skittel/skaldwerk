<?= view('editor/kopf', ['seite' => 'start']) ?>
<?php
use App\Libraries\Ki\Kosten;
$zeit = static fn (?string $iso): string => $iso ? \CodeIgniter\I18n\Time::parse($iso)->format('d.m.Y H:i') : '–';
$kb   = static fn (int $b): string => $b < 1024 * 1024 ? number_format($b / 1024, 0, ',', '.') . ' KB' : number_format($b / 1048576, 1, ',', '.') . ' MB';
?>
<main class="start">
  <section class="willkommen">
    <h2>Willkommen bei Skaldwerk, <?= esc(explode(' ', trim((string) $sitzung['benutzer_name']))[0] ?: $sitzung['benutzer_name']) ?></h2>
    <p>Skaldwerk ist der Arbeitsplatz für die Webseite <strong><?= esc($webseite['name']) ?></strong>. Hier entsteht und wächst sie: von Hand im Editor oder mit der KI, die Texte schreibt, Seiten baut, Bilder erzeugt und im Internet recherchiert. Alles, was hier passiert, bleibt im Verlauf – nichts geht verloren.</p>
    <ol class="schritte">
      <li><strong>Ändern</strong> – unter <a href="/ki">KI</a> einen Auftrag in eigenen Worten geben<br><span class="einrueck">oder unter <a href="/dateien">Dateien</a> selbst Hand anlegen.</span></li>
      <li><strong>Ansehen</strong> – die <a href="/vorschau">Vorschau</a> zeigt den Arbeitsstand sofort, für Desktop und Mobil.</li>
      <li><strong>Veröffentlichen</strong> – „Besucherversion erstellen“ friert den Stand ein und übergibt ihn an Kuratoron, das ihn für Besucher ausliefert.</li>
    </ol>
    <p class="mut klein">Mehr dazu unter <a href="/tipps">Tipps</a>.</p>
  </section>

  <?php if ($vorschauUrl): ?>
  <section class="ansichten">
    <?php foreach (['desktop', 'tablet', 'mobil'] as $k): [$b, $h, $name] = $ansichten[$k]; // Stefan, 20.12.2026: auch das Tablet ?>
      <a class="ansicht ansicht-<?= $k ?>" href="/vorschau?ansicht=<?= $k ?>" title="<?= esc($name) ?>-Ansicht in der Vorschau öffnen" style="--b:<?= $b ?>px;--h:<?= $h ?>px">
        <span class="ansicht-rahmen"><iframe src="<?= esc($vorschauUrl, 'attr') ?>" width="<?= $b ?>" height="<?= $h ?>" tabindex="-1" aria-hidden="true" loading="eager" title="<?= esc($name) ?>" data-zeit="zeit-<?= $k ?>"></iframe></span>
        <span class="ansicht-name"><?= esc($name) ?> <span class="mut"><?= $b ?> × <?= $h ?></span> <span class="mut rahmen-zeit" id="zeit-<?= $k ?>"></span></span>
      </a>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <section class="kacheln">
    <div class="kachel">
      <h3>Arbeitsstand</h3>
      <p class="gross"><?= (int) $zahlen['dateien'] ?> <span class="mut">Dateien</span></p>
      <p class="mut klein"><?= $kb((int) $zahlen['bytes']) ?> · zuletzt geändert <?= esc($zeit($zahlen['geaendert_am'])) ?></p>
      <p class="mut klein"><?= $sperre['art'] === 'frei' ? 'Niemand bearbeitet gerade.' : esc($sperre['inhaber']) . ' bearbeitet' . ($haelt ? ' (das bist du).' : '.') ?><?= $kiAktiv ? ' Ein KI-Lauf arbeitet.' : '' ?></p>
    </div>
    <div class="kachel">
      <h3>Besucherversion</h3>
      <?php if ($zahlen['letzter_stand'] !== null): ?>
        <p class="gross">Stand <?= (int) $zahlen['letzter_stand'] ?></p>
        <p class="mut klein">vom <?= esc($zeit($zahlen['letzter_stand_am'])) ?><?= $zahlen['geaendert_seit_stand'] ? ' – seitdem geändert' : ' – unverändert seitdem' ?></p>
      <?php else: ?>
        <p class="gross">noch keine</p>
        <p class="mut klein">„Besucherversion erstellen“ oben rechts übergibt den Arbeitsstand an Kuratoron.</p>
      <?php endif; ?>
      <p class="mut klein"><?= (int) $staende ?> Stände bisher.</p>
    </div>
    <div class="kachel">
      <h3>KI diesen Monat</h3>
      <p class="gross"><?= esc(Kosten::euro($monat['vk_cent'])) ?></p>
      <p class="mut klein"><?= (int) $monat['laeufe'] ?> Läufe<?= $monat['bilder'] ? ', davon ' . (int) $monat['bilder'] . ' Bilder' : '' ?><?= $limit['limit'] !== null ? ' · Limit ' . esc(Kosten::euro((float) $limit['limit'])) : ' · kein Limit' ?></p>
      <p class="mut klein"><a href="/verbrauch">Verbrauch im Einzelnen</a></p>
    </div>
  </section>

  <section class="letzte">
    <h3>Zuletzt im Verlauf</h3>
    <?php if ($verlauf === []): ?><p class="mut">Noch keine Einträge.</p><?php else: ?>
    <table>
      <tbody>
      <?php foreach ($verlauf as $z): ?>
        <tr>
          <td class="nowrap"><code class="kennung"><?= esc((string) $z['kennung']) ?></code></td>
          <td class="nowrap"><?= esc(substr((string) $z['zeit'], 0, 16)) ?></td>
          <td><?= esc($z['akteur_name']) ?></td>
          <td><?= esc($z['bemerkung'] ?: $z['aktion']) ?><?php if (! empty($z['zusammenfassung'])): ?><div class="zsf"><?= esc($z['zusammenfassung']) ?></div><?php endif; ?></td>
          <td class="zahl"><?= (int) $z['dateien'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="mut klein"><a href="/verlauf">Ganzer Verlauf</a></p>
    <?php endif; ?>
  </section>
</main>
<script src="/assets/rahmen.js?v=<?= filemtime(FCPATH . 'assets/rahmen.js') ?>"></script>
</body>
</html>
