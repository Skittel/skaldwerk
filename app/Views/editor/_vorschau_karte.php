<?php
/**
 * Karte eines Kundenvorschau-Links (UI-Auftrag Phase 5, §42)
 * @var array $v      aus Kundenvorschau::darstellen
 * @var bool $darf
 * @var string $sprache
 */
use App\Libraries\Format;
use App\Libraries\Ikonen;

$name = $v['bezeichnung'] !== null && $v['bezeichnung'] !== '' ? $v['bezeichnung'] : 'Ohne Bezeichnung';
$st = $v['status'];
?>
<article class="sw-karte kv-karte status-<?= esc($st, 'attr') ?>" data-id="<?= (int) $v['id'] ?>" data-bezeichnung="<?= esc((string) $v['bezeichnung'], 'attr') ?>" data-gueltig-bis="<?= esc(Format::datum($v['gueltig_bis'], true, $sprache), 'attr') ?>" data-adresse="<?= esc((string) $v['adresse'], 'attr') ?>">
  <div class="kv-kopf">
    <h4 class="kv-name<?= $v['bezeichnung'] === null || $v['bezeichnung'] === '' ? ' mut' : '' ?>"><?= esc($name) ?></h4>
    <span class="sw-status <?= esc($v['status_klasse'], 'attr') ?>"><?= esc($v['status_text']) ?></span>
  </div>
  <?php if ($v['adresse'] !== null): ?>
  <div class="kv-adresse">
    <code><?= esc($v['adresse']) ?></code>
    <?php if ($v['gueltig']): ?>
      <button type="button" class="ikon klein" data-kopieren="<?= esc($v['adresse'], 'attr') ?>" data-tipp="Link kopieren" aria-label="Link kopieren"><?= Ikonen::svg('kopieren', 15) ?></button>
      <a class="ikon klein" href="<?= esc($v['adresse'], 'attr') ?>" target="_blank" rel="noopener" data-tipp="Vorschau in neuem Tab öffnen" aria-label="Vorschau öffnen"><?= Ikonen::svg('link', 15) ?></a>
      <button type="button" class="ikon klein" data-kv-qr data-tipp="QR-Code anzeigen" aria-label="QR-Code anzeigen"><?= Ikonen::svg('qr', 15) ?></button>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <dl class="kv-daten">
    <div><dt>Ersteller</dt><dd><?= esc($v['ausgegeben_von'] ?? '–') ?></dd></div>
    <div><dt>Erstellt</dt><dd><?= esc(Format::datum($v['angelegt_am'], true, $sprache)) ?></dd></div>
    <div><dt>Gültig bis</dt><dd><?= esc(Format::datum($v['gueltig_bis'], true, $sprache)) ?></dd></div>
    <div><dt>Restdauer</dt><dd><?= $v['restdauer'] !== null ? esc($v['restdauer']) : ($st === 'deaktiviert' ? 'deaktiviert seit ' . esc(Format::datum($v['deaktiviert_am'], true, $sprache)) : ($st === 'widerrufen' ? 'widerrufen am ' . esc(Format::datum($v['widerrufen_am'], true, $sprache)) : 'abgelaufen')) ?></dd></div>
  </dl>
  <?php if ($darf && $st !== 'widerrufen'): ?>
  <div class="kv-aktionen">
    <span class="kv-gruppe">
      <button type="button" class="knopf klein" data-kv="umbenennen">Bezeichnung ändern</button>
      <?php if ($v['gueltig']): ?><button type="button" class="knopf klein" data-kv="verlaengern">Gültigkeit anpassen</button><?php endif; ?>
    </span>
    <span class="kv-gruppe">
      <?php if ($v['gueltig']): ?><button type="button" class="knopf klein" data-kv="deaktivieren">Deaktivieren</button>
      <?php else: ?><button type="button" class="knopf klein primaer" data-kv="aktivieren">Erneut aktivieren</button><?php endif; ?>
      <button type="button" class="knopf klein gefahr still" data-kv="widerrufen" data-tipp="Der Link wird endgültig ungültig und kann nicht wieder aktiviert werden">Dauerhaft widerrufen</button>
    </span>
  </div>
  <?php endif; ?>
</article>
