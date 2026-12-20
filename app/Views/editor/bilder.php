<?= view('editor/kopf', ['seite' => 'bilder']) ?>
<?php
$darfKi = $haelt && ! $kiAktiv && in_array('ki', $rechte, true);
$schreiben = $haelt && ! $kiAktiv && in_array('bearbeiten', $rechte, true);
$kosten = \App\Libraries\Ki\Kosten::euro(\App\Libraries\Ki\Kosten::vkCent($anbieter->ekCent(1280, 720), (float) $webseite['faktor']));
?>
<main class="ki bilder">
  <section class="ki-auftrag">
    <h2>Bild erzeugen</h2>
    <form method="post" action="/bilder/erzeugen" class="ki-form">
      <?= csrf_field() ?>
      <textarea name="prompt" rows="3" placeholder="Was soll zu sehen sein? Motiv, Stil, Licht, Stimmung. Kein Text im Bild. Beispiel: Gemütliches Café-Interieur am Morgen, Holztische, warmes Seitenlicht, Fotografie"<?= $darfKi ? '' : ' disabled' ?> required minlength="3"></textarea>
      <div class="ki-zeile">
        <label>Format <select name="format"><?php foreach ($formate as $k => $m): ?><option value="<?= $k ?>"><?= ['quer' => 'Quer 16:9', 'hoch' => 'Hoch 3:4', 'quadrat' => 'Quadrat', 'banner' => 'Banner 3:1'][$k] ?> · <?= $m[0] ?>×<?= $m[1] ?></option><?php endforeach; ?></select></label>
        <label>Varianten <select name="anzahl"><option>1</option><option>2</option><option>3</option><option>4</option></select></label>
        <label>Dateiname <input name="dateiname" placeholder="z. B. titelbild" size="16"></label>
        <?php if (count($stufen) > 1): ?><label>Stufe <select name="stufe"><?php foreach ($stufen as $s): ?><option value="<?= $s ?>"><?= $s ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <span class="mut limit">≈ <?= esc($kosten) ?> je Bild · Diesen Monat: <?= esc(\App\Libraries\Ki\Kosten::euro($limit['verbraucht'])) ?><?= $limit['limit'] !== null ? ' von ' . esc(\App\Libraries\Ki\Kosten::euro((float) $limit['limit'])) : '' ?></span>
        <button class="knopf primaer" type="submit"<?= $darfKi ? '' : ' disabled' ?>>Erzeugen</button>
      </div>
      <p class="mut">Ergebnis landet unter <code>bilder/&lt;name&gt;.webp</code>, bei mehreren Varianten unter <code>bilder/entwuerfe/</code>. Das Stilprofil unten wird jedem Prompt vorangestellt.</p>
    </form>
  </section>

  <section>
    <h3>Stilprofil der Webseite</h3>
    <form method="post" action="/bilder/stilprofil" class="ki-form">
      <?= csrf_field() ?>
      <textarea name="stilprofil" rows="3" placeholder="Farben, Stimmung, Stil, was nie vorkommen soll. Beispiel: Warme Erdtöne, natürliches Licht, ruhige Fotografie ohne Menschen, keine Comic-Optik."<?= $schreiben ? '' : ' disabled' ?>><?= esc((string) ($webseite['stilprofil'] ?? '')) ?></textarea>
      <div class="ki-zeile"><span class="mut">Gilt für Bild- und Textläufe dieser Webseite.</span><button class="knopf" type="submit"<?= $schreiben ? '' : ' disabled' ?> style="margin-left:auto">Stilprofil speichern</button></div>
    </form>
  </section>

  <?php if ($entwuerfe !== []): ?>
  <section>
    <h3>Entwürfe <span class="mut">(<?= count($entwuerfe) ?>)</span></h3>
    <p class="mut">Den passenden Entwurf übernehmen, die anderen löschen.</p>
    <div class="galerie">
      <?php foreach ($entwuerfe as $b): $ziel = 'bilder/' . preg_replace('/-\d+\.webp$/', '.webp', basename($b['pfad'])); ?>
        <figure>
          <a href="/dateien?datei=<?= rawurlencode($b['pfad']) ?>"><img src="/datei/laden?pfad=<?= rawurlencode($b['pfad']) ?>" alt="" loading="lazy"></a>
          <figcaption><span class="pfadname"><?= esc(basename($b['pfad'])) ?></span>
            <?php if ($schreiben): ?>
              <form class="inline" method="post" action="/datei/umbenennen"><?= csrf_field() ?><input type="hidden" name="von" value="<?= esc($b['pfad'], 'attr') ?>"><input type="hidden" name="nach" value="<?= esc($ziel, 'attr') ?>"><button class="knopf klein primaer" type="submit" title="nach <?= esc($ziel, 'attr') ?>">Übernehmen</button></form>
              <form class="inline" method="post" action="/datei/loeschen"><?= csrf_field() ?><input type="hidden" name="pfad" value="<?= esc($b['pfad'], 'attr') ?>"><button class="knopf klein still" type="submit">Löschen</button></form>
            <?php endif; ?>
          </figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section>
    <h3>Bilder der Webseite <span class="mut">(<?= count($bilder) ?>)</span></h3>
    <?php if ($bilder === []): ?><p class="mut">Noch keine Bilder.</p><?php else: ?>
    <div class="galerie">
      <?php foreach ($bilder as $b): ?>
        <figure>
          <a href="/dateien?datei=<?= rawurlencode($b['pfad']) ?>"><img src="/datei/laden?pfad=<?= rawurlencode($b['pfad']) ?>" alt="" loading="lazy"></a>
          <figcaption><span class="pfadname" title="<?= esc($b['pfad'], 'attr') ?>"><?= esc($b['pfad']) ?></span><span class="mut"><?= esc(\App\Libraries\Dateien::groesse((int) $b['bytes'])) ?></span></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>
</main>
</body>
</html>
