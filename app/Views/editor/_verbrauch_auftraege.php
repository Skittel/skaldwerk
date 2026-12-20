<?php
/**
 * Zeilen „Einzelne Aufträge“ (UI-Auftrag Phase 7, §56/§57) – als Tabellenzeilen, von verbrauch.js nachgeladen.
 * @var list<array> $zeilen
 * @var int $seite
 * @var string $sprache
 */
use App\Libraries\Format;
?>
<?php if ($zeilen === [] && $seite === 0): ?>
<tr class="vb-leer"><td colspan="5"><p class="sw-leer">In diesem Monat wurden noch keine kostenpflichtigen KI-Aufträge ausgeführt.</p></td></tr>
<?php endif; ?>
<?php foreach ($zeilen as $a): ?>
<tr class="vb-auftrag<?= $a['kostenfrei'] ? ' kostenfrei' : '' ?><?= $a['fehler'] ? ' fehler' : '' ?>"<?= $a['link'] ? ' data-link="' . esc($a['link'], 'attr') . '"' : '' ?>>
  <td class="nowrap" title="<?= esc(Format::datum($a['zeit'], true, $sprache), 'attr') ?>"><?= esc(Format::datum($a['zeit'], true, $sprache)) ?></td>
  <td><?= esc($a['benutzer']) ?><?= $a['api'] ? ' <span class="sw-status tuerkis klein">API</span>' : '' ?><?= $a['person'] !== '' ? '<span class="mut klein vb-person">' . esc($a['person']) . '</span>' : '' ?></td>
  <td><?= esc($a['funktion']) ?></td>
  <td class="vb-titel"><?= $a['link'] ? '<a href="' . esc($a['link'], 'attr') . '">' . esc($a['titel']) . '</a>' : esc($a['titel']) ?></td>
  <td class="zahl nowrap"><?= $a['kostenfrei'] ? '<span class="mut">kostenfrei</span>' : esc(Format::euro($a['vk_cent'])) ?></td>
</tr>
<?php endforeach; ?>
