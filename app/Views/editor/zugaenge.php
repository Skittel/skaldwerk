<?= view('editor/kopf', ['seite' => 'zugaenge']) ?>
<?php
/** API-Zugänge (UI-Auftrag Phase 6, 20.12.2026, §45–§51): eigene Seite, Karten, Token nur einmalig sichtbar. */
use App\Libraries\Ikonen;

$sprache = $webseite['sprache'] ?? 'de';
$karte = fn (array $z) => view('editor/_zugang_karte', ['z' => $z, 'darf' => $darf, 'rechteText' => $rechteText, 'anleitung' => $anleitung, 'sprache' => $sprache]);
$felder = function (string $praefix, bool $neu) use ($waehlbar, $rechteText): string {
    $h = '<label class="az-feld">Bezeichnung<input name="bemerkung" id="' . $praefix . '-bemerkung" placeholder="z. B. Entwicklungsserver Storanger" maxlength="191" minlength="2" required autocomplete="off"></label>';
    $h .= '<label class="az-feld">IP-Beschränkung <span class="mut">(optional)</span><input name="ip_liste" id="' . $praefix . '-ip" placeholder="z. B. 203.0.113.5, 2001:db8::/48" autocomplete="off"><span class="mut klein">Beschränken Sie den Zugriff optional auf bestimmte Server oder Netzwerke (IPv4, IPv6 oder Netze mit Präfix, durch Komma getrennt).</span></label>';
    $h .= '<fieldset class="az-rechte"><legend>Berechtigungen</legend>';
    foreach ($waehlbar as $r) {
        [$name, $erkl] = $rechteText[$r];
        $h .= '<label class="az-recht"><input type="checkbox" name="rechte[]" value="' . esc($r, 'attr') . '"><span><strong>' . esc($name) . '</strong><span class="mut">' . esc($erkl) . '</span></span></label>';
    }
    $h .= '<span class="mut klein">Ein Zugang kann höchstens Ihre eigenen Rechte erhalten. Übergabestände, Kundenvorschauen und Zugänge bleiben Menschen vorbehalten.</span></fieldset>';

    return $h;
};
?>
<main class="sw-seite az-seite" id="az-seite" style="--sw-max:1200px" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>">
  <header class="sw-intro az-intro">
    <div>
      <h2>API-Zugänge</h2>
      <p class="mut">Verwalten Sie den Zugriff externer KI-Agenten und Entwicklungssysteme auf Ihre Website. Jeder Zugang muss für den jeweiligen Kalendertag ausdrücklich aktiviert werden.</p>
    </div>
    <?php if ($darf): ?><button type="button" class="knopf primaer" data-az-neu><?= Ikonen::svg('plus', 15) ?> API-Zugang erstellen</button><?php endif; ?>
  </header>

  <?php if ($neuesToken): ?>
  <section class="sw-karte hervor az-token" aria-live="polite">
    <div class="az-kopf"><h3><?= Ikonen::svg('schloss', 18) ?> <?= $neuesToken['neu'] ?? true ? 'API-Zugang „' . esc($neuesToken['bemerkung']) . '“ wurde erstellt' : 'Neues Token für „' . esc($neuesToken['bemerkung']) . '“' ?></h3></div>
    <p>Das Token wird <strong>nur jetzt</strong> angezeigt. Skaldwerk speichert nur einen Hash – kopieren Sie es jetzt an einen sicheren Ort und geben Sie es dem Agenten getrennt von der KI-Anweisung.</p>
    <div class="az-tokenwert"><code id="az-tokenwert"><?= esc($neuesToken['token']) ?></code><button type="button" class="knopf primaer" data-kopieren="<?= esc($neuesToken['token'], 'attr') ?>" data-kopiert-text="Kopiert"><?= Ikonen::svg('kopieren', 15) ?> Token kopieren</button></div>
    <p class="mut klein">Der Zugang ist <strong>nicht</strong> automatisch aktiv: Er muss für den jeweiligen Kalendertag ausdrücklich aktiviert werden („Für heute aktivieren“). Solange er aktiv ist, hält er die Bearbeitung exklusiv – Personen können die Website dann nur lesen. <a href="<?= esc($anleitung, 'attr') ?>" target="_blank" rel="noopener">Dokumentation der Bearbeitungs-API</a></p>
  </section>
  <?php endif; ?>

  <?php if (! $darf): ?><p class="sw-leer">Zugänge erstellen, aktivieren und ändern kann nur, wer das Recht „api_zugang“ hat.</p><?php endif; ?>

  <section class="az-gruppe">
    <h3>Aktive Zugänge <span class="mut">(<?= count($aktive) ?>)</span></h3>
    <?php if ($aktive === []): ?><p class="sw-leer"><?= $liste === [] ? 'Für diese Website wurden noch keine API-Zugänge eingerichtet.' : 'Zurzeit ist kein Zugang aktiviert. Externe Systeme können die Website nicht bearbeiten.' ?></p>
    <?php else: ?><div class="az-karten"><?php foreach ($aktive as $z) { echo $karte($z); } ?></div><?php endif; ?>
  </section>
  <?php if ($liste !== []): ?>
  <section class="az-gruppe">
    <h3>Inaktive Zugänge <span class="mut">(<?= count($inaktive) ?>)</span></h3>
    <?php if ($inaktive === []): ?><p class="sw-leer"><?= $liste === [] ? 'Noch kein API-Zugang vorhanden.' : 'Alle Zugänge sind aktiviert.' ?></p>
    <?php else: ?><div class="az-karten"><?php foreach ($inaktive as $z) { echo $karte($z); } ?></div><?php endif; ?>
  </section>
  <?php endif; ?>
  <p class="mut klein">Unbenutzte Zugänge werden nach <?= \App\Libraries\ApiZugaenge::UNBENUTZT_TAGE ?> Tagen automatisch entfernt. Jede Aktivierung, Deaktivierung und Änderung steht im Protokoll.</p>
