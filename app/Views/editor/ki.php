<?= view('editor/kopf', ['seite' => 'ki']) ?>
<?php // Bildläufe nennen das Bild mit Pfad ab Wurzel vor der Anweisung (Stefan, 20.12.2026)
$mitPfad = static function (array $l): string {
    $pp = (string) (((array) json_decode((string) ($l['parameter'] ?? '{}'), true))['pfad'] ?? '');

    return ($pp !== '' ? '/' . $pp . ': ' : '') . (string) $l['prompt'];
}; ?>
<?php
$darfKi = $haelt && ! $kiAktiv && in_array('ki', $rechte, true);
$fmt = static fn (string $z): string => substr($z, 0, 16);
?>
<main class="ki ki-seite">
 <div class="ki-links">
  <section class="ki-auftrag">
    <h2>KI-Auftrag</h2>
    <?php if ($aktiv): ?>
      <div class="lauf laeuft" id="lauf" data-id="<?= esc($aktiv['id'], 'attr') ?>">
        <div class="lauf-kopf"><span class="puls"></span><strong id="l-aktion">Wartet auf den Worker …</strong><span class="mut" id="l-dauer"></span>
          <form class="inline rechts" method="post" action="/ki/abbrechen"><?= csrf_field() ?><input type="hidden" name="lauf" value="<?= esc($aktiv['id'], 'attr') ?>"><button class="knopf klein warnung" type="submit">Abbrechen</button></form></div>
        <p class="prompt"><?= nl2br(esc($mitPfad($aktiv))) ?></p>
        <dl class="zaehler">
          <div><dt>Schritte</dt><dd id="l-schritte">0</dd></div>
          <div><dt>Werkzeuge</dt><dd id="l-werkzeuge">0</dd></div>
          <div><dt>Token ein / aus</dt><dd><span id="l-ein">0</span> / <span id="l-aus">0</span></dd></div>
          <div><dt>Kosten</dt><dd id="l-kosten">0,00 €</dd></div>
          <div><dt>Stufe</dt><dd><?= esc($aktiv['stufe']) ?></dd></div>
        </dl>
        <p class="mut" id="l-dateien"></p>
        <div class="medien-warnung" id="l-quellen" hidden></div>
      </div>
    <?php else: ?>
      <?php if ($zeige): ?>
        <div class="lauf <?= esc($zeige['status'], 'attr') ?>">
          <div class="lauf-kopf"><strong><?= ['fertig' => 'Fertig', 'fehler' => 'Fehler', 'abgebrochen' => 'Abgebrochen'][$zeige['status']] ?? esc($zeige['status']) ?></strong><span class="mut"><?= esc($fmt((string) $zeige['created_at'])) ?> · <?= esc($zeige['stufe']) ?> <?= $zeige['art'] === 'text' ? ' · ' . number_format((int) $zeige['token_ein']) . ' / ' . number_format((int) $zeige['token_aus']) . ' Token' : ' · Bild' ?> · <?= esc(\App\Libraries\Ki\Kosten::euro((float) $zeige['kosten_vk_cent'])) ?><?= ! empty($zeige['schnappschuss_kennung']) ? ' · Verlauf <code class="kennung">' . esc($zeige['schnappschuss_kennung']) . '</code>' : '' ?></span>
            <?php if ($vorschauUrl): ?><a class="knopf klein rechts" href="<?= esc($vorschauUrl, 'attr') ?>" target="skaldwerk-vorschau" rel="noopener">Vorschau ↗</a><?php endif; ?></div>
          <p class="prompt"><?= nl2br(esc($mitPfad($zeige))) ?></p>
          <?php $zq = (array) (json_decode((string) ($zeige['zaehler'] ?? '{}'), true)['quellen'] ?? []); if ($zq !== []): ?>
            <?php /* Stefan, 20.12.2026: bei jedem Zugriff auf externe Medien eine rote Warnung – Rechte und Gesetze selbst prüfen */ ?>
            <div class="medien-warnung"><strong>Externe Medien wurden übernommen. Bitte prüfen Sie eigenverantwortlich, ob alle erforderlichen Nutzungsrechte vorliegen und die geltenden gesetzlichen Bestimmungen eingehalten werden.</strong>
              <ul><?php foreach ($zq as $pq => $uq): ?><li><a href="/dateien?datei=<?= rawurlencode($pq) ?>"><?= esc($pq) ?></a> ← <a href="<?= esc($uq, 'attr') ?>" target="_blank" rel="noopener noreferrer"><?= esc($uq) ?></a></li><?php endforeach; ?></ul></div>
          <?php endif; ?>
          <div class="antwort"><?= nl2br(esc((string) $zeige['ergebnis'])) ?></div>
          <?php $d = (array) json_decode((string) $zeige['dateien'], true); if ($d !== []): ?><p class="dateien">Geändert: <?php foreach ($d as $p): ?><a href="/dateien?datei=<?= rawurlencode($p) ?>"><?= esc($p) ?></a> <?php endforeach; ?></p>
          <?php $bild = array_values(array_filter($d, static fn ($p) => \App\Libraries\Dateien::istBild($p))); if ($bild !== []): ?><div class="galerie klein"><?php foreach ($bild as $p): ?><figure><a href="/dateien?datei=<?= rawurlencode($p) ?>"><img src="/datei/laden?pfad=<?= rawurlencode($p) ?>" alt="" loading="lazy"></a><figcaption><span class="pfadname"><?= esc(basename($p)) ?></span></figcaption></figure><?php endforeach; ?></div><?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <form method="post" action="/ki/starten" class="ki-form">
        <?= csrf_field() ?>
        <textarea name="prompt" rows="10" placeholder="Was soll geändert oder erstellt werden? Zum Beispiel: Erstelle eine Startseite für ein Café in Bonn mit Bereichen Über uns, Karte und Kontakt. Kontaktdaten als Platzhalter."<?= $darfKi ? '' : ' disabled' ?> required minlength="3"><?= esc($vorgabe ?? '') ?></textarea>
        <div class="ki-zeile">
          <?php foreach ($stufen as $s): ?>
            <label class="zeile"><input type="radio" name="stufe" value="<?= esc($s, 'attr') ?>"<?= $s === $stufen[0] ? ' checked' : '' ?><?= $darfKi ? '' : ' disabled' ?>> <?= $s === 'gruendlich' ? 'Gründlich (langsamer, teurer, sorgfältiger)' : 'Standard' ?></label>
          <?php endforeach; ?>
          <span class="mut limit">Diesen Monat: <?= esc(\App\Libraries\Ki\Kosten::euro($limit['verbraucht'])) ?><?= $limit['limit'] !== null ? ' von ' . esc(\App\Libraries\Ki\Kosten::euro((float) $limit['limit'])) : ' (kein Limit)' ?></span>
          <button class="knopf primaer" type="submit"<?= $darfKi ? '' : ' disabled' ?>>Lauf starten</button>
        </div>
        <?php if (! in_array('ki', $rechte, true)): ?><p class="mut">Für KI-Läufe fehlt dieser Sitzung das Recht.</p>
        <?php elseif (! $haelt): ?><p class="mut">Du musst die Bearbeitung halten, um einen Lauf zu starten.</p>
        <?php elseif ($limit['erschoepft']): ?><p class="mut">Monatslimit erschöpft; Rücksetzung am Monatsersten.</p><?php endif; ?>
      </form>
    <?php endif; ?>
  </section>

  <?php if ($laeufe !== []): ?>
  <section>
    <h3>Letzte Läufe</h3>
    <table>
      <thead><tr><th>Zeit</th><th>Wer</th><th>Auftrag</th><th>Stufe</th><th class="zahl">Token ein / aus</th><th class="zahl">Kosten</th><th>Ergebnis</th><th>Medien</th><th>Verlauf</th></tr></thead>
      <tbody>
      <?php foreach ($laeufe as $l): ?>
        <tr>
          <td class="nowrap"><a href="/ki?lauf=<?= esc($l['id'], 'attr') ?>"><?= esc($fmt((string) $l['created_at'])) ?></a></td>
          <td><?= esc($l['akteur_name']) ?></td>
          <td class="kurz"><?= esc(mb_substr($mitPfad($l), 0, 90)) ?><?= mb_strlen($mitPfad($l)) > 90 ? '…' : '' ?></td>
          <td><?= esc($l['stufe']) ?></td>
          <td class="zahl"><?= number_format((int) $l['token_ein']) ?> / <?= number_format((int) $l['token_aus']) ?></td>
          <td class="zahl"><?= esc(\App\Libraries\Ki\Kosten::euro((float) $l['kosten_vk_cent'])) ?></td>
          <td><span class="status <?= esc($l['status'], 'attr') ?>"><?= esc($l['status']) ?></span></td>
          <?php $lq = (array) (json_decode((string) ($l['zaehler'] ?? '{}'), true)['quellen'] ?? []); ?>
          <td class="nowrap"><?php if ($lq !== []): ?><a href="/ki?lauf=<?= esc($l['id'], 'attr') ?>" class="medien-marke" title="<?= count($lq) ?> externe Medien – <?= esc('Externe Medien wurden übernommen. Bitte prüfen Sie eigenverantwortlich, ob alle erforderlichen Nutzungsrechte vorliegen und die geltenden gesetzlichen Bestimmungen eingehalten werden.', 'attr') ?>">⚠ <?= count($lq) ?> extern</a><?php else: ?><span class="mut">–</span><?php endif; ?></td>
          <td class="nowrap"><?php if (! empty($l['schnappschuss_kennung'])): ?><a href="/verlauf" title="Schnappschuss dieses Laufs im Verlauf"><code class="kennung"><?= esc($l['schnappschuss_kennung']) ?></code></a><?php else: ?><span class="mut">–</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <?php endif; ?>
 </div>
 <?php if ($vorschauUrl): // rechts die Vorschau in Desktop, Tablet und Mobil untereinander (Stefan, 20.12.2026) ?>
 <aside class="ki-vorschau">
   <?php $ansichten = \App\Controllers\Editor\Vorschauseite::ANSICHTEN; ?>
   <div class="seite-leiste">
     <nav class="umschalter klein" aria-label="Ansicht" data-umschalter="#ki-geraet">
       <?php foreach ($ansichten as $k => [$b, $h, $name]): ?><button type="button" data-b="<?= $b ?>" data-h="<?= $h ?>" data-ansicht="<?= $k ?>" class="<?= $k === 'desktop' ? 'aktiv' : '' ?>"><?= esc($name) ?></button><?php endforeach; ?>
     </nav>
     <span class="mut klein rahmen-zeit" id="zeit-ki"></span>
     <a class="knopf klein still" data-gross="/vorschau?ansicht={a}" href="/vorschau?ansicht=desktop" title="Große Vorschau in neuem Tab, in der gewählten Ansicht" target="skaldwerk-vorschau">↗</a>
   </div>
   <div class="ki-rahmen rahmen-platz"><div class="geraet-auto" id="ki-geraet" style="--b:1280px;--h:800px"><iframe src="<?= esc($vorschauUrl, 'attr') ?>" width="1280" height="800" title="Vorschau" data-zeit="zeit-ki"></iframe></div></div>
 </aside>
 <?php endif; ?>
