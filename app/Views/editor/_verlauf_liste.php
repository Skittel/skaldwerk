<?php
/**
 * Einträge der Zeitleiste (UI-Auftrag Phase 4, §26), gruppiert nach Tagen. Wird von verlauf.php und beim Nachladen
 * (/verlauf/liste) verwendet; die Gruppenüberschrift steht als data-tag am Eintrag, verlauf.js fügt beim Nachladen
 * gleiche Tage zusammen.
 * @var list<array> $zeilen   Einträge aus Verlauf::laden (mit typ, titel_text, anzahl, stand, aktuell)
 * @var array $zugaenge  api_zugaenge nach id
 * @var string $verwaltungName
 * @var string $sprache
 * @var int $gewaehlt
 */
use App\Libraries\Format;
use App\Libraries\Ikonen;
use App\Libraries\Verlauf;

$tag = null;
foreach ($zeilen as $z):
    $gruppe = Format::tagGruppe($z['zeit'], $sprache);
    if ($gruppe !== $tag): $tag = $gruppe; ?>
  <div class="vl-tag" data-tag="<?= esc($gruppe, 'attr') ?>"><h3><?= esc($gruppe) ?></h3></div>
<?php endif; ?>
  <a class="vl-eintrag typ-<?= esc($z['typ'], 'attr') ?><?= (int) $z['id'] === $gewaehlt ? ' aktiv' : '' ?>" href="/verlauf?s=<?= (int) $z['id'] ?>" data-id="<?= (int) $z['id'] ?>" data-tag="<?= esc($gruppe, 'attr') ?>" aria-current="<?= (int) $z['id'] === $gewaehlt ? 'true' : 'false' ?>">
    <span class="vl-ikon" data-tipp="<?= esc(Verlauf::typName($z), 'attr') ?>"><?= Ikonen::svg(Verlauf::ikon($z), 16) ?></span>
    <span class="vl-text">
      <span class="vl-titel"><?= esc($z['titel_text']) ?></span>
      <span class="vl-meta"><?= esc(Format::uhrzeit($z['zeit'])) ?> Uhr · <?= esc(Verlauf::akteur($z, $zugaenge, $verwaltungName)) ?> · <?= esc(Verlauf::typName($z)) ?><?= $z['anzahl'] > 0 ? ' · ' . esc(Format::anzahl((int) $z['anzahl'], 'Datei', 'Dateien')) : '' ?></span>
    </span>
    <span class="vl-marken"><?php if ($z['aktuell']): ?><span class="sw-status gruen">Aktuell</span><?php endif; ?><?php if ($z['stand'] !== null): ?><span class="sw-status tuerkis" data-tipp="Als Übergabestand eingefroren">Stand <?= (int) $z['stand'] ?></span><?php endif; ?></span>
  </a>
<?php endforeach; ?>
