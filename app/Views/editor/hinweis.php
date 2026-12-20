<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="/favicon.ico">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<meta name="robots" content="noindex">
<title>Skaldwerk</title>
<style>
  body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:#f6f4ef;color:#2b2a27}
  main{max-width:30rem;padding:2rem;text-align:center}
  h1{font-size:1.1rem;letter-spacing:.08em;text-transform:uppercase;color:#8a8478;margin:0 0 1rem;font-weight:600}
  p{font-size:1.1rem;line-height:1.5;margin:0 0 1.25rem}
  a{display:inline-block;padding:.6rem 1.1rem;border-radius:.4rem;background:#2b2a27;color:#fff;text-decoration:none}
</style>
</head>
<body>
<main>
  <h1>Skaldwerk<?= $kennung ? ' · ' . esc($kennung) : '' ?></h1>
  <p><?= esc($text) ?></p>
  <?php if ($rueckkehr): ?><a href="<?= esc($rueckkehr, 'attr') ?>">Zurück zur Verwaltung</a><?php endif; ?>
</main>
</body>
</html>
