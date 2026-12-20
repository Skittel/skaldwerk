<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="/favicon.ico">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<meta name="robots" content="noindex">
<title><?= esc($webseite['name']) ?> · Skaldwerk</title>
<style>
  :root{--bg:#f6f4ef;--ink:#2b2a27;--mut:#6b675f;--line:#e2ddd2;--akzent:#b5473f}
  body{margin:0;font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink)}
  header{display:flex;flex-wrap:wrap;align-items:center;gap:.75rem;padding:.75rem 1rem;background:#fff;border-bottom:1px solid var(--line)}
  header h1{font-size:1rem;margin:0;font-weight:600}
  header .wer{color:var(--mut);font-size:.9rem}
  .knopf{display:inline-block;padding:.45rem .85rem;border-radius:.4rem;border:1px solid var(--line);background:#fff;color:var(--ink);text-decoration:none;font-size:.9rem;cursor:pointer}
  .knopf.primaer{background:var(--ink);color:#fff;border-color:var(--ink)}
  .knopf.sekundaer{border-color:var(--ink)}
  .knopf.warnung{border-color:var(--akzent);color:var(--akzent)}
  .rechts{margin-left:auto;display:flex;gap:.5rem;align-items:center}
  .hinweis{padding:.6rem 1rem;background:#fff6e5;border-bottom:1px solid #f0dfb8;font-size:.95rem}
  .meldung{padding:.6rem 1rem;background:#e8f3ea;border-bottom:1px solid #c9e2cf;font-size:.95rem}
  main{padding:1.5rem 1rem;max-width:60rem}
  dl{display:grid;grid-template-columns:max-content 1fr;gap:.35rem 1rem;color:var(--mut)}
  dd{margin:0;color:var(--ink)}
  form.inline{display:inline}
</style>
</head>
<body>
<header>
  <h1><?= esc($webseite['name']) ?> <span class="wer">· <?= esc($webseite['kennung']) ?></span></h1>
  <span class="wer"><?= esc($sitzung['benutzer_name']) ?></span>
  <?php foreach ($knoepfe as $k): if (($k['stelle'] ?? 'kopf') !== 'kopf') continue;
      $q = array_merge($k['parameter'] ?? [], ['sitzung_id' => $sitzung['id'], 'kennung' => $webseite['kennung']]);
      $url = $k['url'] . (str_contains($k['url'], '?') ? '&' : '?') . http_build_query($q); ?>
    <a class="knopf <?= esc($k['optik'] ?? 'neutral', 'attr') ?>" href="<?= esc($url, 'attr') ?>" target="<?= esc($k['ziel'] ?? '_self', 'attr') ?>"<?= ! empty($k['bestaetigung']) ? ' onclick="return confirm(' . esc(json_encode($k['bestaetigung']), 'attr') . ')"' : '' ?>><?= esc($k['text']) ?></a>
  <?php endforeach; ?>
  <div class="rechts">
    <?php if ($vorschauUrl): ?><a class="knopf" href="<?= esc($vorschauUrl, 'attr') ?>" target="_blank" rel="noopener">Vorschau</a><?php endif; ?>
    <form class="inline" method="post" action="/abmelden"><?= csrf_field() ?><button class="knopf" type="submit">Abmelden</button></form>
  </div>
</header>
<?php if ($m = session()->getFlashdata('meldung')): ?><div class="meldung"><?= esc($m) ?></div><?php endif; ?>
<?php if (! $haelt): ?>
  <div class="hinweis">
    <?php if ($sperre['art'] === 'frei'): ?>Sie befinden sich im Lesemodus.
    <?php elseif ($sperre['art'] === 'api_zugang'): ?>Diese Website wird derzeit über den API-Zugang „<?= esc($sperre['inhaber']) ?>“ bearbeitet (bis <?= esc(substr((string) $sperre['bis'], 11, 5)) ?> Uhr).
    <?php else: ?>Diese Website wird derzeit von <?= esc($sperre['inhaber']) ?> bearbeitet (seit <?= esc(substr((string) $sperre['seit'], 11, 5)) ?> Uhr).<?php endif; ?>
    <?php if (in_array('bearbeiten', $rechte, true) && $sperre['art'] !== 'api_zugang'): ?>
      <form class="inline" method="post" action="/uebernehmen"><?= csrf_field() ?><button class="knopf" type="submit"><?= $sperre['art'] === 'frei' ? 'Bearbeitung beginnen' : 'Bearbeitung übernehmen' ?></button></form>
    <?php endif; ?>
  </div>
<?php endif; ?>
<main>
  <p>Der Editor entsteht gerade. Diese Schale zeigt bereits Sitzung, Rechte, Sperre, Vorschau und die Knöpfe der Verwaltung.</p>
  <dl>
    <dt>Sitzung</dt><dd><?= esc($sitzung['id']) ?>, läuft ab <?= esc(substr((string) $sitzung['laeuft_ab'], 0, 16)) ?></dd>
    <dt>Rechte</dt><dd><?= esc(implode(', ', $rechte) ?: '– (nur lesen)') ?></dd>
    <dt>Bearbeitung</dt><dd><?= $haelt ? 'Du' : esc($sperre['art'] === 'frei' ? 'frei' : $sperre['inhaber']) ?></dd>
    <dt>Monatslimit</dt><dd><?= $webseite['limit_monat_cent'] === null ? 'unbegrenzt' : number_format((int) $webseite['limit_monat_cent'] / 100, 2, ',', '.') . ' €' ?></dd>
  </dl>
</main>
</body>
</html>
