<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Gemeinsame SVG-Icon-Bibliothek (Phase 1 des UI-Auftrags, 20.12.2026). Strich-Icons mit 24er Raster,
 * Linienstärke 2, Farbe „currentColor“ – dieselben Formen wie in der Hauptnavigation, im KI-Assistenten,
 * in der Bilderverwaltung und im Editor (editor.js PFADE/uiIkon). Neue Oberflächen holen ihre Icons hier,
 * damit es keine Parallelsätze mehr gibt. Keine Emojis als Icons.
 */
final class Ikonen
{
    /** @var array<string,string> Pfade je Name */
    public const PFADE = [
        // Hauptnavigation
        'start'      => '<path d="M3 11 12 3l9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'vorschau'   => '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'visuell'    => '<path d="m4 4 7 16 2-7 7-2z"/><path d="m14 13 6 6"/>', // Visueller Editor (22.12.2026): Zeiger
        'ki'         => '<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 14c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/><path d="M5 16c.2 1.2.9 1.9 2 2-1.1.2-1.8.9-2 2-.2-1.1-.9-1.8-2-2 1.1-.2 1.8-.9 2-2Z"/>',
        'bilder'     => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'editor'     => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
        'verlauf'    => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 8v4l3 2"/>',
        'verbrauch'  => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'tipps'      => '<path d="M9 18h6"/><path d="M10 21h4"/><path d="M8 13a6 6 0 1 1 8 0c-1 1-1.5 2-1.5 3h-5c0-1-.5-2-1.5-3Z"/>',
        'vorschauen' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
        'zugaenge'   => '<circle cx="8" cy="15" r="4"/><path d="m10.9 12.1 9.1-9.1"/><path d="m16 7 3 3"/><path d="m13 10 2 2"/>',
        // Verlaufstypen (§26)
        'editor-stift' => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h6"/><path d="M14 3v5h5"/><path d="m21 13-7 7h-3v-3l7-7z"/>',
        'bild-stift'   => '<path d="M11 20H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5"/><circle cx="9" cy="10" r="2"/><path d="m3 17 6-6 4 4"/><path d="m21 14-6 6h-3v-3l6-6z"/>',
        'hochladen'  => '<path d="M12 16V4"/><path d="m6 10 6-6 6 6"/><path d="M4 20h16"/>',
        'herunterladen' => '<path d="M12 4v12"/><path d="m6 10 6 6 6-6"/><path d="M4 20h16"/>',
        'archiv'     => '<rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8"/><path d="M10 12h4"/>',
        'history'    => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 8v4l3 2"/>',
        'schnittstelle' => '<circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><path d="M8.2 7.2 10.8 16M15.8 7.2 13.2 16"/>',
        'paket'      => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5"/><path d="M12 12v9"/>',
        'plus'       => '<path d="M12 5v14"/><path d="M5 12h14"/>',
        // Werkzeugleisten (§6)
        'zurueck'    => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
        'vorwaerts'  => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'links'      => '<path d="m15 18-6-6 6-6"/>',
        'rechts'     => '<path d="m9 18 6-6-6-6"/>',
        'pfeil'      => '<path d="m6 9 6 6 6-6"/>',
        'pfeil-rechts' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
        'neu-laden'  => '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/>',
        'tab'        => '<path d="M7 17 17 7"/><path d="M8 7h9v9"/>',
        'vollbild'   => '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
        'einpassen'  => '<path d="M15 3h6v6"/><path d="M9 21H3v-6"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/>',
        'zoom-plus'  => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M11 8v6M8 11h6"/>',
        'zoom-minus' => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/>',
        'lupe'       => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'drehen'     => '<path d="M17 2v4h4"/><path d="M20.5 6A9 9 0 0 0 4 10"/><path d="M7 22v-4H3"/><path d="M3.5 18A9 9 0 0 0 20 14"/>',
        'desktop'    => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8"/><path d="M12 16v4"/>',
        'tablet'     => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M12 17.5h.01"/>',
        'mobil'      => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M12 18h.01"/>',
        'flexibel'   => '<path d="M3 12h18"/><path d="m7 8-4 4 4 4"/><path d="m17 8 4 4-4 4"/>',
        'vergleich'  => '<path d="M12 3v18"/><rect x="3" y="6" width="6" height="12" rx="1"/><rect x="15" y="6" width="6" height="12" rx="1"/>',
        'mehr'       => '<circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>',
        'cursor-ki'  => '<path d="m4 4 7 16 2-7 7-2z"/><path d="M19 13c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/>',
        'seiten'     => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/>',
        // Allgemein
        'kopieren'   => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
        'haken'      => '<path d="m5 12 5 5L20 7"/>',
        'zu'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'suche'      => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'filter'     => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
        'info'       => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/>',
        'warnung'    => '<path d="M12 3 2 20h20z"/><path d="M12 10v4"/><path d="M12 17h.01"/>',
        'uhr'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'kalender'   => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M8 3v4M16 3v4"/>',
        'person'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'link'       => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'qr'         => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v2M17 20h3M14 20h.01M20 18h.01"/>',
        'stift'      => '<path d="m3 21 4-1 11-11-3-3L4 17z"/><path d="m14 7 3 3"/>',
        'papierkorb' => '<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>',
        'schloss'    => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'schloss-auf' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>',
        'an-aus'     => '<path d="M12 3v9"/><path d="M6.3 6.3a8 8 0 1 0 11.4 0"/>',
        'dokument'   => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/>',
        'herunter-csv' => '<path d="M12 4v10"/><path d="m8 10 4 4 4-4"/><path d="M4 18v2h16v-2"/>',
        'sparkles'   => '<path d="M12 3c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M19 14c.3 1.7 1.3 2.7 3 3-1.7.3-2.7 1.3-3 3-.3-1.7-1.3-2.7-3-3 1.7-.3 2.7-1.3 3-3Z"/><path d="M5 16c.2 1.2.9 1.9 2 2-1.1.2-1.8.9-2 2-.2-1.1-.9-1.8-2-2 1.1-.2 1.8-.9 2-2Z"/>',
        'bild'       => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'datei'      => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/>',
        'ordner'     => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'augen-zu'   => '<path d="m3 3 18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3 3.9"/><path d="M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a10 10 0 0 0 3.4-.6"/>',
        'support'    => '<circle cx="12" cy="12" r="9"/><path d="M8.5 9.5a3.5 3.5 0 1 1 5 3.2c-1 .5-1.5 1.1-1.5 2.3"/><path d="M12 18h.01"/>',
    ];

