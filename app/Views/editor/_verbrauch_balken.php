<?php
/**
 * Gemeinsame Verbrauchsanzeige (UI-Auftrag Phase 1, §4/§54/§67): schmaler Fortschrittsbalken, türkis unter 75 %,
 * orange ab 75 %, rot ab 90 %. Bei unbegrenztem Limit ($prozent === null) wird nichts ausgegeben.
 *
 * @var ?float $prozent  Anteil am Monatslimit, 0–100 (über 100 wird begrenzt)
 * @var string $klasse   zusätzliche Klassen (z. B. „ki-balken“, damit ki.js den Balken weiter findet)
 * @var string $label    aria-label
 */
$prozent = $prozent ?? null;
if ($prozent === null) { return; }
$p = max(0, min(100, (float) $prozent));
$stufe = $p >= 90 ? 'rot' : ($p >= 75 ? 'orange' : '');
?>
<span class="sw-balken <?= esc($klasse ?? '', 'attr') ?>" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round($p) ?>" aria-label="<?= esc($label ?? 'Anteil am Monatslimit', 'attr') ?>"><span class="<?= $stufe ?>" style="width:<?= number_format($p, 2, '.', '') ?>%"></span></span>
