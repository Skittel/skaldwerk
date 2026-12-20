<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="/favicon.ico">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<meta name="robots" content="noindex">
<title><?= esc($webseite['name']) ?> · Skaldwerk</title>
<link rel="stylesheet" href="/assets/editor.css?v=<?= filemtime(FCPATH . 'assets/editor.css') ?>">
</head>
<body>
<header class="kopf">
  <?php // Icons vor den Menüpunkten (Stefan, 20.12.2026), Strich-Icons wie in der Dateileiste
  $navIkon = static fn (string $n): string => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
      'start'      => '<path d="M3 11 12 3l9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
      'vorschau'   => '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
      'ki'         => '<path d="M12 3v3"/><path d="M8 6h8a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3Z"/><path d="M9 12h.01M15 12h.01"/><path d="M9 15h6"/><path d="M2 12h3M19 12h3"/>',
      'bilder'     => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
      'editor'     => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
      'verlauf'    => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 8v4l3 2"/>',
      'verbrauch'  => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
      'tipps'      => '<path d="M9 18h6"/><path d="M10 21h4"/><path d="M8 13a6 6 0 1 1 8 0c-1 1-1.5 2-1.5 3h-5c0-1-.5-2-1.5-3Z"/>',
      'vorschauen' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
      'zugaenge'   => '<circle cx="8" cy="15" r="4"/><path d="m10.9 12.1 9.1-9.1"/><path d="m16 7 3 3"/><path d="m13 10 2 2"/>',
  ][$n] . '</svg>';  ?>

  <div class="kopf-oben">
    <a class="logo" href="/" title="Skaldwerk – zur Startseite"><img src="/assets/skaldwerk-logo.svg" alt="Skaldwerk" width="123" height="28"></a>
    <span class="kopf-strich" aria-hidden="true"></span>
    <span class="seitenname"><?= esc($webseite['name']) ?></span>
    <?php // Stefan, 20.12.2026: statt „(kennung)“ ein Info-Icon, das Kennung (mit Kopieren) und technische Angaben aufklappt ?>
    <details class="menue-info">
      <summary class="ikon" data-tipp="Technische Angaben zur Webseite" aria-label="Technische Angaben"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/></svg></summary>
      <div class="menue info">
        <dl>
          <dt>Kennung</dt><dd><code><?= esc($webseite['kennung']) ?></code> <button type="button" class="ikon kopieren" data-kopieren="<?= esc($webseite['kennung'], 'attr') ?>" title="Kennung kopieren" aria-label="Kennung kopieren"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg></button></dd>
          <dt>Editor</dt><dd><code><?= esc($_SERVER['HTTP_HOST'] ?? '') ?></code></dd>
          <?php if (! empty($vorschauUrl)): ?><dt>Vorschau</dt><dd><a href="<?= esc($vorschauUrl, 'attr') ?>" target="skaldwerk-vorschau" rel="noopener"><?= esc(preg_replace('#^https?://#', '', (string) $vorschauUrl)) ?></a></dd><?php endif; ?>
          <?php if (! empty($letzter)): ?><dt>Letzte Änderung</dt><dd><?= esc(substr((string) $letzter['zeit'], 0, 16)) ?> · <?= esc($letzter['akteur_name']) ?></dd><?php endif; ?>
          <dt>Sprache</dt><dd><?= esc($webseite['sprache'] ?? 'de') ?></dd>
          <dt>Verlauf</dt><dd><?= ($webseite['verlauf_tage'] ?? null) === null ? 'unbegrenzt' : (int) $webseite['verlauf_tage'] . ' Tage' ?></dd>
          <dt>Angelegt</dt><dd><?= esc(substr((string) ($webseite['created_at'] ?? ''), 0, 10)) ?></dd>
          <dt>Skaldwerk</dt><dd><?= esc(SKALDWERK_VERSION) ?></dd>
        </dl>
      </div>
    </details>
    <div class="rechts">
      <?php if ($knoepfe !== []): // Knöpfe der Verwaltung (Vertrag 4.2) als Menü „Kuratoron“ (Stefan, 20.12.2026) ?>
      <details class="menue-kuratoron">
        <summary class="knopf">Kuratoron ▾</summary>
        <div class="menue">
          <?php foreach ($knoepfe as $k):
              $q = array_merge((array) ($k['parameter'] ?? []), ['sitzung_id' => $sitzung['id'], 'kennung' => $webseite['kennung']]);
              $url = $k['url'] . (str_contains($k['url'], '?') ? '&' : '?') . http_build_query($q); ?>
            <a class="menue-eintrag <?= esc($k['optik'] ?? 'neutral', 'attr') ?>" href="<?= esc($url, 'attr') ?>" target="<?= esc($k['ziel'] ?? '_self', 'attr') ?>"<?= ! empty($k['bestaetigung']) ? ' onclick="return confirm(' . esc(json_encode($k['bestaetigung']), 'attr') . ')"' : '' ?>><?= esc($k['text']) ?></a>
          <?php endforeach; ?>
        </div>
      </details>
      <?php endif; ?>
      <details class="menue-wer">
        <summary class="knopf still" title="Sitzung <?= esc($sitzung['id'], 'attr') ?>"><?= esc($sitzung['benutzer_name']) ?> ▾</summary>
        <div class="menue">
          <div class="mut klein">Sitzung läuft ab <?= esc(substr((string) $sitzung['laeuft_ab'], 11, 5)) ?> Uhr</div>
          <?php if ($vorschauUrl): ?><a class="menue-eintrag" href="<?= esc($vorschauUrl, 'attr') ?>" target="skaldwerk-vorschau" rel="noopener">Vorschau in neuem Tab ↗</a><?php endif; ?>
          <a class="menue-eintrag<?= ($seite ?? '') === 'verbrauch' ? ' aktiv' : '' ?>" href="/verbrauch"><?= $navIkon('verbrauch') ?> Verbrauch <span class="mut klein">KI-Kosten und Monatslimit</span></a>
          <form method="post" action="/abmelden"><?= csrf_field() ?><button class="knopf still" type="submit">Abmelden</button></form>
        </div>
      </details>
    </div>
  </div>
  <?php // „Online stellen“ unter dem Namen (Stefan, 20.12.2026): wie der Kuratoron-Knopf mit online=1, vorher Pflichtfeld Beschreibung
  $onlineKnopf = null;
  foreach ($knoepfe as $k) { if ((string) ((array) ($k['parameter'] ?? []))['online'] ?? '' === '1') { $onlineKnopf = $k; break; } }
  if ($onlineKnopf !== null) { $onlineQ = array_merge((array) $onlineKnopf['parameter'], ['sitzung_id' => $sitzung['id'], 'kennung' => $webseite['kennung']]); } ?>
  <div class="kopf-unten">
  <?php $navEintraege = [ // href, Schlüssel, Text, sichtbar, Tooltip (Stefan, 20.12.2026)
      ['/', 'start', 'Start', true, 'Willkommensseite mit Vorschau, Kennzahlen und den letzten Änderungen'],
      ['/vorschau', 'vorschau', 'Vorschau', true, 'Arbeitsstand in Desktop-, Tablet- und Handygröße ansehen'],
      ['/ki', 'ki', 'KI', in_array('ki', $rechte, true), 'Der KI einen Auftrag in eigenen Worten geben'],
      ['/bilder', 'bilder', 'Bilder', true, 'Bilder der Webseite ansehen, mit KI erzeugen oder bearbeiten'],
      ['/dateien', 'editor', 'Dateien', true, 'Alle Dateien der Webseite, Editor für Text und Code'],
      ['/verlauf', 'verlauf', 'Verlauf', true, 'Jede Änderung mit Zusammenfassung, jeder frühere Stand wiederherstellbar'],
      ['/vorschauen', 'vorschauen', 'Kundenvorschau', in_array('vorschau_kunde', $rechte, true), 'Vorschau-Links für Kundinnen und Kunden anlegen und widerrufen'],
  ]; ?>
  <nav class="haupt" aria-label="Bereiche">
    <?php // Reihenfolge für Menschen, die vor allem mit der KI arbeiten (Stefan, 20.12.2026) ?>
    <?php foreach ($navEintraege as [$href, $key, $text, $zeigen, $tipp]): if (! $zeigen) { continue; } ?>
      <a href="<?= $href ?>" class="<?= ($seite ?? '') === $key ? 'aktiv' : '' ?>" data-tipp="<?= esc($tipp, 'attr') ?>"><?= $navIkon($key) ?><span><?= esc($text) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="kopf-rechts">
  <a class="knopf tipps-knopf<?= ($seite ?? '') === 'tipps' ? ' aktiv' : '' ?>" href="/tipps" data-tipp="Tipps: was in dieser Umgebung anders läuft, mit Sätzen zum Kopieren für die KI" aria-label="Tipps"><?= $navIkon('tipps') ?></a>
  <?php if ($onlineKnopf !== null): ?>
    <button type="button" class="knopf primaer online-knopf" data-dialog-kopf="online" data-tipp="<?= esc($onlineKnopf['text'], 'attr') ?> – vorher eine kurze Beschreibung eingeben">Online stellen</button>
    <dialog id="dialog-online">
      <form method="get" action="<?= esc($onlineKnopf['url'], 'attr') ?>">
        <?php foreach ($onlineQ as $n => $v): ?><input type="hidden" name="<?= esc($n, 'attr') ?>" value="<?= esc((string) $v, 'attr') ?>"><?php endforeach; ?>
        <h3>Online stellen</h3>
        <p class="mut klein">Der aktuelle Arbeitsstand wird als Besucherversion erstellt und sofort online gestellt. Bis Wächter und Webnodes sie ausliefern, dauert es in der Regel zwei bis drei Minuten.</p>
        <label>Was wurde geändert? <span class="mut">(steht bei der Version in Kuratoron)</span><input name="remark" required minlength="3" maxlength="180" autocomplete="off" placeholder="z. B. Öffnungszeiten aktualisiert, neue Leistungsseite"></label>
        <menu><button type="button" class="knopf" data-schliessen>Abbrechen</button><button type="submit" class="knopf primaer">Jetzt online stellen</button></menu>
      </form>
    </dialog>
  <?php endif; ?>
  </div>
  </div>