</main>

<?php if ($darf): ?>
<dialog class="az-dialog" id="az-neu">
  <form method="post" action="/zugaenge/anlegen">
    <?= csrf_field() ?>
    <h3>API-Zugang erstellen</h3>
    <?= $felder('neu', true) ?>
    <p class="mut klein">Nach dem Erstellen erhalten Sie das Token einmalig angezeigt. Der Zugang wird nicht automatisch aktiviert.</p>
    <menu><button type="button" class="knopf" data-az-zu>Abbrechen</button><button type="submit" class="knopf primaer">Zugang erstellen</button></menu>
  </form>
</dialog>
<dialog class="az-dialog" id="az-bearbeiten">
  <form method="post" action="/zugaenge/aendern" id="az-bearbeiten-form">
    <?= csrf_field() ?><input type="hidden" name="id">
    <h3>Zugang ändern</h3>
    <?= $felder('edit', false) ?>
    <p class="mut klein">Das Token bleibt unverändert. Neue Berechtigungen gelten ab sofort, auch für einen gerade aktiven Zugang.</p>
    <menu><button type="button" class="knopf" data-az-zu>Abbrechen</button><button type="submit" class="knopf primaer">Speichern</button></menu>
  </form>
</dialog>
<dialog class="az-dialog" id="az-frage">
  <form method="post" action="/zugaenge/aktivieren" id="az-frage-form">
    <?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="zurueck" value="/zugaenge">
    <h3 id="az-frage-titel"></h3>
    <p id="az-frage-text"></p>
    <menu><button type="button" class="knopf" data-az-zu>Abbrechen</button><button type="submit" class="knopf primaer" id="az-frage-ok">OK</button></menu>
  </form>
</dialog>
<?php endif; ?>
<script src="/assets/zugaenge.js?v=<?= filemtime(FCPATH . 'assets/zugaenge.js') ?>"></script>
</body>
</html>
