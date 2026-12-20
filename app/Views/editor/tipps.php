<?= view('editor/kopf', ['seite' => 'tipps']) ?>
<?php // Stefan, 20.12.2026: links die Überschriften, rechts der angeklickte Tipp; Inhalt unverändert ?>
<main class="tipps-seite">
  <nav class="tipps-liste" aria-label="Tipps">
    <p class="mut klein">Dinge, die hier anders laufen als gewohnt oder die man schlicht wissen muss.</p>
    <?php foreach ($tipps as $i => $t): ?>
      <a href="#tipp-<?= esc($t['id'] ?? $i + 1, 'attr') ?>" data-ziel="tipp-<?= esc($t['id'] ?? $i + 1, 'attr') ?>"<?= $i === 0 ? ' class="aktiv"' : '' ?>><?= esc($t['titel']) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="tipps-inhalt">
  <?php foreach ($tipps as $i => $t): ?>
  <section class="tipp" id="tipp-<?= esc($t['id'] ?? $i + 1, 'attr') ?>"<?= $i === 0 ? '' : ' hidden' ?>>
    <h3><?= esc($t['titel']) ?></h3>
    <p><?= esc($t['text']) ?></p>
    <?php if ($t['code'] !== null): ?><pre class="tipp-code"><code><?= esc($t['code']) ?></code></pre><?php endif; ?>
    <?php if (! empty($t['tasten'])): // Tastenkürzel des Editors (Editor-Modernisierung, 20.12.2026) ?>
    <table class="tipp-tasten"><thead><tr><th>Tastenkürzel</th><th>Funktion</th></tr></thead><tbody>
      <?php foreach ($t['tasten'] as [$k, $f]): ?><tr><td><kbd><?= esc($k) ?></kbd></td><td><?= esc($f) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
    <?php if ($t['ki'] !== null): ?>
    <div class="ki-satz">
      <span class="ki-satz-marke">Satz für die KI</span>
      <p><?= esc($t['ki']) ?></p>
      <div class="ki-satz-knoepfe">
        <button type="button" class="knopf klein" data-kopieren="<?= esc($t['ki'], 'attr') ?>">Kopieren</button>
        <?php if (in_array('ki', $rechte, true)): ?><a class="knopf klein sekundaer" href="/ki?prompt=<?= rawurlencode($t['ki']) ?>">In die KI-Seite übernehmen</a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
  </div>
</main>
<script>
(function () {
  var links = document.querySelectorAll('.tipps-liste a[data-ziel]'), tipps = document.querySelectorAll('.tipps-inhalt .tipp');
  function zeigen(id) {
    var gefunden = false;
    tipps.forEach(function (t) { var an = t.id === id; t.hidden = !an; if (an) gefunden = true; });
    if (!gefunden) { tipps[0].hidden = false; id = tipps[0].id; }
    links.forEach(function (l) { l.classList.toggle('aktiv', l.dataset.ziel === id); });
  }
  links.forEach(function (l) { l.addEventListener('click', function (e) { e.preventDefault(); history.replaceState(null, '', '#' + l.dataset.ziel); zeigen(l.dataset.ziel); document.querySelector('.tipps-inhalt').scrollTop = 0; }); });
  if (location.hash) zeigen(location.hash.slice(1));
  window.addEventListener('hashchange', function () { zeigen(location.hash.slice(1)); });
  document.querySelectorAll('[data-kopieren]').forEach(function (b) {
    b.addEventListener('click', function () {
      navigator.clipboard.writeText(b.dataset.kopieren).then(function () { var t = b.textContent; b.textContent = 'Kopiert'; setTimeout(function () { b.textContent = t; }, 1500); });
    });
  });
})();
</script>
</body>
</html>
