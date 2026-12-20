<?php
/**
 * Details eines Verlaufseintrags (UI-Auftrag Phase 4, §29–§36): Kopf mit Titel und Aktionen, Reiter Übersicht |
 * Vorschau | Vergleich. Vorschau und Vergleich füllt verlauf.js erst beim Öffnen des Reiters (§30, §73).
 * @var array $z            Eintrag aus Verlauf::laden
 * @var array $webseite
 * @var array $rechte
 * @var bool $schreiben     Sitzung darf wiederherstellen (Recht, Sperre, kein KI-Auftrag)
 * @var bool $darfKi
 * @var ?array $lauf        zugehöriger KI-Auftrag
 * @var array $zugaenge
 * @var string $verwaltungName
 * @var string $sprache
 * @var ?int $rueckgaengig  Vorgänger-Id, wenn dieser Eintrag die letzte inhaltliche Änderung ist (§32)
 * @var int $aktuellId
 */
use App\Libraries\Format;
use App\Libraries\Ikonen;
use App\Libraries\Verlauf;

$akteur = Verlauf::akteur($z, $zugaenge, $verwaltungName);
$d = $z['diff'];
$support = Verlauf::supportText($webseite, $z, $akteur, $sprache);
$dateien = array_merge(array_map(static fn ($p) => [$p, 'neu'], $d['neu']), array_map(static fn ($p) => [$p, 'geaendert'], $d['geaendert']), array_map(static fn ($p) => [$p, 'geloescht'], $d['geloescht']));
usort($dateien, static fn ($a, $b) => strcmp($a[0], $b[0]));
$aenderung = ['neu' => 'erstellt', 'geaendert' => 'geändert', 'geloescht' => 'entfernt'];
$zaehl = array_count_values(array_map(static fn ($d) => $d[1], $dateien));
$nurGeaendert = array_keys($zaehl) === ['geaendert'];
$artenText = implode(' · ', array_filter([($zaehl['neu'] ?? 0) ? $zaehl['neu'] . ' erstellt' : '', ($zaehl['geaendert'] ?? 0) ? $zaehl['geaendert'] . ' geändert' : '', ($zaehl['geloescht'] ?? 0) ? $zaehl['geloescht'] . ' entfernt' : '']));
?>
<article class="vl-detail" data-id="<?= (int) $z['id'] ?>" data-vorher="<?= (int) ($z['vorher_id'] ?? 0) ?>" data-aktuell="<?= $z['aktuell'] ? '1' : '0' ?>" data-aktuell-id="<?= (int) $aktuellId ?>" data-kennung="<?= esc($z['kennung'], 'attr') ?>" data-zeit="<?= esc(Format::datum($z['zeit'], true, $sprache), 'attr') ?>" data-schreiben="<?= $schreiben ? '1' : '0' ?>" data-rueckgaengig="<?= (int) ($rueckgaengig ?? 0) ?>" data-titel="<?= esc($z['titel_text'], 'attr') ?>">
  <header class="vl-kopf">
    <div class="vl-kopf-ikon typ-<?= esc($z['typ'], 'attr') ?>"><?= Ikonen::svg(Verlauf::ikon($z), 22) ?></div>
    <div class="vl-kopf-text">
      <h2><?= esc($z['titel_lang'] ?? $z['titel_text']) ?><?php if ($z['aktuell']): ?> <span class="sw-status gruen">Aktueller Arbeitsstand</span><?php endif; ?><?php if ($z['stand'] !== null): ?> <span class="sw-status tuerkis">Übergabestand <?= (int) $z['stand'] ?></span><?php endif; ?></h2>
      <p class="mut"><?= esc(Format::datum($z['zeit'], true, $sprache)) ?> · <?= esc($akteur) ?> · <?= esc(Verlauf::typName($z)) ?> · <?= $z['anzahl'] > 0 ? esc($nurGeaendert ? Format::anzahl((int) $z['anzahl'], 'Datei geändert', 'Dateien geändert') : Format::anzahl((int) $z['anzahl'], 'Datei betroffen', 'Dateien betroffen')) : 'keine Dateiänderung' ?></p>
    </div>
    <div class="vl-aktionen">
      <?php if ($schreiben && ! $z['aktuell']): ?><button type="button" class="knopf klein primaer" data-wiederherstellen>Diesen Stand wiederherstellen</button><?php endif; ?>
      <?php if ($schreiben && $rueckgaengig): ?><button type="button" class="knopf klein" data-rueckgaengig-knopf data-tipp="Macht nur diesen Eintrag rückgängig; der Arbeitsstand wird wieder wie davor">Letzte Änderung rückgängig machen</button><?php endif; ?>
      <button type="button" class="knopf klein" data-kopieren="<?= esc($support, 'attr') ?>" data-kopiert-text="Kopiert" data-tipp="Projekt, Kennungen, Zeitpunkt, Bearbeiter und betroffene Dateien für Rückfragen kopieren"><?= Ikonen::svg('support', 14) ?> Supportinformationen kopieren</button>
    </div>
  </header>
  <nav class="umschalter klein vl-reiter" aria-label="Ansicht">
    <button type="button" class="aktiv" data-reiter="uebersicht" aria-pressed="true">Übersicht</button>
    <button type="button" data-reiter="vorschau" aria-pressed="false" data-tipp="Diesen Stand ansehen, ohne ihn wiederherzustellen">Vorschau</button>
    <button type="button" data-reiter="vergleich" aria-pressed="false"<?= $z['vorher_id'] === null && ! $z['aktuell'] ? ' disabled' : '' ?>>Vergleich</button>
  </nav>

  <section class="vl-reiter-inhalt" data-inhalt="uebersicht">
    <div class="vl-block">
      <h3>Zusammenfassung</h3>
      <?php if ((string) $z['zusammenfassung'] !== ''): ?><p><?= esc($z['zusammenfassung']) ?></p>
      <?php elseif ($z['zusammenfassung_status'] === 'wartet'): ?><p class="mut">Die Zusammenfassung wird noch erstellt.</p>
      <?php else: ?><p class="mut">Für diesen Eintrag gibt es keine Zusammenfassung.</p><?php endif; ?>
    </div>
    <?php if ($lauf !== null && $darfKi): ?>
    <div class="vl-block">
      <h3>Ursprünglicher KI-Auftrag</h3>
      <blockquote class="vl-auftrag"><?= esc(mb_substr((string) $lauf['prompt'], 0, 2000)) ?><?= mb_strlen((string) $lauf['prompt']) > 2000 ? ' …' : '' ?></blockquote>
      <p class="mut"><a href="/ki?lauf=<?= esc($lauf['id'], 'attr') ?>">Im KI-Assistenten anzeigen</a><?= (float) $lauf['kosten_vk_cent'] > 0 ? ' · ' . esc(Format::euro((float) $lauf['kosten_vk_cent'])) : '' ?></p>
    </div>
    <?php endif; ?>
    <div class="vl-block">
      <div class="vl-block-kopf"><h3>Betroffene Dateien <span class="mut">(<?= count($dateien) ?>)</span><?= $artenText !== '' && ! $nurGeaendert ? ' <span class="mut klein vl-arten">' . esc($artenText) . '</span>' : '' ?></h3>
        <?php if ($schreiben && ! $z['aktuell'] && $dateien !== []): ?><button type="button" class="knopf klein" data-dateien-wiederherstellen disabled data-tipp="Nur die angekreuzten Dateien auf diesen Stand bringen">Ausgewählte Dateien wiederherstellen</button><?php endif; ?></div>
      <?php if ($dateien === []): ?><p class="sw-leer">Dieser Eintrag hat keine Dateien verändert.</p>
      <?php else: ?>
      <table class="sw-tabelle vl-dateien">
        <thead><tr><?php if ($schreiben && ! $z['aktuell']): ?><th class="vl-wahl"><input type="checkbox" data-alle aria-label="Alle auswählen"></th><?php endif; ?><th>Datei</th><th>Änderung</th><th class="vl-dateiaktionen"></th></tr></thead>
        <tbody>
        <?php foreach ($dateien as [$pfad, $art]): ?>
          <tr data-pfad="<?= esc($pfad, 'attr') ?>">
            <?php if ($schreiben && ! $z['aktuell']): ?><td class="vl-wahl"><input type="checkbox" value="<?= esc($pfad, 'attr') ?>" aria-label="<?= esc('/' . $pfad . ' auswählen', 'attr') ?>"></td><?php endif; ?>
            <td class="vl-pfad"><code>/<?= esc($pfad) ?></code></td>
            <td><span class="vl-art <?= $art ?>"><?= $aenderung[$art] ?></span></td>
            <td class="vl-dateiaktionen"><?php if ($art !== 'geloescht'): ?><button type="button" class="sw-pfeil-link" data-anzeigen="<?= esc($pfad, 'attr') ?>">Anzeigen</button><?php endif; ?><?php if ($z['vorher_id'] !== null): ?><button type="button" class="sw-pfeil-link" data-vergleichen="<?= esc($pfad, 'attr') ?>">Vergleichen</button><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
    <details class="vl-technik">
      <summary>Technische Informationen</summary>
      <dl class="sw-dl">
        <dt>Kennung</dt><dd><code><?= esc($z['kennung']) ?></code> <button type="button" class="ikon klein" data-kopieren="<?= esc($z['kennung'], 'attr') ?>" aria-label="Kennung kopieren" data-tipp="Kennung kopieren"><?= Ikonen::svg('kopieren', 14) ?></button></dd>
        <?php if ($lauf !== null): ?><dt>KI-Auftragskennung</dt><dd><code><?= esc($lauf['id']) ?></code></dd><?php endif; ?>
        <dt>Dateien im Arbeitsstand</dt><dd><?= (int) $z['dateien'] ?> <span class="mut">(gesamt, nicht nur geänderte)</span></dd>
        <dt>Gesamtgröße</dt><dd><?= esc(Format::bytes((int) $z['bytes'])) ?></dd>
        <dt>Aktion</dt><dd><code><?= esc($z['aktion']) ?></code><?= (string) $z['bemerkung'] !== '' ? ' · ' . esc($z['bemerkung']) : '' ?></dd>
        <dt>Ausgelöst durch</dt><dd><?= esc($z['akteur_typ']) ?><?= (string) $z['akteur_id'] !== '' ? ' · ' . esc((string) $z['akteur_id']) : '' ?></dd>
        <dt>Interne Nummer</dt><dd><?= (int) $z['id'] ?><?= $z['vorher_id'] !== null ? ' <span class="mut">(Vorgänger ' . (int) $z['vorher_id'] . ')</span>' : '' ?></dd>
      </dl>
    </details>
  </section>

  <section class="vl-reiter-inhalt" data-inhalt="vorschau" hidden>
    <div class="vl-vorschau-hinweis">
      <strong>Historische Vorschau vom <?= esc(Format::datum($z['zeit'], false, $sprache)) ?> um <?= esc(Format::uhrzeit($z['zeit'])) ?> Uhr.</strong>
      <span class="mut">Zeigt die Dateien dieses Stands, ohne den Arbeitsstand zu verändern. Ressourcen von fremden Servern (etwa Schriften oder Skripte) werden in ihrer heutigen Fassung aus dem Internet geladen. Bearbeiten ist hier nicht möglich.</span>
    </div>
    <div class="vl-vorschau" data-s="<?= (int) $z['id'] ?>"><div class="sw-leer">Vorschau wird vorbereitet …</div></div>
  </section>

  <section class="vl-reiter-inhalt" data-inhalt="vergleich" hidden>
    <div class="vl-vergleich-wahl">
      <label>Vergleichen mit <select data-vergleich-basis>
        <?php if ($z['vorher_id'] !== null): ?><option value="vorher">vorherigem Stand (Änderungen dieses Eintrags)</option><?php endif; ?>
        <?php if (! $z['aktuell']): ?><option value="arbeit">aktuellem Arbeitsstand (Auswirkung einer Wiederherstellung)</option><?php endif; ?>
      </select></label>
    </div>
    <div class="vl-vergleich" data-s="<?= (int) $z['id'] ?>" data-vorher="<?= (int) ($z['vorher_id'] ?? 0) ?>"></div>
  </section>
</article>
