<?php

declare(strict_types=1);

namespace App\Libraries\Bild;

use App\Libraries\Dateien;

/**
 * Bilderverwaltung (Stefan, 20.12.2026): Liste aller Bilder des Arbeitsstands mit Maßen, Größe, Herkunft,
 * Begleitdaten und Verwendungsstatus. Keine KI-Aufrufe; alles wird aus Dateien und dem Log gelesen.
 *
 * Herkunft: „ki“ (Begleitdatei mit prompt), „ki_bearbeitet“ (Begleitdatei mit anweisung), „hochgeladen“
 * (laut Log hochgeladen), sonst null – nichts wird geraten.
 * Verwendung: Dateiname in Textdateien (HTML, CSS, JS, XML, SVG, Manifest) gesucht. Kommt derselbe Dateiname
 * mehrfach vor, ist die Zuordnung „unklar“. Ein fehlender Treffer ist keine Garantie für Nichtverwendung.
 */
final class Galerie
{
    public const ENTWURF_ORDNER = 'bilder/entwuerfe/';
    private const SUCH_ENDUNGEN  = ['html', 'htm', 'css', 'js', 'mjs', 'xml', 'svg', 'webmanifest', 'txt', 'md']; // keine .json: Begleitdateien sind keine Verwendung
    private const MAX_SUCH_BYTES = 2097152;

    public function __construct(private Dateien $dateien, private int $webseiteId)
    {
    }

    /** @return list<array<string, mixed>> */
    public function liste(bool $mitBegleit = false): array
    {
        $alle = $texte = [];
        $this->sammeln($this->dateien->baum(), $alle, $texte);
        $hochgeladen = $this->hochgeladen();
        $namen = [];
        foreach ($alle as $k) {
            $namen[basename($k['pfad'])] = ($namen[basename($k['pfad'])] ?? 0) + 1;
        }
        $inhalte = [];
        foreach ($texte as $t) {
            $voll = $this->dateien->voll($t);
            if (is_file($voll) && filesize($voll) <= self::MAX_SUCH_BYTES) {
                $inhalte[$t] = (string) file_get_contents($voll);
            }
        }
        $liste = [];
        foreach ($alle as $k) {
            $liste[] = $this->eintrag($k['pfad'], (int) $k['bytes'], $hochgeladen, $namen, $inhalte, $mitBegleit);
        }

        return $liste;
    }

    /** Ein Bild mit allen Angaben (für die Bearbeitungsansicht) */
    public function info(string $pfad): ?array
    {
        $voll = $this->dateien->voll($pfad);
        if (! is_file($voll) || ! Dateien::istBild($pfad)) {
            return null;
        }
        $alle = $texte = [];
        $this->sammeln($this->dateien->baum(), $alle, $texte);
        $namen = [];
        foreach ($alle as $k) {
            $namen[basename($k['pfad'])] = ($namen[basename($k['pfad'])] ?? 0) + 1;
        }
        $inhalte = [];
        foreach ($texte as $t) {
            $v = $this->dateien->voll($t);
            if (is_file($v) && filesize($v) <= self::MAX_SUCH_BYTES) {
                $inhalte[$t] = (string) file_get_contents($v);
            }
        }

        return $this->eintrag($pfad, (int) filesize($voll), $this->hochgeladen(), $namen, $inhalte, true);
    }

    /** Begleitdatei (JSON neben dem Bild) lesen; [] wenn keine oder beschädigt */
    public function begleit(string $pfad): array
    {
        $json = self::begleitPfad($pfad);
        $voll = $this->dateien->voll($json);
        if (! is_file($voll)) {
            return [];
        }
        $d = json_decode((string) file_get_contents($voll), true);

        return is_array($d) ? $d : [];
    }

    public static function begleitPfad(string $pfad): string
    {
        return (preg_replace('/\.[a-z0-9]+$/i', '', $pfad) ?? $pfad) . '.json';
    }

