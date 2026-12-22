<?php
/**
 * Ein Eintrag im Auftragsverlauf des KI-Assistenten (Stefan, 20.12.2026): rechts der Auftrag der Person,
 * darunter links „Skaldwerk KI“ mit dem tatsächlichen Ergebnis aus ki_laeufe.ergebnis, Statuszeile mit
 * Kosten, Details (alle technischen Angaben) und „Auftrag übernehmen“. Erfunden wird nichts: fehlt ein
 * Ergebnis, steht nur der Status.
 *
 * @var array $l        Zeile aus ki_laeufe mit schnappschuss_kennung und zusammenfassung
 * @var array $webseite
 * @var array $rechte
 */
use App\Libraries\Dateien;
use App\Libraries\Ki\Kosten;
use CodeIgniter\I18n\Time;

$p        = (array) json_decode((string) ($l['parameter'] ?? '{}'), true);
$dateien  = (array) json_decode((string) ($l['dateien'] ?? '[]'), true);
$zaehler  = (array) json_decode((string) ($l['zaehler'] ?? '{}'), true);
$quellen  = (array) ($zaehler['quellen'] ?? []);
$aufnahmenAlle = array_values(array_filter((array) ($zaehler['aufnahmen'] ?? []), static fn ($a) => is_array($a) && ! empty($a['nummer']))); // Browser-Aufnahmen der KI (22.12.2026)
$aufnOrdner    = \App\Libraries\Ki\Werkzeuge::aufnahmenOrdner($webseite, (string) $l['id']);
$aufnahmen     = array_values(array_filter($aufnahmenAlle, static fn ($a) => $aufnOrdner !== null && is_file($aufnOrdner . '/' . (int) $a['nummer'] . '.jpg'))); // nach aufbewahrungTage gelöscht → nur noch in den Details
$aufnTage      = (int) (config('Ki')->sonde['aufbewahrungTage'] ?? 90);
$sprache  = (string) ($webseite['sprache'] ?? 'de');
$zeit     = static function (?string $z) use ($sprache): string {
    if (! $z) { return '–'; }
    try { $t = Time::parse($z); } catch (\Throwable) { return esc($z); }
    return $sprache === 'de' ? $t->format('d.m.Y') . ' · ' . $t->format('H:i') . ' Uhr' : $t->format('Y-m-d') . ' · ' . $t->format('H:i');
};
$laeuft   = in_array($l['status'], ['wartet', 'laeuft'], true);
$herkunft = match (true) {
    $l['art'] === 'bild' && ($p['aktion'] ?? '') === 'bearbeiten' => ['bildbearbeitung', 'Bildbearbeitung'],
    $l['art'] === 'bild'                                            => ['bild', 'Bildgenerierung'],
    ($l['akteur_typ'] ?? '') === 'zugang'                            => ['api', 'API-Zugang'],
    ($p['modus'] ?? '') === 'fragen'                                 => ['frage', 'Frage'], // Fragenmodus (Auftrag 20.12.2026, §19): nichts geändert
    ($p['quelle'] ?? '') === 'editor'                                => ['editor', 'Editor'],
    ($p['quelle'] ?? '') === 'inspektor'                             => ['inspektor', 'KI-Inspektor'], // Auswahl in der Vorschau (UI-Auftrag Phase 3)
    default                                                          => ['assistent', 'KI-Assistent'],
};
$ikon = static fn (string $n, int $g = 16): string => '<svg viewBox="0 0 24 24" width="' . $g . '" height="' . $g . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . [
    'sparkles'       => '<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 14c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/><path d="M5 16c.2 1.2.9 1.9 2 2-1.1.2-1.8.9-2 2-.2-1.1-.9-1.8-2-2 1.1-.2 1.8-.9 2-2Z"/>',
    'bild'           => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
    'bildbearbeitung' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="m8 16 5-5 3 3"/><path d="M14 3.5 20.5 10"/>',
    'editor'         => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
    'api'            => '<circle cx="8" cy="15" r="4"/><path d="m10.9 12.1 9.1-9.1"/><path d="m16 7 3 3"/><path d="m13 10 2 2"/>',
    'assistent'      => '<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/>',
    'haken'          => '<path d="m5 12 5 5L20 7"/>',
    'warnung'        => '<path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>',
    'uhr'            => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'stopp'          => '<circle cx="12" cy="12" r="9"/><path d="M9 9h6v6H9z"/>',
    'kopie'          => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
    'verlauf'        => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 8v4l3 2"/>',
    'frage'          => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7"/><path d="M12 17h.01"/>',
    'kontext'        => '<path d="M4 6h16"/><path d="M4 12h10"/><path d="M4 18h7"/>',
    'inspektor'      => '<path d="m4 4 7 17 2.5-7.5L21 11Z"/><path d="M19 3v3M17.5 4.5h3"/>',
][$n] . '</svg>';
[$status, $statusText] = match ($l['status']) {
    'fertig'      => ['fertig', 'Abgeschlossen'],
    'fehler'      => ['fehler', 'Fehlgeschlagen'],
    'abgebrochen' => ['abgebrochen', 'Abgebrochen'],
    'laeuft'      => ['laeuft', 'Wird bearbeitet'],
    default       => ['wartet', 'Wartend'],
};
$dauer = null;
if ($l['gestartet_am'] && $l['beendet_am']) {
    $dauer = max(0, Time::parse($l['beendet_am'])->getTimestamp() - Time::parse($l['gestartet_am'])->getTimestamp());
}
$promptText = ($l['art'] === 'bild' && ! empty($p['pfad']) ? '/' . $p['pfad'] . ': ' : '') . (string) $l['prompt'];
$bilder     = array_values(array_filter($dateien, static fn ($d) => Dateien::istBild((string) $d)));
$andere     = array_values(array_filter($dateien, static fn ($d) => ! Dateien::istBild((string) $d)));
$ergebnis   = trim((string) ($l['ergebnis'] ?? ''));
$uebernehmbar = $l['art'] === 'text' && in_array('ki', $rechte, true);
$referenzen   = (array) ($p['bild_referenzen'] ?? []);
$wurzel       = isset($arbeitsordner) ? (string) $arbeitsordner : null; // voller Pfad des Arbeitsstands, falls bekannt
$vorhanden    = static fn (string $pfad): bool => $wurzel === null ? true : is_file($wurzel . '/' . $pfad);
$refVorhanden = array_values(array_filter(array_map(static fn ($r) => ['pfad' => (string) ($r['pfad'] ?? ''), 'name' => (string) ($r['name'] ?? basename((string) ($r['pfad'] ?? ''))), 'breite' => $r['breite'] ?? null, 'hoehe' => $r['hoehe'] ?? null], $referenzen), static fn ($r) => $r['pfad'] !== '' && $vorhanden($r['pfad'])));
$refJson      = $refVorhanden === [] ? '' : json_encode($refVorhanden, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
// Kontext des Auftrags (§20) als Text: Datei, Bereich oder Dateiliste; leer bei ganzem Projekt
$kx     = (array) ($p['kontext'] ?? []);
$kxArt  = (string) ($kx['art'] ?? 'projekt');
$kxText = match ($kxArt) {
    'auswahl' => '/' . (string) ($kx['datei'] ?? '') . ' · Zeile ' . (int) ($kx['von'] ?? 0) . '–' . (int) ($kx['bis'] ?? 0),
    'datei', 'offene', 'dateien' => implode(', ', array_map(static fn ($d) => '/' . $d, (array) ($kx['dateien'] ?? []))),
    'inspektor' => (($kx['element']['label'] ?? '') !== '' ? $kx['element']['label'] : '<' . ($kx['element']['tag'] ?? '?') . '>') . (($kx['element']['text'] ?? '') !== '' ? ' „' . mb_substr((string) $kx['element']['text'], 0, 60) . (mb_strlen((string) $kx['element']['text']) > 60 ? '…' : '') . '“' : '') . ' auf /' . ($kx['seite'] ?? '') . (($kx['umfang'] ?? 'element') === 'seite' ? ' · gleichartige dieser Seite' : ((($kx['umfang'] ?? '') === 'website') ? ' · gleichartige der Website' : '')) . (($kx['geraet'] ?? 'alle') !== 'alle' ? ' · nur ' . ucfirst((string) $kx['geraet']) : ''),
    default => '',
};
$kxJson = $kxArt === 'projekt' || $kxArt === 'inspektor' || $kxText === '' ? '' : json_encode(['art' => $kxArt === 'auswahl' ? 'dateien' : $kxArt, 'dateien' => array_values((array) ($kx['dateien'] ?? []))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$istFrage = ($p['modus'] ?? '') === 'fragen';
$refJsonAlt   = json_encode(array_values(array_filter(array_map(static fn ($r) => ['pfad' => (string) ($r['pfad'] ?? ''), 'name' => (string) ($r['name'] ?? basename((string) ($r['pfad'] ?? ''))), 'breite' => $r['breite'] ?? null, 'hoehe' => $r['hoehe'] ?? null], $referenzen), static fn ($r) => $r['pfad'] !== '' && $vorhanden($r['pfad']))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<article class="lauf-eintrag <?= $status ?>" id="lauf-<?= esc($l['id'], 'attr') ?>" data-id="<?= esc($l['id'], 'attr') ?>" data-zeit="<?= esc($l['created_at'], 'attr') ?>">
  <div class="le-auftrag">
    <div class="le-meta"><strong><?= esc($l['akteur_name'] ?: 'Unbekannt') ?></strong> · <?= $zeit($l['created_at']) ?><span class="le-herkunft" data-tipp="Herkunft: <?= esc($herkunft[1], 'attr') ?>"><?= $ikon($herkunft[0], 14) ?> <?= esc($herkunft[1]) ?></span></div>
    <div class="le-blase"><div class="le-text lang"><?= esc(preg_replace("/\n{3,}/", "\n\n", $promptText)) ?></div><button type="button" class="le-mehr" hidden>Mehr anzeigen</button></div>
    <?php if ($kxText !== ''): ?><div class="le-kontext" data-tipp="<?= $istFrage ? 'Die Frage bezog sich auf diesen Kontext' : 'Nur dieser Kontext durfte geändert werden' ?>"><?= $ikon('kontext', 13) ?> <?= esc($kxText) ?></div><?php endif; ?>
    <?php if ($referenzen !== []): ?>
      <div class="le-referenzen" aria-label="Beigegebene Bilder">
        <?php foreach ($referenzen as $r): $rp = (string) ($r['pfad'] ?? ''); $da = $rp !== '' && $vorhanden($rp); ?>
          <?php if ($da): ?><a class="le-ref" href="/datei/laden?pfad=<?= rawurlencode($rp) ?>" data-gross data-tipp="<?= esc('Bild ' . (int) ($r['nummer'] ?? 0) . ': /' . $rp, 'attr') ?>"><img src="/datei/laden?pfad=<?= rawurlencode($rp) ?>" alt="<?= esc(basename($rp), 'attr') ?>" loading="lazy"><b><?= (int) ($r['nummer'] ?? 0) ?></b></a>
          <?php else: ?><span class="le-ref fehlt" data-tipp="<?= esc('Bild ' . (int) ($r['nummer'] ?? 0) . ': /' . $rp . ' – inzwischen gelöscht', 'attr') ?>"><b><?= (int) ($r['nummer'] ?? 0) ?></b><span>gelöscht</span></span><?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="le-antwort">
    <div class="le-meta ki"><?= $ikon('sparkles', 15) ?> <strong>Skaldwerk KI</strong></div>
    <?php if ($laeuft): ?>
      <div class="le-laeuft" data-id="<?= esc($l['id'], 'attr') ?>">
        <div>Ihr Auftrag wird bearbeitet …</div>
        <div class="le-status-zeile"><span class="puls klein"></span><span class="le-seit"><?= $l['gestartet_am'] ? 'Seit ' . max(0, Time::now()->getTimestamp() - Time::parse($l['gestartet_am'])->getTimestamp()) . ' Sekunden' : 'Wartet auf den Start' ?></span><span class="le-aktion mut"></span>
          <form class="inline" method="post" action="/ki/abbrechen" data-abbrechen><?= csrf_field() ?><input type="hidden" name="lauf" value="<?= esc($l['id'], 'attr') ?>"><button class="le-link" type="submit">Abbrechen</button></form></div>
      </div>
    <?php else: ?>
      <?php if ($ergebnis !== ''): ?><div class="le-text lang antwort md"><?= ($dv = \App\Libraries\Dateiverweise::fuer($wurzel)) !== null ? $dv->verlinken(\App\Libraries\Textformat::kiAntwort($ergebnis), $l['beendet_am'] ?? null) : \App\Libraries\Textformat::kiAntwort($ergebnis) ?></div><button type="button" class="le-mehr" hidden>Mehr anzeigen</button>
      <?php else: ?><div class="le-text mut"><?= $status === 'fertig' ? 'Auftrag abgeschlossen.' : esc($statusText) . '.' ?></div><?php endif; ?>
      <?php if ($status === 'fertig' && ! $istFrage && $dateien !== [] && ! empty($l['schnappschuss_nachher'])): // Phase 4 (§30): Änderungsübersicht aus den Versionsständen, lädt ki.js nach ?>
        <div class="le-aenderungen" data-lauf="<?= esc($l['id'], 'attr') ?>" hidden></div>
      <?php endif; ?>
      <?php if ($aufnahmen !== []): // was die KI im Browser gesehen hat: Vorschau- und Vergleichsaufnahmen, Klick vergrößert ?>
        <div class="le-aufnahmen" aria-label="Aufnahmen der KI">
          <?php foreach ($aufnahmen as $a): $at = \App\Libraries\Ki\Werkzeuge::aufnahmeTitel($a); $au = '/ki/aufnahme/' . rawurlencode((string) $l['id']) . '/' . (int) $a['nummer']; ?>
            <a class="le-aufnahme <?= ($a['art'] ?? '') === 'vergleich' ? 'vergleich' : '' ?>" href="<?= $au ?>" data-gross data-tipp="<?= esc('Aufnahme ' . (int) $a['nummer'] . ': ' . $at . (($a['art'] ?? '') === 'vergleich' ? ' – links Original, rechts Kopie, Abweichungen rot' : ''), 'attr') ?>"><img src="<?= $au ?>" alt="<?= esc($at, 'attr') ?>" loading="lazy"><span><?= esc($at) ?></span></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($quellen !== []): // Stefan, 20.12.2026: externe Medien immer mit Warnung; 22.12.2026: Website-Übernahme ebenso (Berechtigung wird vorausgesetzt, nicht abgefragt)
        $uebernommen = array_values(array_unique(array_map(static fn ($k) => substr((string) $k, 11), array_filter(array_keys($quellen), static fn ($k) => str_starts_with((string) $k, 'uebernahme:')))));
        $nurMedien   = count($uebernommen) === count($quellen) ? false : true; ?>
        <div class="le-warnung"><?= $ikon('warnung', 14) ?> <?= $uebernommen !== [] ? 'Eine bestehende Website wurde kopiert (' . esc(implode(', ', $uebernommen)) . ')' . ($nurMedien ? ' und externe Medien wurden übernommen' : '') . '. Bitte prüfen Sie eigenverantwortlich, ob Sie zur Übernahme berechtigt sind, alle erforderlichen Nutzungsrechte vorliegen und die geltenden gesetzlichen Bestimmungen eingehalten werden.' : 'Externe Medien wurden übernommen. Bitte prüfen Sie eigenverantwortlich, ob alle erforderlichen Nutzungsrechte vorliegen und die geltenden gesetzlichen Bestimmungen eingehalten werden.' ?></div>
      <?php endif; ?>
      <?php $bilderDa = array_values(array_filter($bilder, static fn ($b) => $vorhanden((string) $b))); // inzwischen gelöschte Bilder nicht mehr laden (404 im Protokoll, 22.12.2026) ?>
      <?php if ($bilderDa !== []): ?>
        <div class="le-bilder"><?php foreach ($bilderDa as $b): ?><a href="/datei/laden?pfad=<?= rawurlencode((string) $b) ?>" data-gross data-tipp="<?= esc('/' . $b, 'attr') ?>"><img src="/datei/laden?pfad=<?= rawurlencode((string) $b) ?>" alt="<?= esc((string) $b, 'attr') ?>" loading="lazy"></a><?php endforeach; ?></div>
      <?php endif; ?>
      <div class="le-status-zeile">
        <span class="le-status <?= $status ?>"><?= $ikon(['fertig' => 'haken', 'fehler' => 'warnung', 'abgebrochen' => 'stopp'][$status] ?? 'uhr', 14) ?> <?= esc($statusText) ?></span>
        <span class="mut">·</span><span data-tipp="Tatsächliche Kosten dieses Auftrags"><?= esc(Kosten::euro((float) $l['kosten_vk_cent'])) ?></span>
        <span class="mut">·</span><button type="button" class="le-link" data-details>Details</button>
        <?php if ($uebernehmbar): ?><span class="mut">·</span><button type="button" class="le-link" data-uebernehmen data-prompt="<?= esc((string) $l['prompt'], 'attr') ?>" data-modus="<?= $istFrage ? 'fragen' : 'bearbeiten' ?>"<?= $kxJson !== '' ? ' data-kontext="' . esc($kxJson, 'attr') . '"' : '' ?><?= $refJson !== '' ? ' data-bilder="' . esc($refJson, 'attr') . '"' : '' ?> data-tipp="Auftragstext ins Eingabefeld übernehmen – startet nichts">Auftrag übernehmen</button><?php endif; ?>
        <?php if (! empty($l['schnappschuss_kennung'])): ?><span class="mut">·</span><a class="le-link" href="/verlauf#s<?= (int) $l['schnappschuss_nachher'] ?>" data-tipp="Zum Eintrag im Verlauf"><?= $ikon('verlauf', 13) ?> <?= esc($l['schnappschuss_kennung']) ?></a><?php endif; ?>
      </div>
      <div class="le-details" hidden>
        <dl>
          <dt>Kennung</dt><dd><code><?= esc($l['id']) ?></code> <button type="button" class="ikon kopieren klein" data-kopieren="<?= esc($l['id'], 'attr') ?>" data-tipp="Kennung kopieren" aria-label="Kennung kopieren"><?= $ikon('kopie', 13) ?></button></dd>
          <dt>Benutzer</dt><dd><?= esc($l['akteur_name'] ?: '–') ?> <span class="mut">(<?= esc($l['akteur_typ']) ?>)</span></dd>
          <dt>Zeitpunkt</dt><dd><?= $zeit($l['created_at']) ?></dd>
          <dt>Auftragstyp</dt><dd><?= esc($herkunft[1]) ?><?= $istFrage && ($p['quelle'] ?? '') === 'editor' ? ' <span class="mut">(aus dem Editor)</span>' : '' ?></dd>
          <dt>Betriebsart</dt><dd><?= $istFrage ? 'Fragen – nur Lesewerkzeuge, keine Änderungen' : 'Bearbeiten' ?></dd>
          <?php if ($kxText !== ''): ?><dt>Kontext</dt><dd><?= esc($kxText) ?></dd><?php endif; ?>
          <dt>Modell</dt><dd><?= esc($l['modell'] ?: '–') ?> <span class="mut">(Stufe <?= esc($l['stufe']) ?>)</span></dd>
          <dt>Token</dt><dd><?= number_format((int) $l['token_ein'], 0, ',', '.') ?> ein · <?= number_format((int) $l['token_aus'], 0, ',', '.') ?> aus<?= (int) $l['token_cache'] > 0 ? ' · ' . number_format((int) $l['token_cache'], 0, ',', '.') . ' aus dem Cache' : '' ?></dd>
          <dt>Kosten</dt><dd><?= esc(Kosten::euro((float) $l['kosten_vk_cent'])) ?></dd>
          <dt>Dauer</dt><dd><?= $dauer === null ? '–' : $dauer . ' s' ?></dd>
          <?php if (! empty($l['zusammenfassung'])): ?><dt>Zusammenfassung</dt><dd><?= esc($l['zusammenfassung']) ?></dd><?php endif; ?>
          <?php if ($andere !== [] || $bilder !== []): ?><dt>Geänderte Dateien</dt><dd><?php foreach (array_merge($andere, $bilder) as $d): ?><a href="/dateien?datei=<?= rawurlencode((string) $d) ?>"><?= esc('/' . $d) ?></a><br><?php endforeach; ?></dd><?php endif; ?>
          <?php if ($aufnahmenAlle !== []): ?><dt>Aufnahmen</dt><dd><?= count($aufnahmenAlle) ?> im Browser (<?= count(array_filter($aufnahmenAlle, static fn ($a) => ($a['art'] ?? '') === 'vergleich')) ?> Vergleiche)<?= $aufnahmen === [] ? ' <span class="mut">– Bilder nach ' . $aufnTage . ' Tagen gelöscht</span>' : (count($aufnahmen) < count($aufnahmenAlle) ? ' <span class="mut">– ' . (count($aufnahmenAlle) - count($aufnahmen)) . ' nicht mehr vorhanden</span>' : '') ?></dd><?php endif; ?>
          <?php if ($referenzen !== []): ?><dt>Beigegebene Bilder</dt><dd><?php foreach ($referenzen as $r): ?>Bild <?= (int) ($r['nummer'] ?? 0) ?>: /<?= esc((string) ($r['pfad'] ?? '')) ?><br><?php endforeach; ?></dd><?php endif; ?>
          <?php if (! empty($l['schnappschuss_kennung'])): ?><dt>Verlaufseintrag</dt><dd><a href="/verlauf#s<?= (int) $l['schnappschuss_nachher'] ?>"><?= esc($l['schnappschuss_kennung']) ?></a></dd><?php endif; ?>
          <?php if ($status === 'fehler' && $ergebnis !== ''): ?><dt>Fehler</dt><dd class="le-fehlertext"><?= esc($ergebnis) ?></dd><?php endif; ?>
        </dl>
        <details class="le-original"><summary>Vollständiger Originalauftrag</summary><pre><?= esc((string) $l['prompt']) ?></pre></details>
      </div>
    <?php endif; ?>
  </div>
</article>
