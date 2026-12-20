<?php

declare(strict_types=1);

namespace App\Libraries;

use RuntimeException;

/** Dateizugriff im Arbeitsordner einer Webseite, immer mit Pfadprüfung. */
final class Dateien
{
    public const MAX_TEXT_BYTES = 2097152;

    private const TEXT_ENDUNGEN = ['html', 'htm', 'css', 'js', 'mjs', 'json', 'txt', 'md', 'xml', 'svg', 'csv', 'webmanifest', 'map', 'yml', 'yaml', 'toml', 'ini', 'htaccess', 'rss', 'atom', 'vtt', 'srt'];
    private const BILD_ENDUNGEN = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp'];
    private const VERBOTEN      = ['php', 'phtml', 'phar', 'cgi', 'pl', 'py', 'sh', 'exe', 'dll', 'so'];

    public function __construct(private Arbeitsstand $arbeit)
    {
    }

    /** Relativen Pfad bereinigen; null, wenn unzulässig. Leerer String = Wurzel. */
    public static function normalisieren(string $pfad): ?string
    {
        $pfad = str_replace('\\', '/', trim($pfad));
        $pfad = preg_replace('#/+#', '/', $pfad);
        $pfad = trim($pfad, '/');
        if ($pfad === '') {
            return '';
        }
        if (str_contains($pfad, "\0") || strlen($pfad) > 500) {
            return null;
        }
        foreach (explode('/', $pfad) as $teil) {
            if ($teil === '.' || $teil === '..' || $teil === '' || ! preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._()\-]*$/u', $teil) && ! preg_match('/^\.[\p{L}\p{N}_\-]+$/u', $teil)) {
                return null;
            }
        }

