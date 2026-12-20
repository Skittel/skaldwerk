<?= view('editor/kopf', ['seite' => 'vorschauen']) ?>
<main class="ki">
  <h2>Kundenvorschau</h2>
  <p class="mut">Ein Kundenvorschau-Link zeigt den aktuellen Arbeitsstand ohne Anmeldung – zum Abstimmen mit dem Kunden. Er läuft nach der gewählten Zeit ab und lässt sich jederzeit widerrufen. Jede Ausgabe steht im Log.</p>
  <?php if ($darf): ?>
  <form method="post" action="/vorschauen/anlegen" class="ki-form">
    <?= csrf_field() ?>
    <div class="ki-zeile">
      <label>Kommentar <input name="kommentar" placeholder="z. B. Abstimmung Startseite" size="32" maxlength="191"></label>
      <label>Gültig <select name="tage"><?php foreach ($dauern as $t => $txt): ?><option value="<?= $t ?>"<?= $t === 7 ? ' selected' : '' ?>><?= esc($txt) ?></option><?php endforeach; ?></select></label>
      <button class="knopf primaer" type="submit">Link erzeugen</button>
    </div>
  </form>
  <?php else: ?>
  <p class="hinweis">Kundenvorschau-Links ausgeben kann nur, wer das Recht „vorschau_kunde“ hat.</p>
  <?php endif; ?>

  <h3>Ausgegebene Links <span class="mut">(<?= count($liste) ?>)</span></h3>
  <?php if ($liste === []): ?><p class="mut">Noch keine.</p><?php else: ?>
  <table>
    <thead><tr><th>Link</th><th>Kommentar</th><th>Ausgegeben</th><th>Gültig bis</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($liste as $v): ?>
      <tr>
        <td><?php if ($v['gueltig']): ?><a href="<?= esc($v['url'], 'attr') ?>" target="_blank" rel="noopener" class="pfadname"><?= esc($v['url']) ?></a><?php elseif ($v['widerrufen_am']): ?><span class="status abgebrochen">widerrufen <?= esc(substr($v['widerrufen_am'], 0, 16)) ?></span><?php else: ?><span class="status">abgelaufen</span><?php endif; ?></td>
        <td><?= esc($v['kommentar'] ?? '') ?></td>
        <td class="nowrap"><?= esc(substr($v['angelegt_am'], 0, 16)) ?><br><span class="mut"><?= esc($v['ausgegeben_von']) ?></span></td>
        <td class="nowrap"><?= esc(substr($v['gueltig_bis'], 0, 16)) ?></td>
        <td class="nowrap"><?php if ($darf && $v['gueltig']): ?><form class="inline" method="post" action="/vorschauen/widerrufen" onsubmit="return confirm('Diesen Link widerrufen?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><button class="knopf klein still" type="submit">Widerrufen</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if (in_array('api_zugang', $rechte, true)): // Stefan, 20.12.2026: API-Zugänge hier, hinter einer Trennlinie, ausklappbar; Zustand je Sitzung ?>
  <hr class="trennlinie">
  <details class="klapp" id="zugaenge">
    <summary><span class="klapp-pfeil">▸</span> API-Zugänge <span class="mut klein">für KI-Agenten auf anderen Servern</span></summary>
    <div class="klapp-inhalt">
      <?= view('editor/_zugaenge', $zugaenge) ?>
    </div>
  </details>
  <script>(function(d){try{if(sessionStorage.getItem('sw-zugaenge-offen')==='1'||location.hash==='#zugaenge')d.open=true;}catch(e){}d.addEventListener('toggle',function(){try{sessionStorage.setItem('sw-zugaenge-offen',d.open?'1':'0');}catch(e){}});})(document.getElementById('zugaenge'));</script>
  <?php endif; ?>
</main>
</body>
</html>
