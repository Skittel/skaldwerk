<?= view('editor/kopf', ['seite' => 'verlauf']) ?>
<?php $schreiben = $haelt && ! $kiAktiv && in_array('bearbeiten', $rechte, true); ?>
<main class="verlauf">
  <h2>Verlauf</h2>
  <p class="mut">Jede Änderung legt einen Schnappschuss an. „Zurücksetzen“ macht den Arbeitsstand wieder so wie zu diesem Zeitpunkt; der aktuelle Stand bleibt als Schnappschuss erhalten. Die Kennung benennt einen Eintrag eindeutig, etwa in Rückfragen.</p>
  <table>
    <thead><tr><th>Kennung</th><th>Zeit</th><th>Wer</th><th>Was</th><th>Änderung</th><th class="zahl">Dateien</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($zeilen as $i => $z): $d = $z['diff']; ?>
      <tr id="s<?= (int) $z['id'] ?>"<?= $i === 0 ? ' class="aktuell"' : '' ?>>
        <td class="nowrap"><code class="kennung" title="Kennung dieses Eintrags – für Rückfragen"><?= esc((string) $z['kennung']) ?></code></td>
        <td class="nowrap"><?= esc(substr((string) $z['zeit'], 0, 16)) ?></td>
        <td><?= esc($z['akteur_name']) ?><?= $z['akteur_typ'] !== 'sitzung' ? ' <span class="mut">(' . esc($z['akteur_typ']) . ')</span>' : '' ?></td>
        <td><?= esc($z['bemerkung'] ?: $z['aktion']) ?><?php if (isset($staende[$z['id']])): ?> <span class="marke-stand">Stand <?= (int) $staende[$z['id']] ?></span><?php endif; ?>
          <?php if ($z['zusammenfassung'] !== null && $z['zusammenfassung'] !== ''): ?><div class="zsf"><?= esc($z['zusammenfassung']) ?></div><?php elseif ($z['zusammenfassung_status'] === 'wartet'): ?><div class="zsf mut">Zusammenfassung folgt …</div><?php endif; ?></td>
        <td class="diff">
          <?php foreach (['neu' => '+', 'geaendert' => '~', 'geloescht' => '−'] as $k => $sym): foreach (array_slice($d[$k], 0, 6) as $p): ?><span class="d-<?= $k ?>"><?= $sym ?> <?= esc($p) ?></span><?php endforeach; if (count($d[$k]) > 6): ?><span class="mut">… +<?= count($d[$k]) - 6 ?></span><?php endif; endforeach; ?>
        </td>
        <td class="zahl"><?= (int) $z['dateien'] ?></td>
        <td class="nowrap">
          <?php if ($schreiben && $i > 0): ?>
            <form class="inline" method="post" action="/verlauf/wiederherstellen" onsubmit="return confirm('Arbeitsstand auf <?= esc((string) $z['kennung'], 'js') ?> (<?= esc(substr((string) $z['zeit'], 0, 16), 'js') ?>) zurücksetzen?')"><?= csrf_field() ?><input type="hidden" name="schnappschuss" value="<?= (int) $z['id'] ?>"><button class="knopf klein still" type="submit">Zurücksetzen</button></form>
          <?php elseif ($i === 0): ?><span class="mut">aktuell</span><?php endif; ?>
          <?php if (! empty($z['vorher_id']) && ($d['neu'] !== [] || $d['geaendert'] !== [] || $d['geloescht'] !== [])): ?><a class="knopf klein" href="/dateien?vergleich=s:<?= (int) $z['vorher_id'] ?>:s:<?= (int) $z['id'] ?>" title="Änderungen dieses Eintrags gegenüber dem vorigen Stand im Editor ansehen">Änderungen</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</main>
</body>
</html>