</main>
<script src="/assets/rahmen.js?v=<?= filemtime(FCPATH . 'assets/rahmen.js') ?>"></script>
<script>
(() => {
  const el = document.getElementById('lauf'); if (!el) return;
  const id = el.dataset.id, $ = s => document.getElementById(s), f = n => Number(n).toLocaleString('de-DE');
  const tick = async () => {
    try {
      const r = await fetch('/ki/status/' + encodeURIComponent(id), {cache: 'no-store'}); if (!r.ok) throw 0; const d = await r.json();
      $('l-aktion').textContent = d.letzte_aktion || d.status; $('l-schritte').textContent = f(d.schritte); $('l-werkzeuge').textContent = f(d.werkzeuge);
      $('l-ein').textContent = f(d.token_ein); $('l-aus').textContent = f(d.token_aus); $('l-kosten').textContent = d.kosten_vk; $('l-dauer').textContent = d.dauer_s ? ' · ' + d.dauer_s + ' s' : '';
      $('l-dateien').textContent = d.dateien && d.dateien.length ? 'Geändert: ' + d.dateien.join(', ') : '';
      const q = d.quellen && Object.keys(d.quellen); const qe = $('l-quellen');
      if (q && q.length) { qe.hidden = false; qe.innerHTML = '<strong>Externe Medien wurden übernommen. Bitte prüfen Sie eigenverantwortlich, ob alle erforderlichen Nutzungsrechte vorliegen und die geltenden gesetzlichen Bestimmungen eingehalten werden.</strong><ul>' + q.map(p => '<li>' + p.replace(/</g, '&lt;') + ' ← ' + String(d.quellen[p]).replace(/</g, '&lt;') + '</li>').join('') + '</ul>'; }
      if (d.ergebnis !== null) { location.href = '/ki?lauf=' + encodeURIComponent(id); return; }
    } catch (e) {}
    setTimeout(tick, 5000);
  };
  tick();
})();
</script>
</body>
</html>
