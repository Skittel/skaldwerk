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
      <button type="button" class="knopf klein" id="vorschau-neu" title="Rahmen neu laden">↻ Neu laden</button>
      <a class="knopf klein" href="<?= esc($ziel, 'attr') ?>" target="skaldwerk-vorschau" rel="noopener">In neuem Tab ↗</a>
    <?php endif; ?>
  </div>
  <?php if ($ziel): ?>
    <div class="rahmen rahmen-<?= $ansicht ?>" style="--b:<?= $breite ?>px;--h:<?= $hoehe ?>px">
      <iframe id="vorschau-rahmen" src="<?= esc($ziel, 'attr') ?>" title="Vorschau des Arbeitsstands" width="<?= $breite ?>" height="<?= $hoehe ?>" loading="eager"></iframe>
    </div>
  <?php else: ?>
    <p class="mut">Für diese Sitzung gibt es keine Vorschau-Adresse. Bitte neu anmelden.</p>
  <?php endif; ?>
</main>
<script>
(function () {
  var f = document.getElementById('vorschau-rahmen'), b = document.getElementById('vorschau-neu');
  if (b && f) b.addEventListener('click', function () { f.src = f.src; });
  // Rahmen verkleinern, wenn der Bildschirm schmaler ist als die gewählte Breite (Mobilgeräte)
  var r = document.querySelector('.rahmen');
  function passen() { if (!r) return; var platz = r.parentElement.clientWidth - 8, breite = parseInt(getComputedStyle(r).getPropertyValue('--b')); var s = platz < breite ? platz / breite : 1; r.style.setProperty('--s', s); }
  passen(); addEventListener('resize', passen);
})();
</script>
</body>
</html>
