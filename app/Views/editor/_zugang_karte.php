<?php
/**
 * Karte eines API-Zugangs (UI-Auftrag Phase 6, §49). Token erscheint hier nie.
 * @var array $z          aus ApiZugaenge::darstellen (+ anweisung, ip_text)
 * @var bool $darf
 * @var array $rechteText
 * @var string $anleitung
 * @var string $sprache
 */
use App\Libraries\Format;
use App\Libraries\Ikonen;
?>
<article class="sw-karte az-karte<?= $z['aktiv'] ? ' aktiv' : '' ?>" data-id="<?= (int) $z['id'] ?>" data-bemerkung="<?= esc($z['bemerkung'], 'attr') ?>" data-rechte="<?= esc(implode(',', $z['rechte']), 'attr') ?>" data-ip="<?= esc($z['ip_text'], 'attr') ?>">
  <div class="az-kopf">
    <h4 class="az-name"><?= esc($z['bemerkung']) ?></h4>
    <?php if ($z['aktiv']): ?><span class="sw-status gruen">Aktiv bis heute, 24:00 Uhr</span><?php else: ?><span class="sw-status">Inaktiv</span><?php endif; ?>
  </div>
  <dl class="az-daten">
    <div><dt>Benutzer</dt><dd><?= esc($z['angelegt_von']['name']) ?></dd></div>
    <div><dt>Berechtigungen</dt><dd><?= esc(implode(', ', array_map(static fn ($r) => $rechteText[$r][0] ?? $r, $z['rechte']))) ?></dd></div>
    <div><dt>IP-Beschränkung</dt><dd><?= $z['ip_text'] === '' ? '<span class="mut">keine – alle Adressen</span>' : '<code>' . esc($z['ip_text']) . '</code>' ?></dd></div>
    <div><dt>Aktiv bis</dt><dd><?= $z['aktiv'] ? 'heute, 24:00 Uhr' : '<span class="mut">nicht aktiviert</span>' ?></dd></div>
    <div><dt>Letzte Verwendung</dt><dd><?= $z['zuletzt_benutzt'] ? esc(Format::datum($z['zuletzt_benutzt'], true, $sprache)) : '<span class="mut">noch nie</span>' ?></dd></div>
    <div><dt>Erstellt</dt><dd><?= $z['angelegt_am'] ? esc(Format::datum($z['angelegt_am'], false, $sprache)) : '–' ?></dd></div>
  </dl>
  <div class="az-aktionen">
    <?php if ($darf): ?>
      <?php if ($z['aktiv']): ?><button type="button" class="knopf klein" data-az="deaktivieren">Deaktivieren</button>
      <?php else: ?><button type="button" class="knopf klein primaer" data-az="aktivieren">Für heute aktivieren</button><?php endif; ?>
    <?php endif; ?>
    <button type="button" class="knopf klein" data-kopieren="<?= esc($z['anweisung'], 'attr') ?>" data-kopiert-text="Kopiert" data-tipp="Fertige Anweisung für den KI-Agenten in die Zwischenablage – ohne Token"><?= Ikonen::svg('kopieren', 14) ?> KI-Anweisung kopieren</button>
    <a class="knopf klein" href="<?= esc($anleitung, 'attr') ?>" target="_blank" rel="noopener" data-tipp="Anleitung der Bearbeitungs-API (ohne Token abrufbar)"><?= Ikonen::svg('dokument', 14) ?> Dokumentation</a>
    <?php if ($darf): ?>
    <details class="sw-klapp az-weitere">
      <summary class="knopf klein">Weitere ▾</summary>
      <div class="az-menue">
        <button type="button" data-az="bearbeiten">Bezeichnung, Berechtigungen, IP ändern</button>
        <button type="button" data-az="token">Token erneuern …</button>
        <button type="button" class="gefahr" data-az="widerrufen">Dauerhaft widerrufen …</button>
      </div>
    </details>
    <?php endif; ?>
  </div>
</article>
