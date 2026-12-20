<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="/favicon.ico">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<title>Skaldwerk</title>
<style>
  body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:#1f1d1a;color:#efe9dd}
  main{max-width:34rem;padding:2rem;text-align:center}
  h1{font-size:2rem;letter-spacing:.08em;text-transform:uppercase;margin:0 0 .75rem;font-weight:600}
  p{color:#bdb4a4;line-height:1.5;margin:0 0 .5rem}
  code{color:#e4b363}
</style>
</head>
<body>
<main>
  <h1>Skaldwerk</h1>
  <p>Hosting für statische Webseiten mit KI-Anbindung, ohne eigene Verwaltung.</p>
  <p>Verwaltungs-API unter <code>/api/v1/</code>, Editor je Webseite unter <code>&lt;kennung&gt;.<?= esc(config('Skaldwerk')->domain) ?></code>.</p>
  <p>Version <?= esc(SKALDWERK_VERSION) ?></p>
</main>
</body>
</html>
