<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Dateien;
use App\Libraries\Einbinden;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Seite „Vorschau“ (UI-Auftrag Phase 2, 20.12.2026, §5–§14): der Arbeitsstand in der gemeinsamen Vorschau-Komponente
 * (vorschau.js) – flexibel, Desktop/Tablet/Mobil mit Auflösungen, Vergleich mehrerer Geräte, Zoom, Drehen, Seitenauswahl.
 * Die Auslieferung bleibt auf der getrennten Vorschau-Domain (Controller Vorschau).
 */
class Vorschauseite extends Editor
{
    /** Kurzliste für Startseite, KI-Assistent und Editor (Desktop, Tablet, Smartphone) */
    public const ANSICHTEN = ['desktop' => [1280, 800, 'Desktop'], 'tablet' => [820, 1180, 'Tablet'], 'mobil' => [390, 844, 'Mobil']];

    /** Auflösungen je Gerätetyp (§7.2–§7.4), CSS-Pixel, keine Geräteemulation */
    public const GERAETE = [
        'desktop' => ['kompakt' => [1280, 800, 'Kompakt'], 'notebook' => [1366, 768, 'Notebook'], 'notebook-gross' => [1536, 864, 'Notebook groß'], 'fullhd' => [1920, 1080, 'Full HD'], 'wqhd' => [2560, 1440, 'WQHD'], '4k' => [3840, 2160, '4K']],
        'tablet'  => ['klein' => [768, 1024, 'Klein'], 'standard' => [820, 1180, 'Standard'], 'gross' => [1024, 1366, 'Groß']],
        'mobil'   => ['sehr-klein' => [320, 568, 'Sehr klein'], 'klein' => [360, 800, 'Klein'], 'standard' => [390, 844, 'Standard'], 'gross' => [412, 915, 'Groß'], 'sehr-gross' => [430, 932, 'Sehr groß']],
    ];

    public const STANDARD = ['desktop' => 'kompakt', 'tablet' => 'standard', 'mobil' => 'standard'];

    /** Reine Vorschau ohne jedes Bearbeiten (Stefan, 22.12.2026): kein Inspektor, kein Elementdialog */
    public function index(): string
    {
        return $this->seite(false);
    }

    /** Visueller Editor: dieselbe Komponente, Elementauswahl sofort aktiv (Stefan, 22.12.2026) */
    public function visuell(): string
    {
        return $this->seite(true);
    }

    private function seite(bool $bearbeiten): string
    {
        $ansicht = (string) $this->request->getGet('ansicht');
        $geraet  = (string) $this->request->getGet('geraet');
        $pfad    = Dateien::normalisieren((string) $this->request->getGet('pfad')) ?? '';

        return view('editor/vorschau', $this->ansicht() + [
            'bearbeiten' => $bearbeiten,
            'ansicht'   => in_array($ansicht, ['flexibel', 'desktop', 'tablet', 'mobil', 'vergleich'], true) ? $ansicht : null,
            'geraet'    => preg_match('/^[a-z0-9-]{1,20}$/', $geraet) ? $geraet : null,
            'pfad'      => $pfad,
            'ansichten' => self::ANSICHTEN,
            'geraete'   => self::GERAETE,
            'standard'  => self::STANDARD,
            'stufen'    => $this->stufen(), // Modellwahl im KI-Inspektor (UI-Auftrag Phase 3)
        ]);
    }

    /** Aufrufbare Seiten für die Seitenauswahl (§12): HTML-Dateien ohne Includes (teile/) und Systemdateien, mit Titel */
    public function seiten(): ResponseInterface
    {
        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['seiten' => self::seitenliste($this->dateien)]);
    }

    /** @return list<array{pfad: string, titel: string}> */
    public static function seitenliste(Dateien $dateien): array
    {
        $erg   = [];
        $gehen = static function (array $knoten) use (&$gehen, &$erg, $dateien): void {
            foreach ($knoten as $k) {
                if ($k['typ'] === 'ordner') {
                    $gehen($k['kinder']);
                    continue;
                }
                $p = $k['pfad'];
                if (! Einbinden::istHtml($p) || Einbinden::istTeil($p) || ! empty($k['system'])) {
                    continue;
                }
                $erg[] = ['pfad' => $p, 'titel' => self::titel($dateien->voll($p)) ?? basename($p)];
            }
        };
        $gehen($dateien->baum());
        // Startseite zuerst, dann alphabetisch nach Pfad
        usort($erg, static fn (array $a, array $b): int => ($a['pfad'] === 'index.html' ? 0 : 1) <=> ($b['pfad'] === 'index.html' ? 0 : 1) ?: strnatcasecmp($a['pfad'], $b['pfad']));

        return array_slice($erg, 0, 500);
    }

    /** <title> einer HTML-Datei (erste 64 KB), ohne Tags und Mehrfachleerzeichen; null, wenn keiner */
    public static function titel(string $voll): ?string
    {
        $kopf = (string) @file_get_contents($voll, false, null, 0, 65536);
        if ($kopf === '' || ! preg_match('#<title[^>]*>(.*?)</title>#is', $kopf, $m)) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        return $t === '' ? null : mb_substr($t, 0, 120);
    }
}
