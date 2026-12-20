<?php // API-Zugänge, seit 20.12.2026 ausklappbar unter der Kundenvorschau (Stefan); Daten aus Zugaenge::datenFuer() ?>

    <p class="mut">Für KI-Agenten auf anderen Servern, die diese Webseite direkt bearbeiten sollen – genau so, als hätte es eine Person getan. Ein Zugang ist nur an Tagen benutzbar, an denen ihn hier jemand aktiviert hat; die Aktivierung endet um Mitternacht und hält solange die Bearbeitung. Der Agent braucht nur zwei Dinge: die <a href="<?= esc($anleitung, 'attr') ?>" target="_blank" rel="noopener">Anleitung</a> und sein Token.</p>

  <?php if ($neuesToken): ?>
  <div class="lauf laeuft token">
    <strong>Token für „<?= esc($neuesToken['bemerkung']) ?>“ – wird nur jetzt angezeigt:</strong>
    <code class="token-wert" id="token"><?= esc($neuesToken['token']) ?></code>
    <button class="knopf klein" type="button" onclick="navigator.clipboard.writeText(document.getElementById('token').textContent).then(()=>this.textContent='Kopiert')">Kopieren</button>
    <p class="mut klein">Skaldwerk speichert nur einen Hash. Geht das Token verloren, den Zugang löschen und neu anlegen. Anleitung für den Agenten: <code><?= esc($anleitung) ?></code></p>
  </div>
  <?php endif; ?>

  <?php if ($darf): ?>
  <section class="ki-auftrag">
    <h4>Zugang anlegen</h4>
    <form method="post" action="/zugaenge/anlegen" class="ki-form">
      <?= csrf_field() ?>
      <div class="ki-zeile">
        <label>Bemerkung <input name="bemerkung" placeholder="z. B. Claude auf projekt-de03" size="32" maxlength="191" required></label>
        <label>IP-Liste <input name="ip_liste" placeholder="optional: 203.0.113.5, 2001:db8::/48" size="36"></label>
      </div>
      <div class="ki-zeile">
        <span class="mut">Rechte:</span>
        <?php foreach ($waehlbar as $r): ?><label class="zeile"><input type="checkbox" name="rechte[]" value="<?= esc($r, 'attr') ?>"<?= in_array($r, ['bearbeiten', 'ki'], true) ? ' checked' : '' ?>> <?= esc($r) ?></label><?php endforeach; ?>
        <button class="knopf primaer" type="submit" style="margin-left:auto">Anlegen</button>
      </div>
      <p class="mut klein">Höchstens deine eigenen Rechte; Stände einfrieren, Kundenvorschau und Zugänge verwalten bleiben bei Menschen. Kosten der KI-Läufe zählen auf das Monatslimit der Webseite.</p>
    </form>
  </section>
  <?php else: ?>
  <p class="hinweis">Zugänge anlegen und aktivieren kann nur, wer das Recht „api_zugang“ hat.</p>
  <?php endif; ?>

  <h4>Zugänge <span class="mut">(<?= count($liste) ?>)</span></h4>
  <?php if ($liste === []): ?><p class="mut">Noch keine.</p><?php else: ?>
  <table>
    <thead><tr><th>Bemerkung</th><th>Rechte</th><th>IP-Liste</th><th>Angelegt</th><th>Zuletzt benutzt</th><th>Heute</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($liste as $z): ?>
      <tr>
        <td><strong><?= esc($z['bemerkung']) ?></strong></td>
        <td><?= esc(implode(', ', $z['rechte'])) ?></td>
        <td class="pfadname"><?= $z['ip_liste'] === [] ? '<span class="mut">alle</span>' : esc(implode(', ', $z['ip_liste'])) ?></td>
        <td class="nowrap"><?= esc(substr($z['angelegt_am'], 0, 10)) ?><br><span class="mut"><?= esc($z['angelegt_von']['name']) ?></span></td>
        <td class="nowrap"><?= $z['zuletzt_benutzt'] ? esc(substr($z['zuletzt_benutzt'], 0, 16)) : '<span class="mut">nie</span>' ?></td>
        <td class="nowrap"><?php if ($z['aktiv']): ?><span class="status fertig">aktiv bis <?= esc(substr($z['aktiv_bis'], 11, 5)) ?></span><?php else: ?><span class="status">inaktiv</span><?php endif; ?></td>
        <td class="nowrap">
          <?php if ($darf): ?>
            <?php if ($z['aktiv']): ?>
              <form class="inline" method="post" action="/zugaenge/deaktivieren"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $z['id'] ?>"><button class="knopf klein" type="submit">Jetzt deaktivieren</button></form>
            <?php else: ?>
              <form class="inline" method="post" action="/zugaenge/aktivieren" onsubmit="return confirm('„<?= esc($z['bemerkung'], 'js') ?>“ bis Mitternacht aktivieren? Der Zugang hält dann die Bearbeitung.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $z['id'] ?>"><button class="knopf klein primaer" type="submit">Heute aktivieren</button></form>
            <?php endif; ?>
            <form class="inline" method="post" action="/zugaenge/loeschen" onsubmit="return confirm('„<?= esc($z['bemerkung'], 'js') ?>“ löschen? Das Token wird ungültig.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $z['id'] ?>"><button class="knopf klein still" type="submit">Löschen</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
