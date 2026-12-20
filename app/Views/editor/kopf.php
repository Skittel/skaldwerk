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
  <div class="kopf-oben">
    <a class="logo" href="/" title="Skaldwerk – zur Startseite"><img src="/assets/skaldwerk-logo.svg" alt="Skaldwerk" width="123" height="28"></a>
    <span class="kopf-strich" aria-hidden="true"></span>
    <span class="seitenname"><?= esc($webseite['name']) ?></span>
    <?php // Stefan, 20.12.2026: statt „(kennung)“ ein Info-Icon, das Kennung (mit Kopieren) und technische Angaben aufklappt ?>
    <details class="menue-info">
      <summary class="ikon" title="Technische Angaben zur Webseite" aria-label="Technische Angaben"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/></svg></summary>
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
          <form method="post" action="/abmelden"><?= csrf_field() ?><button class="knopf still" type="submit">Abmelden</button></form>
        </div>
      </details>
    </div>
  </div>
  <nav class="haupt" aria-label="Bereiche">
    <?php // Reihenfolge für Menschen, die vor allem mit der KI arbeiten (Stefan, 20.12.2026) ?>
    <a href="/" class="<?= ($seite ?? '') === 'start' ? 'aktiv' : '' ?>">Start</a>
    <a href="/vorschau" class="<?= ($seite ?? '') === 'vorschau' ? 'aktiv' : '' ?>">Vorschau</a>
    <?php if (in_array('ki', $rechte, true)): ?><a href="/ki" class="<?= ($seite ?? '') === 'ki' ? 'aktiv' : '' ?>">KI</a><?php endif; ?>
    <a href="/bilder" class="<?= ($seite ?? '') === 'bilder' ? 'aktiv' : '' ?>">Bilder</a>
    <a href="/dateien" class="<?= ($seite ?? '') === 'editor' ? 'aktiv' : '' ?>">Dateien</a>
    <a href="/verlauf" class="<?= ($seite ?? '') === 'verlauf' ? 'aktiv' : '' ?>">Verlauf</a>
    <a href="/verbrauch" class="<?= ($seite ?? '') === 'verbrauch' ? 'aktiv' : '' ?>">Verbrauch</a>
    <a href="/tipps" class="<?= ($seite ?? '') === 'tipps' ? 'aktiv' : '' ?>">Tipps</a>
    <?php if (in_array('vorschau_kunde', $rechte, true)): ?><a href="/vorschauen" class="<?= ($seite ?? '') === 'vorschauen' ? 'aktiv' : '' ?>">Kundenvorschau</a><?php endif; ?>
    <?php if (in_array('api_zugang', $rechte, true)): ?><a href="/zugaenge" class="<?= ($seite ?? '') === 'zugaenge' ? 'aktiv' : '' ?>">Zugänge</a><?php endif; ?>
  </nav>
</header>
<script>document.querySelectorAll('.menue-info [data-kopieren]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); navigator.clipboard.writeText(b.dataset.kopieren).then(function () { b.classList.add('ok'); b.title = 'Kopiert'; setTimeout(function () { b.classList.remove('ok'); b.title = 'Kennung kopieren'; }, 1500); }); }); });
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