        return $pfad;
    }

    public static function endung(string $pfad): string
    {
        return strtolower(pathinfo($pfad, PATHINFO_EXTENSION));
    }

    public static function erlaubt(string $pfad): bool
    {
        return ! in_array(self::endung($pfad), self::VERBOTEN, true);
    }

    public static function istTextEndung(string $pfad): bool
    {
        return in_array(self::endung($pfad), self::TEXT_ENDUNGEN, true);
    }

    public static function istBild(string $pfad): bool
    {
        return in_array(self::endung($pfad), self::BILD_ENDUNGEN, true);
    }

    public function voll(string $rel): string
    {
        return rtrim($this->arbeit->pfad() . '/' . $rel, '/');
    }

    public function existiert(string $rel): bool
    {
        return file_exists($this->voll($rel));
    }

    /** Verschachtelter Baum: Ordner zuerst, dann Dateien, jeweils alphabetisch. */
    public function baum(string $rel = ''): array
    {
        $voll = $this->voll($rel);
        if (! is_dir($voll)) {
            return [];
        }
        $ordner = $dateien = [];
        foreach (scandir($voll) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $kind = ($rel === '' ? '' : $rel . '/') . $name;
            if (is_dir($voll . '/' . $name)) {
                $ordner[$name] = ['typ' => 'ordner', 'name' => $name, 'pfad' => $kind, 'kinder' => $this->baum($kind)];
            } else {
                $dateien[$name] = ['typ' => 'datei', 'name' => $name, 'pfad' => $kind, 'bytes' => filesize($voll . '/' . $name)];
            }
        }
        // Skaldwerk-Systemdateien kennzeichnen (Editor-Modernisierung, 20.12.2026): JSON-Begleitdateien der Bilder
        foreach ($dateien as $name => $d) {
            if (self::endung($name) === 'json' && $this->istBegleitdatei($d['pfad'], array_keys($dateien))) {
                $dateien[$name]['system'] = true;
            }
        }
        ksort($ordner, SORT_NATURAL | SORT_FLAG_CASE);
        ksort($dateien, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values(array_merge($ordner, $dateien));
    }

    /**
     * Begleitdatei eines Bildes? Gleichnamige Bilddatei im selben Ordner und die Struktur, die
     * Bilder::speichern schreibt (breite, hoehe, zeit) – nicht nur die Endung.
     *
     * @param string[]|null $nachbarn Dateinamen im selben Ordner, falls schon bekannt
     */
    public function istBegleitdatei(string $rel, ?array $nachbarn = null): bool
    {
        if (self::endung($rel) !== 'json') {
            return false;
        }
        $voll  = $this->voll($rel);
        $stamm = preg_replace('/\.json$/i', '', basename($rel));
        $nachbarn ??= is_dir(dirname($voll)) ? (scandir(dirname($voll)) ?: []) : [];
        $bild = false;
        foreach ($nachbarn as $n) {
            if ($n !== basename($rel) && preg_replace('/\.[a-z0-9]+$/i', '', $n) === $stamm && self::istBild($n)) {
                $bild = true;
                break;
            }
        }
        if (! $bild || ! is_file($voll) || filesize($voll) > 65536) {
            return false;
        }
        $d = json_decode((string) file_get_contents($voll), true);

        return is_array($d) && isset($d['breite'], $d['hoehe'], $d['zeit']);
    }

    /** SHA-256 des aktuellen Dateiinhalts (für den Versionsabgleich beim Speichern) */
    public function sha256(string $rel): ?string
    {
        $voll = $this->voll($rel);

        return is_file($voll) ? hash_file('sha256', $voll) : null;
    }

    public function lesen(string $rel): string
    {
        $voll = $this->voll($rel);
        if (! is_file($voll)) {
            throw new RuntimeException('Datei nicht gefunden.');
        }

        return (string) file_get_contents($voll);
    }

    public function schreiben(string $rel, string $inhalt): void
    {
        if (! self::erlaubt($rel)) {
            throw new RuntimeException('Dieser Dateityp ist nicht erlaubt.');
        }
        $voll = $this->voll($rel);
        if (is_dir($voll)) {
            throw new RuntimeException('Pfad ist ein Ordner.');
        }
        is_dir(dirname($voll)) || mkdir(dirname($voll), 0750, true);
        if (file_put_contents($voll, $inhalt) === false) {
            throw new RuntimeException('Datei konnte nicht geschrieben werden.');
        }
    }

    public function ordnerAnlegen(string $rel): void
    {
        $voll = $this->voll($rel);
        if (file_exists($voll)) {
            throw new RuntimeException('Gibt es schon.');
        }
        if (! mkdir($voll, 0750, true)) {
            throw new RuntimeException('Ordner konnte nicht angelegt werden.');
        }
    }

    public function loeschen(string $rel): int
    {
        if ($rel === '') {
            throw new RuntimeException('Die Wurzel kann nicht gelöscht werden.');
        }
        $voll = $this->voll($rel);
        if (is_dir($voll)) {
            $n = iterator_count(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($voll, \FilesystemIterator::SKIP_DOTS)));
            Arbeitsstand::ordnerLoeschen($voll);

            return $n;
        }
        if (! is_file($voll) || ! unlink($voll)) {
            throw new RuntimeException('Datei nicht gefunden.');
        }

        return 1;
    }

    public function umbenennen(string $von, string $nach): void
    {
        if ($von === '' || $nach === '') {
            throw new RuntimeException('Pfad fehlt.');
        }
        if (! self::erlaubt($nach)) {
            throw new RuntimeException('Dieser Dateityp ist nicht erlaubt.');
        }
        $a = $this->voll($von);
        $b = $this->voll($nach);
        if (! file_exists($a)) {
            throw new RuntimeException('Quelle nicht gefunden.');
        }
        if (file_exists($b)) {
            throw new RuntimeException('Ziel gibt es schon.');
        }
        if (is_dir($a) && str_starts_with($b . '/', $a . '/')) {
            throw new RuntimeException('Ordner kann nicht in sich selbst verschoben werden.');
        }
        is_dir(dirname($b)) || mkdir(dirname($b), 0750, true);
        if (! rename($a, $b)) {
            throw new RuntimeException('Umbenennen fehlgeschlagen.');
        }
    }

    public static function mime(string $pfad): string
    {
        $t = ['html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8', 'json' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp', 'txt' => 'text/plain; charset=utf-8', 'md' => 'text/plain; charset=utf-8', 'xml' => 'application/xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav', 'webmanifest' => 'application/manifest+json', 'csv' => 'text/csv; charset=utf-8', 'zip' => 'application/zip'];

        return $t[self::endung($pfad)] ?? 'application/octet-stream';
    }

    public static function groesse(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }

        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
}
