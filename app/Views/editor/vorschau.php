<?= view('editor/kopf', ['seite' => 'vorschau']) ?>
<?php [$breite, $hoehe] = $ansichten[$ansicht]; $ziel = $vorschauUrl ? $vorschauUrl . ($pfad !== '' ? ltrim($pfad, '/') : '') : null; ?>
<main class="vorschau-seite">
  <div class="vorschau-leiste">
    <nav class="umschalter" aria-label="Ansicht">
      <?php foreach ($ansichten as $k => [$b, $h, $name]): ?>
        <a href="/vorschau?ansicht=<?= $k ?><?= $pfad !== '' ? '&amp;pfad=' . rawurlencode($pfad) : '' ?>" class="<?= $k === $ansicht ? 'aktiv' : '' ?>" title="<?= $b ?> × <?= $h ?> Pixel"><?= esc($name) ?></a>
      <?php endforeach; ?>
    </nav>
    <span class="mut klein"><?= $breite ?> × <?= $hoehe ?> · lädt bei jeder Änderung von selbst neu</span>
    <?php if ($ziel): ?>
      <span class="mut klein rahmen-zeit" id="zeit-vorschau"></span>
      <button type="button" class="knopf klein" id="vorschau-neu" title="Rahmen neu laden">↻ Neu laden</button>
      <a class="knopf klein" href="<?= esc($ziel, 'attr') ?>" target="skaldwerk-vorschau" rel="noopener">In neuem Tab ↗</a>
    <?php endif; ?>
  </div>
  <?php if ($ziel): ?>
    <div class="rahmen rahmen-<?= $ansicht ?>" style="--b:<?= $breite ?>px;--h:<?= $hoehe ?>px">
      <div class="geraet"><iframe id="vorschau-rahmen" src="<?= esc($ziel, 'attr') ?>" title="Vorschau des Arbeitsstands" width="<?= $breite ?>" height="<?= $hoehe ?>" loading="eager" data-zeit="zeit-vorschau"></iframe></div>
    </div>
  <?php else: ?>
    <p class="mut">Für diese Sitzung gibt es keine Vorschau-Adresse. Bitte neu anmelden.</p>
  <?php endif; ?>
</main>
<script>
(function () {
  var f = document.getElementById('vorschau-rahmen'), b = document.getElementById('vorschau-neu');
  if (b && f) b.addEventListener('click', function () { f.src = f.src; });
  // Gerät so verkleinern, dass es ganz in die Fläche passt – nichts scrollen (Stefan, 20.12.2026)
  var r = document.querySelector('.rahmen');
  function passen() {
    if (!r) return;
    var cs = getComputedStyle(r), b = parseInt(cs.getPropertyValue('--b')), h = parseInt(cs.getPropertyValue('--h'));
    var rand = parseFloat(cs.paddingLeft) + parseFloat(cs.paddingRight), randO = parseFloat(cs.paddingTop) + parseFloat(cs.paddingBottom);
    var s = Math.min(1, (r.clientWidth - rand - 12) / b, (r.clientHeight - randO - 12) / h);
    r.style.setProperty('--s', Math.max(0.1, s));
  }
  passen(); addEventListener('resize', passen);
})();
</script>
<script src="/assets/rahmen.js?v=<?= filemtime(FCPATH . 'assets/rahmen.js') ?>"></script>
</body>
</html>
