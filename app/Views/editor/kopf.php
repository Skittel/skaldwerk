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
    <span class="seitenname"><?= esc($webseite['name']) ?> <span class="mut">(<?= esc($webseite['kennung']) ?>)</span></span>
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
    <a href="/verlauf" class="<?= ($seite ?? '') === 'verlauf' ? 'aktiv' : '' ?>">Verlauf</a>
    <a href="/bilder" class="<?= ($seite ?? '') === 'bilder' ? 'aktiv' : '' ?>">Bilder</a>
    <a href="/dateien" class="<?= ($seite ?? '') === 'editor' ? 'aktiv' : '' ?>">Dateien</a>
    <a href="/verbrauch" class="<?= ($seite ?? '') === 'verbrauch' ? 'aktiv' : '' ?>">Verbrauch</a>
    <a href="/tipps" class="<?= ($seite ?? '') === 'tipps' ? 'aktiv' : '' ?>">Tipps</a>
    <?php if (in_array('vorschau_kunde', $rechte, true)): ?><a href="/vorschauen" class="<?= ($seite ?? '') === 'vorschauen' ? 'aktiv' : '' ?>">Kundenvorschau</a><?php endif; ?>
    <?php if (in_array('api_zugang', $rechte, true)): ?><a href="/zugaenge" class="<?= ($seite ?? '') === 'zugaenge' ? 'aktiv' : '' ?>">Zugänge</a><?php endif; ?>
  </nav>
</header>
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