    /** Maße eines Bildes; SVG aus width/height/viewBox, sonst getimagesize */
    public static function masse(string $voll, string $pfad): array
    {
        if (Dateien::endung($pfad) === 'svg') {
            $kopf = (string) file_get_contents($voll, false, null, 0, 4096);
            if (preg_match('/viewBox\s*=\s*"[\s,]*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $kopf, $m)) {
                return [(int) round((float) $m[1]), (int) round((float) $m[2])];
            }
            if (preg_match('/\swidth\s*=\s*"([\d.]+)(px)?"/i', $kopf, $b) && preg_match('/\sheight\s*=\s*"([\d.]+)(px)?"/i', $kopf, $h)) {
                return [(int) round((float) $b[1]), (int) round((float) $h[1])];
            }

            return [null, null];
        }
        $g = @getimagesize($voll);

        return $g ? [(int) $g[0], (int) $g[1]] : [null, null];
    }

    private function eintrag(string $pfad, int $bytes, array $hochgeladen, array $namen, array $inhalte, bool $mitBegleit): array
    {
        $voll    = $this->dateien->voll($pfad);
        $begleit = $this->begleit($pfad);
        [$b, $h] = self::masse($voll, $pfad);
        $herkunft = null;
        if (isset($begleit['anweisung'])) {
            $herkunft = 'ki_bearbeitet';
        } elseif (isset($begleit['prompt'])) {
            $herkunft = 'ki';
        } elseif (isset($hochgeladen[$pfad])) {
            $herkunft = 'hochgeladen';
        }
        $entwurf = str_starts_with($pfad, self::ENTWURF_ORDNER);
        $name    = basename($pfad);
        $treffer = [];
        foreach ($inhalte as $datei => $inhalt) {
            if ($datei !== $pfad && str_contains($inhalt, $name)) {
                $treffer[] = $datei;
            }
        }
        $status = $entwurf ? 'entwurf' : (($namen[$name] ?? 1) > 1 && $treffer !== [] ? 'unklar' : ($treffer !== [] ? 'verwendet' : 'keine'));
        $e = [
            'pfad' => $pfad, 'name' => $name, 'bytes' => $bytes, 'groesse' => Dateien::groesse($bytes), 'breite' => $b, 'hoehe' => $h,
            'format' => strtoupper(Dateien::endung($pfad) === 'jpeg' ? 'jpg' : Dateien::endung($pfad)), 'mtime' => date(DATE_ATOM, (int) filemtime($voll)),
            'herkunft' => $herkunft, 'entwurf' => $entwurf, 'verwendung' => ['status' => $status, 'dateien' => $treffer],
            'ki' => $begleit !== [] && (isset($begleit['prompt']) || isset($begleit['anweisung'])),
            'hat_begleit' => $begleit !== [],
        ];
        if ($mitBegleit) {
            $e['begleit'] = $begleit;
            // Vorher-Nachher (20.12.2026): Quelldatei aus der Begleitdatei, nur wenn sie noch existiert, ein Bild ist
            // und nicht die Datei selbst (beim Ersetzen). „unveraendert“: seit der Bearbeitung nicht mehr angefasst.
            try {
                $q = ltrim((string) ($begleit['quelle'] ?? ''), '/');
                if ($q !== '' && $q !== $pfad && ! str_contains($q, '..') && ! str_contains($q, "\0") && Dateien::istBild($q) && is_file($qv = $this->dateien->voll($q))) {
                    [$qb, $qh] = self::masse($qv, $q);
                    $zeit = isset($begleit['zeit']) ? strtotime((string) $begleit['zeit']) : false;
                    $e['vergleich'] = ['pfad' => $q, 'breite' => $qb, 'hoehe' => $qh, 'unveraendert' => $zeit !== false && (int) filemtime($qv) <= $zeit + 5];
                }
            } catch (\Throwable) {
                // beschädigte Begleitdaten dürfen die Anzeige nicht stören
            }
        }

        return $e;
    }

    /** @return array<string, true> laut Log hochgeladene Pfade */
    private function hochgeladen(): array
    {
        $h = [];
        $zeilen = db_connect()->table('log')->select('details')->where('webseite_id', $this->webseiteId)->where('aktion', 'hochgeladen')->get()->getResultArray();
        foreach ($zeilen as $z) {
            foreach ((array) (((array) json_decode((string) $z['details'], true))['pfade'] ?? []) as $p) {
                $h[(string) $p] = true;
            }
        }

        return $h;
    }

    private function sammeln(array $knoten, array &$bilder, array &$texte): void
    {
        foreach ($knoten as $k) {
            if ($k['typ'] === 'ordner') {
                $this->sammeln($k['kinder'], $bilder, $texte);
            } elseif (Dateien::istBild($k['pfad'])) {
                $bilder[] = $k;
                if (Dateien::endung($k['pfad']) === 'svg') {
                    $texte[] = $k['pfad'];
                }
            } elseif (in_array(Dateien::endung($k['pfad']), self::SUCH_ENDUNGEN, true)) {
                $texte[] = $k['pfad'];
            }
        }
    }
}
