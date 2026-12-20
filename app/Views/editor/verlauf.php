<?= view('editor/kopf', ['seite' => 'verlauf']) ?>
<?php
/**
 * Versionsverlauf (UI-Auftrag Phase 4, 20.12.2026, §24–§36): links Zeitleiste mit Suche und Filtern (36 %), rechts
 * Details (64 %); Trennlinie ziehbar (spalten.js), beide Spalten unabhängig scrollbar.
 */
use App\Libraries\Verlauf;

$f = $filter;
$aktiveFilter = array_filter(['zeitraum' => $f['zeitraum'], 'benutzer' => $f['benutzer'], 'typ' => $f['typ'], 'datei' => $f['datei'], 'staende' => $f['staende'] === '1' ? '1' : '', 'wieder' => $f['wieder'] === '1' ? '1' : ''], static fn ($v) => $v !== '');
$zeitraumText = ['heute' => 'Heute', '7' => 'Letzte 7 Tage', '30' => 'Letzte 30 Tage', 'eigen' => 'Zeitraum ' . ($f['von'] ?: '…') . ' – ' . ($f['bis'] ?: '…')];
?>
<main class="vl-seite" id="vl-seite" data-s="<?= (int) ($eintrag['id'] ?? 0) ?>" data-schreiben="<?= $haelt && ! $kiAktiv && in_array('bearbeiten', $rechte, true) ? '1' : '0' ?>" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>"
  data-geraete="<?= esc(json_encode(\App\Controllers\Editor\Vorschauseite::GERAETE, JSON_UNESCAPED_UNICODE), 'attr') ?>" data-standard="<?= esc(json_encode(\App\Controllers\Editor\Vorschauseite::STANDARD), 'attr') ?>" data-kennung="<?= esc($webseite['kennung'], 'attr') ?>">
  <section class="vl-links" aria-label="Zeitleiste">
    <form class="vl-suche" method="get" action="/verlauf" id="vl-filterform">
      <div class="vl-suchzeile">
        <label class="vl-suchfeld"><?= \App\Libraries\Ikonen::svg('suche', 16) ?><input type="search" name="q" value="<?= esc($f['q'], 'attr') ?>" placeholder="Verlauf durchsuchen …" aria-label="Verlauf durchsuchen" autocomplete="off"></label>
        <details class="vl-filter sw-klapp">
          <summary class="knopf klein<?= $aktiveFilter !== [] ? ' aktiv' : '' ?>" data-tipp="Nach Zeitraum, Benutzer, Typ oder Datei eingrenzen"><?= \App\Libraries\Ikonen::svg('filter', 14) ?> Filter<?= $aktiveFilter !== [] ? ' (' . count($aktiveFilter) . ')' : '' ?></summary>
          <div class="vl-filter-menue">
            <label>Zeitraum <select name="zeitraum"><option value="">Alle</option><?php foreach (['heute' => 'Heute', '7' => 'Letzte 7 Tage', '30' => 'Letzte 30 Tage', 'eigen' => 'Eigener Zeitraum'] as $k => $t): ?><option value="<?= $k ?>"<?= $f['zeitraum'] === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
            <div class="vl-filter-zeitraum"<?= $f['zeitraum'] === 'eigen' ? '' : ' hidden' ?>><label>von <input type="date" name="von" value="<?= esc($f['von'], 'attr') ?>"></label><label>bis <input type="date" name="bis" value="<?= esc($f['bis'], 'attr') ?>"></label></div>
            <label>Benutzer <select name="benutzer"><option value="">Alle</option><?php foreach ($benutzer as $b): ?><option value="<?= esc($b, 'attr') ?>"<?= $f['benutzer'] === $b ? ' selected' : '' ?>><?= esc($b) ?></option><?php endforeach; ?></select></label>
            <label>Typ <select name="typ"><option value="">Alle</option><?php foreach (Verlauf::TYPEN as $k => [$name]): ?><option value="<?= $k ?>"<?= $f['typ'] === $k ? ' selected' : '' ?>><?= esc($name) ?></option><?php endforeach; ?></select></label>
            <label>Datei <input type="text" name="datei" value="<?= esc($f['datei'], 'attr') ?>" placeholder="z. B. index.html"></label>
            <label class="vl-check"><input type="checkbox" name="staende" value="1"<?= $f['staende'] === '1' ? ' checked' : '' ?>> Nur Übergabestände</label>
            <label class="vl-check"><input type="checkbox" name="wieder" value="1"<?= $f['wieder'] === '1' ? ' checked' : '' ?>> Nur Wiederherstellungen</label>
            <div class="sw-knopfzeile"><a class="knopf klein" href="/verlauf">Zurücksetzen</a><button type="submit" class="knopf klein primaer">Anwenden</button></div>
          </div>
        </details>
      </div>
      <?php if ($aktiveFilter !== [] || $f['q'] !== ''): ?>
      <div class="vl-chips" aria-label="Aktive Filter">
        <?php if ($f['q'] !== ''): ?><span class="vl-chip">Suche: „<?= esc($f['q']) ?>“ <a href="<?= esc('/verlauf?' . http_build_query(array_diff_key($f, ['q' => 1]) + ['q' => '']), 'attr') ?>" aria-label="Suche entfernen">×</a></span><?php endif; ?>
        <?php foreach ($aktiveFilter as $k => $v): $rest = $f; $rest[$k] = ''; if ($k === 'zeitraum') { $rest['von'] = ''; $rest['bis'] = ''; } ?>
          <span class="vl-chip"><?= esc(match ($k) { 'zeitraum' => $zeitraumText[$v] ?? $v, 'benutzer' => 'Benutzer: ' . $v, 'typ' => 'Typ: ' . (Verlauf::TYPEN[$v][0] ?? $v), 'datei' => 'Datei: ' . $v, 'staende' => 'Nur Übergabestände', 'wieder' => 'Nur Wiederherstellungen', default => $v }) ?> <a href="<?= esc('/verlauf?' . http_build_query(array_filter($rest, static fn ($x) => $x !== '')), 'attr') ?>" aria-label="Filter entfernen">×</a></span>
        <?php endforeach; ?>
        <a class="vl-chip-reset" href="/verlauf">Alle zurücksetzen</a>
      </div>
      <?php endif; ?>
      <p class="vl-zaehler mut" id="vl-zaehler" data-gesamt="<?= (int) $gesamt ?>"><?= $treffer === $gesamt ? \App\Libraries\Format::anzahl($gesamt, 'Eintrag', 'Einträge') : $treffer . ' von ' . \App\Libraries\Format::anzahl($gesamt, 'Eintrag', 'Einträge') ?></p>
    </form>
    <div class="vl-liste" id="vl-liste" role="list">
      <?php if ($zeilen === []): ?><div class="sw-leer"><?= $gesamt === 0 ? 'Für dieses Projekt gibt es noch keine Einträge im Verlauf.' : 'Keine Einträge passen zu Suche und Filtern.' ?></div>
      <?php else: ?><?= view('editor/_verlauf_liste', ['zeilen' => $zeilen, 'zugaenge' => $zugaenge, 'verwaltungName' => $verwaltungName, 'sprache' => $webseite['sprache'] ?? 'de', 'gewaehlt' => (int) ($eintrag['id'] ?? 0)]) ?><?php endif; ?>
    </div>
    <div class="vl-mehr" id="vl-mehr-wrap"<?= $weitere ? '' : ' hidden' ?>><button type="button" class="knopf klein" id="vl-mehr">Weitere Einträge laden</button></div>
  </section>
  <div class="griff vl-griff" id="vl-griff" title="Spaltenbreite ziehen · Doppelklick: Vorgabe" role="separator" aria-orientation="vertical"></div>
  <section class="vl-rechts" id="vl-rechts" aria-label="Versionsdetails" aria-live="polite">
    <?= $detailHtml !== '' ? $detailHtml : '<div class="sw-leer">Für dieses Projekt gibt es noch keine Einträge im Verlauf.</div>' ?>
  </section>
