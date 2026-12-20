<?= view('editor/kopf', ['seite' => 'verbrauch']) ?>
<?php use App\Libraries\Ki\Kosten; ?>
<main class="verlauf">
  <h2>Verbrauch</h2>
  <p class="mut">KI-Kosten dieser Webseite zum Verkaufspreis, alle Personen und API-Zugänge zusammen.
    Diesen Monat <?= esc(Kosten::euro($limit['verbraucht'])) ?><?= $limit['limit'] !== null ? ' von ' . esc(Kosten::euro((float) $limit['limit'])) . ' Monatslimit' : ', kein Monatslimit' ?>.</p>
  <div class="monate">
  <?php foreach ($monate as $m): ?>
    <section class="monat">
      <h3><?= esc($m['name']) ?></h3>
      <p class="gross"><?= esc(Kosten::euro($m['vk_cent'])) ?></p>
      <p class="mut"><?= (int) $m['laeufe'] ?> KI-Läufe<?= $m['bilder'] ? ', davon ' . (int) $m['bilder'] . ' Bilder' : '' ?> · <?= number_format($m['token_ein'], 0, ',', '.') ?> Token ein, <?= number_format($m['token_aus'], 0, ',', '.') ?> aus</p>
      <?php if ($m['personen'] !== []): ?>
      <table>
        <thead><tr><th>Wer</th><th class="zahl">Läufe</th><th class="zahl">Euro</th></tr></thead>
        <tbody>
        <?php foreach ($m['personen'] as $p): ?>
          <tr><td><?= esc($p['name']) ?></td><td class="zahl"><?= (int) $p['laeufe'] ?></td><td class="zahl"><?= esc(Kosten::euro($p['vk_cent'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
  </div>
</main>
</body>
</html>