</header>
<script>document.querySelectorAll('.menue-info [data-kopieren]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); navigator.clipboard.writeText(b.dataset.kopieren).then(function () { b.classList.add('ok'); b.title = 'Kopiert'; setTimeout(function () { b.classList.remove('ok'); b.title = 'Kennung kopieren'; }, 1500); }); }); });
document.querySelectorAll('[data-dialog-kopf]').forEach(function (b) { b.addEventListener('click', function () { var d = document.getElementById('dialog-' + b.dataset.dialogKopf); if (!d) return; d.showModal(); var i = d.querySelector('input:not([type=hidden])'); if (i) i.focus(); }); });
document.querySelectorAll('#dialog-online [data-schliessen]').forEach(function (b) { b.addEventListener('click', function () { b.closest('dialog').close(); }); });
// Eigene Tooltips (Stefan, 20.12.2026): dunkelblau, 500 ms Verzögerung, 8 px Abstand; title-Attribute der Icon-Knöpfe werden übernommen
(function () {
  document.querySelectorAll('.ikon[title], .ikon-knopf[title], .umschalter button[title], .knopf.still[title]').forEach(function (el) { if (!el.dataset.tipp) { el.dataset.tipp = el.title; el.removeAttribute('title'); } });
  var box = null, timer = null;
  function zeigen(el) {
    verstecken(); box = document.createElement('div'); box.className = 'sw-tipp'; box.setAttribute('role', 'tooltip'); box.textContent = el.dataset.tipp; document.body.appendChild(box);
    var r = el.getBoundingClientRect(), b = box.getBoundingClientRect();
    var links = Math.max(8, Math.min(window.innerWidth - b.width - 8, r.left + r.width / 2 - b.width / 2)), oben = r.bottom + 8;
    if (oben + b.height > window.innerHeight - 8) oben = r.top - b.height - 8;
    box.style.left = links + 'px'; box.style.top = oben + 'px'; box.classList.add('da');
  }
  function verstecken() { clearTimeout(timer); if (box) { box.remove(); box = null; } }
  document.addEventListener('mouseover', function (e) { var el = e.target.closest('[data-tipp]'); if (!el || !el.dataset.tipp) return; clearTimeout(timer); timer = setTimeout(function () { zeigen(el); }, 500); });
  document.addEventListener('mouseout', function (e) { var el = e.target.closest('[data-tipp]'); if (el && !el.contains(e.relatedTarget)) verstecken(); });
  document.addEventListener('focusin', function (e) { var el = e.target.closest('[data-tipp]'); if (el && el.dataset.tipp) zeigen(el); });
  document.addEventListener('focusout', verstecken); document.addEventListener('pointerdown', verstecken); window.addEventListener('scroll', verstecken, true);
})();
document.addEventListener('click', function (e) { document.querySelectorAll('details.menue-info[open], details.menue-wer[open], details.menue-kuratoron[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });</script>
<?php if ($m = session()->getFlashdata('meldung')): ?><div class="meldung <?= esc(session()->getFlashdata('meldung_art') ?? 'ok', 'attr') ?>"><?= esc($m) ?></div><?php endif; ?>
<?php if ($kiAktiv): ?>
  <div class="hinweis ki">Ein KI-Lauf arbeitet gerade am Arbeitsstand. Solange ist nur Lesen möglich.</div>
<?php elseif (! $haelt): ?>
  <div class="hinweis">
    Nur lesen –
    <?php if ($sperre['art'] === 'frei'): ?>die Bearbeitung ist frei.
    <?php elseif ($sperre['art'] === 'api_zugang'): ?><?= esc($sperre['inhaber']) ?> ist bis <?= esc(substr((string) $sperre['bis'], 11, 5)) ?> aktiv.
    <?php else: ?><?= esc($sperre['inhaber']) ?> bearbeitet seit <?= esc(substr((string) $sperre['seit'], 11, 5)) ?>.<?php endif; ?>
    <?php if (in_array('bearbeiten', $rechte, true) && $sperre['art'] !== 'api_zugang'): ?>
      <form class="inline" method="post" action="/uebernehmen"><?= csrf_field() ?><button class="knopf klein" type="submit"><?= $sperre['art'] === 'frei' ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen' ?></button></form>
    <?php endif; ?>
  </div>
<?php endif; ?>
