<?= view('editor/kopf', ['seite' => 'vorschauen']) ?>
<?php
/** Kundenvorschau (UI-Auftrag Phase 5, 20.12.2026, §37–§44): zentriert, weiße Karten, keine Seitenleiste. */
use App\Libraries\Format;
use App\Libraries\Ikonen;

$sprache = $webseite['sprache'] ?? 'de';
$karte = fn (array $v) => view('editor/_vorschau_karte', ['v' => $v, 'darf' => $darf, 'sprache' => $sprache]);
?>
<main class="sw-seite kv-seite" id="kv-seite" style="--sw-max:1200px" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>">
  <header class="sw-intro">
    <h2>Kundenvorschau</h2>
    <p class="mut">Teilen Sie den aktuellen Entwicklungsstand Ihrer Website mit anderen Personen. Änderungen werden nach dem Neuladen der Seite sichtbar. Eine Anmeldung ist nicht erforderlich.</p>
  </header>

  <?php if ($neue !== null): ?>
  <section class="sw-karte hervor kv-neu" aria-live="polite">
    <div class="kv-kopf"><h3><?= Ikonen::svg('haken', 18) ?> Vorschaulink wurde erstellt</h3><?php if ($neue['bezeichnung']): ?><span class="mut"><?= esc($neue['bezeichnung']) ?></span><?php endif; ?></div>
    <div class="kv-adresse gross"><code><?= esc($neue['adresse']) ?></code></div>
    <p class="mut">Gültig bis <?= esc(Format::datum($neue['gueltig_bis'], true, $sprache)) ?> (<?= esc($neue['restdauer'] ?? '') ?>).</p>
    <div class="sw-knopfzeile">
      <button type="button" class="knopf primaer" data-kopieren="<?= esc($neue['adresse'], 'attr') ?>" data-kopiert-text="Kopiert"><?= Ikonen::svg('kopieren', 15) ?> Link kopieren</button>
      <a class="knopf" href="<?= esc($neue['adresse'], 'attr') ?>" target="_blank" rel="noopener"><?= Ikonen::svg('link', 15) ?> Vorschau öffnen</a>
      <button type="button" class="knopf" data-kv-qr data-id="<?= (int) $neue['id'] ?>" data-bezeichnung="<?= esc((string) $neue['bezeichnung'], 'attr') ?>" data-gueltig-bis="<?= esc(Format::datum($neue['gueltig_bis'], true, $sprache), 'attr') ?>" data-adresse="<?= esc($neue['adresse'], 'attr') ?>"><?= Ikonen::svg('qr', 15) ?> QR-Code anzeigen</button>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($darf): ?>
  <section class="sw-karte kv-anlegen">
    <h3>Neuen Vorschaulink erstellen</h3>
    <form method="post" action="/vorschauen/anlegen" class="kv-form">
      <?= csrf_field() ?>
      <label class="sw-feld"><span class="sw-feld-text">Bezeichnung <span class="mut">(optional)</span></span><input name="bezeichnung" placeholder="z. B. Abstimmung mit Max Mustermann" maxlength="191" autocomplete="off"></label>
      <label class="sw-feld"><span class="sw-feld-text">Gültigkeitsdauer</span><select name="tage"><?php foreach ($dauern as $t => $txt): ?><option value="<?= $t ?>"<?= $t === 7 ? ' selected' : '' ?>><?= esc($txt) ?></option><?php endforeach; ?></select></label>
      <button class="knopf primaer" type="submit">Vorschaulink erstellen</button>
    </form>
    <p class="mut klein">Jeder mit diesem Link kann während der Freigabe den aktuellen Arbeitsstand einschließlich zukünftiger Änderungen ansehen.</p>
  </section>
  <?php else: ?>
  <p class="sw-leer">Vorschaulinks erstellen und verwalten kann nur, wer das Recht „vorschau_kunde“ hat.</p>
  <?php endif; ?>

  <section class="kv-gruppe">
    <h3>Aktive Vorschaulinks <span class="mut">(<?= count($aktive) ?>)</span></h3>
    <?php if ($aktive === []): ?><p class="sw-leer"><?= $aktive === [] && $inaktive === [] && $widerrufene === [] ? 'Sie haben noch keine Vorschaulinks erstellt.' : 'Zurzeit ist kein Vorschaulink aktiv.' ?></p>
    <?php else: ?><div class="kv-karten"><?php foreach ($aktive as $v) { echo $karte($v); } ?></div><?php endif; ?>
  </section>

  <?php if ($inaktive !== []): ?>
  <details class="kv-gruppe kv-klapp">
    <summary><h3>Inaktive Vorschaulinks <span class="mut">(<?= count($inaktive) ?>)</span></h3><span class="mut klein">abgelaufen oder deaktiviert – können erneut aktiviert werden, die Adresse bleibt gleich</span></summary>
    <div class="kv-karten"><?php foreach ($inaktive as $v) { echo $karte($v); } ?></div>
  </details>
  <?php endif; ?>

  <?php if ($widerrufene !== []): ?>
  <details class="kv-gruppe kv-klapp">
    <summary><h3>Dauerhaft widerrufene Vorschaulinks <span class="mut">(<?= count($widerrufene) ?>)</span></h3><span class="mut klein">diese Adressen werden nie wieder gültig</span></summary>
    <div class="kv-karten"><?php foreach ($widerrufene as $v) { echo $karte($v); } ?></div>
  </details>
  <?php endif; ?>

  <?php if (in_array('api_zugang', $rechte, true)): ?>
  <section class="sw-karte kv-api">
    <div>
      <h3>API-Zugänge für externe Anwendungen</h3>
      <p class="mut">Ermöglichen Sie externen KI-Agenten und Entwicklungssystemen die Bearbeitung dieser Website.</p>
    </div>
    <a class="sw-pfeil-link" href="/zugaenge">API-Zugänge verwalten →</a>
  </section>
  <?php endif; ?>
</main>

<dialog class="kv-dialog" id="kv-qr">
  <h3>QR-Code zum Vorschaulink</h3>
  <p class="mut" id="kv-qr-text"></p>
  <div class="kv-qr-bild"><img id="kv-qr-bild" alt="QR-Code des Vorschaulinks" width="330" height="330"></div>
  <code class="kv-qr-adresse" id="kv-qr-adresse"></code>
  <menu><a class="knopf" id="kv-qr-download" href="#" download>PNG herunterladen</a><button type="button" class="knopf primaer" data-kv-zu>Schließen</button></menu>
</dialog>
<dialog class="kv-dialog" id="kv-form">
  <form method="post" action="/vorschauen/aktion" id="kv-formular">
    <?= csrf_field() ?>
    <input type="hidden" name="id"><input type="hidden" name="aktion">
    <h3 id="kv-form-titel"></h3>
    <p class="mut" id="kv-form-text"></p>
    <label id="kv-form-name-feld">Bezeichnung<input name="bezeichnung" maxlength="191" placeholder="z. B. Abstimmung mit Max Mustermann"></label>
    <label id="kv-form-dauer-feld">Gültigkeitsdauer ab jetzt<select name="tage"><?php foreach ($dauern as $t => $txt): ?><option value="<?= $t ?>"<?= $t === 7 ? ' selected' : '' ?>><?= esc($txt) ?></option><?php endforeach; ?></select></label>
    <menu><button type="button" class="knopf" data-kv-zu>Abbrechen</button><button type="submit" class="knopf primaer" id="kv-form-ok">Speichern</button></menu>
  </form>
</dialog>
<script src="/assets/vorschauen.js?v=<?= filemtime(FCPATH . 'assets/vorschauen.js') ?>"></script>
</body>
</html>
