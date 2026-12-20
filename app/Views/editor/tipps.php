<?= view('editor/kopf', ['seite' => 'tipps']) ?>
<main class="verlauf tipps">
  <h2>Tipps</h2>
  <p class="mut">Dinge, die in dieser Umgebung anders laufen als gewohnt oder die man schlicht wissen muss. Wo ein Satz für die KI dabeisteht, lässt er sich kopieren<?= in_array('ki', $rechte, true) ? ' oder direkt in die KI-Seite übernehmen' : '' ?>.</p>
  <?php foreach ($tipps as $i => $t): ?>
  <section class="tipp" id="tipp-<?= $i + 1 ?>">
    <h3><?= esc($t['titel']) ?></h3>
    <p><?= esc($t['text']) ?></p>
    <?php if ($t['code'] !== null): ?><pre class="tipp-code"><code><?= esc($t['code']) ?></code></pre><?php endif; ?>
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
</main>
<script>
document.querySelectorAll('[data-kopieren]').forEach(function (b) {
  b.addEventListener('click', function () {
    navigator.clipboard.writeText(b.dataset.kopieren).then(function () { var t = b.textContent; b.textContent = 'Kopiert'; setTimeout(function () { b.textContent = t; }, 1500); });
  });
});
</script>
</body>
</html>