</main>
<dialog class="ed-dialog vl-dialog" id="vl-dialog">
  <form method="dialog">
    <h2 id="vl-dialog-titel">Arbeitsstand wiederherstellen?</h2>
    <div id="vl-dialog-text" class="vl-dialog-text"></div>
    <div class="vl-dialog-knoepfe"><button type="button" class="knopf" value="abbrechen" data-vl-abbrechen>Abbrechen</button><button type="button" class="knopf primaer" id="vl-dialog-ok">Stand wiederherstellen</button></div>
  </form>
</dialog>
<style>body{overflow:hidden}</style>
<script src="/assets/spalten.js?v=<?= filemtime(FCPATH . 'assets/spalten.js') ?>"></script>
<script src="/assets/vorschau.js?v=<?= filemtime(FCPATH . 'assets/vorschau.js') ?>"></script>
<script src="/assets/jsdiff/diff.min.js"></script><script src="/assets/vergleich.js?v=<?= filemtime(FCPATH . 'assets/vergleich.js') ?>"></script>
<script src="/assets/vergleich-ansicht.js?v=<?= filemtime(FCPATH . 'assets/vergleich-ansicht.js') ?>"></script>
<script src="/assets/verlauf.js?v=<?= filemtime(FCPATH . 'assets/verlauf.js') ?>"></script>
</body>
</html>