    /**
     * SVG-Element als HTML. $groesse in Pixeln (16–20 üblich), $staerke Linienstärke.
     * Unbekannte Namen liefern ein leeres Quadrat statt eines Fehlers – so fällt ein Tippfehler auf, bricht aber die Seite nicht.
     */
    public static function svg(string $name, int $groesse = 16, float $staerke = 2.0, string $klasse = ''): string
    {
        $pfad = self::PFADE[$name] ?? '<rect x="4" y="4" width="16" height="16" rx="2" stroke-dasharray="3 2"/>';
        $fill = $name === 'mehr' ? 'currentColor' : 'none';

        return '<svg viewBox="0 0 24 24" width="' . $groesse . '" height="' . $groesse . '" fill="' . $fill . '" stroke="currentColor" stroke-width="' . rtrim(rtrim(number_format($staerke, 1, '.', ''), '0'), '.') . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . ($klasse !== '' ? ' class="' . htmlspecialchars($klasse, ENT_QUOTES) . '"' : '') . '>' . $pfad . '</svg>';
    }

    /** Icon zu einer Verlaufsaktion (Schnappschuss-Spalte „aktion“), §26 */
    public static function fuerAktion(string $aktion, string $akteurTyp = 'sitzung'): string
    {
        if ($akteurTyp === 'api_zugang') {
            return 'schnittstelle';
        }

        return match (true) {
            $aktion === 'ki', $aktion === 'ki_lauf' => 'ki',
            $aktion === 'ki_bild', $aktion === 'bild_erzeugt' => 'bild',
            str_starts_with($aktion, 'bild_') => 'bild-stift',
            $aktion === 'hochgeladen', $aktion === 'hochladen' => 'hochladen',
            $aktion === 'ersetzt', $aktion === 'zip_import' => 'archiv',
            $aktion === 'wiederhergestellt', $aktion === 'datei_wiederhergestellt' => 'history',
            $aktion === 'stand' => 'paket',
            $aktion === 'angelegt' => 'plus',
            default => 'editor-stift',
        };
    }
}
