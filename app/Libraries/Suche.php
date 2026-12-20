<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Projektweite Textsuche (Editor-Modernisierung, 20.12.2026, §22–§23): direkter Scan der Textdateien des
 * Arbeitsstands über Dateien – ohne Shell, Index, Dienst oder KI. Liefert Treffer mit Zeile, Spalte und
 * kompaktem Ausschnitt sowie Zähler (untersuchte Dateien, Bytes, Laufzeit) und übersprungene Dateien mit Grund.
 * Mandant und Rechte sichert der Controller; hier wird nur der eine Arbeitsstand gelesen.
 * Ein Ergebnis-Cache je Datei-SHA-256 ließe sich in text()/Farbanalyse::palette() ansetzen; derzeit unnötig.
 */
final class Suche
{
    public const MAX_TREFFER  = 500;
    public const MAX_SEKUNDEN = 8.0;
    public const MAX_BEGRIFF  = 300;
    private const AUSSCHNITT  = 60; // Zeichen vor und nach dem Treffer im Ausschnitt

    public function __construct(private Dateien $dateien)
    {
    }

    /**
     * Textdateien des Arbeitsstands, flach: [pfad, bytes, system]. Systemdateien (JSON-Begleitdateien der
     * Bilder) nur auf Wunsch; Dateifilter wie „*.html, *.css“ oder „css/*.css“.
     * @return array<int, array{pfad: string, bytes: int, system: bool}>
     */
    public function textdateien(bool $mitSystem = false, string $filter = ''): array
    {
        $muster = self::filterMuster($filter);
        $erg    = [];
        $gehen  = static function (array $knoten) use (&$gehen, &$erg, $mitSystem, $muster): void {
            foreach ($knoten as $k) {
                if ($k['typ'] === 'ordner') {
                    $gehen($k['kinder']);
                    continue;
                }
                if (! Dateien::istTextEndung($k['pfad']) || (! $mitSystem && ! empty($k['system']))) {
                    continue;
                }
                if ($muster !== [] && ! self::passt($k['pfad'], $muster)) {
                    continue;
                }
                $erg[] = ['pfad' => $k['pfad'], 'bytes' => (int) $k['bytes'], 'system' => ! empty($k['system'])];
            }
        };
        $gehen($this->dateien->baum());

        return $erg;
    }

    /** „*.html, *.css“ → ['*.html', '*.css']; nur Zeichen, die in Pfaden vorkommen dürfen */
    public static function filterMuster(string $filter): array
    {
        $erg = [];
        foreach (preg_split('/[,\s;]+/', trim($filter)) ?: [] as $m) {
            $m = trim($m);
            if ($m === '' || $m === '*' || $m === '*.*' || preg_match('~[^\w.*?/\-]~u', $m) || str_contains($m, '..')) {
                continue;
            }
            $erg[] = ltrim($m, '/');
        }

        return array_values(array_unique($erg));
    }

    public static function passt(string $pfad, array $muster): bool
    {
        foreach ($muster as $m) {
            if (str_contains($m, '/') ? fnmatch($m, $pfad) : fnmatch($m, basename($pfad))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Suchmuster als PCRE: Begriff wörtlich oder als regulärer Ausdruck, optional ganze Wörter und
     * Groß-/Kleinschreibung. null bei leerem Begriff oder ungültigem Ausdruck.
     */
    public static function regex(string $begriff, bool $gross, bool $wort, bool $regex): ?string
    {
        if ($begriff === '' || mb_strlen($begriff) > self::MAX_BEGRIFF) {
            return null;
        }
        $kern = $regex ? str_replace('~', '\~', $begriff) : preg_quote($begriff, '~');
        if ($wort) {
            $kern = '(?<![\p{L}\p{N}_])(?:' . $kern . ')(?![\p{L}\p{N}_])';
        }
        $muster = '~' . $kern . '~u' . ($gross ? '' : 'i');
        if (@preg_match($muster, '') === false) {
            return null;
        }

        return $muster;
    }

    /**
     * Volltextsuche. $opt: gross, wort, regex (bool), filter (string), system (bool), ab (int), max (int).
     * Rückgabe: treffer[{pfad, zeile, spalte, laenge, text, von}], gesamt, dateien, proDatei{pfad: n}, untersucht, bytes,
     * dauer_ms, uebersprungen[{pfad, grund}], unvollstaendig, limitiert, ab – oder fehler.
     */
    public function text(string $begriff, array $opt = []): array
    {
        $start  = hrtime(true);
        $muster = self::regex($begriff, ! empty($opt['gross']), ! empty($opt['wort']), ! empty($opt['regex']));
        if ($muster === null) {
            return ['fehler' => ! empty($opt['regex']) ? 'Der reguläre Ausdruck ist ungültig.' : 'Bitte einen Suchbegriff eingeben (höchstens ' . self::MAX_BEGRIFF . ' Zeichen).'];
        }
        $max = min(self::MAX_TREFFER, max(1, (int) ($opt['max'] ?? self::MAX_TREFFER)));
        $ab  = max(0, (int) ($opt['ab'] ?? 0));
        $treffer = $uebersprungen = $proDatei = [];
        $gesamt = $dateienMit = $untersucht = $bytes = 0;
        $limitiert = false;
        $alt = ini_set('pcre.backtrack_limit', '300000');

        foreach ($this->textdateien(! empty($opt['system']), (string) ($opt['filter'] ?? '')) as $d) {
            if ((hrtime(true) - $start) / 1e9 > self::MAX_SEKUNDEN) {
                $limitiert = true;
                $uebersprungen[] = ['pfad' => $d['pfad'], 'grund' => 'Zeitgrenze erreicht'];
                continue;
            }
            if ($d['bytes'] > Dateien::MAX_TEXT_BYTES) {
                $uebersprungen[] = ['pfad' => $d['pfad'], 'grund' => 'größer als 2 MB'];
                continue;
            }
            try {
                $inhalt = $this->dateien->lesen($d['pfad']);
            } catch (\Throwable) {
                $uebersprungen[] = ['pfad' => $d['pfad'], 'grund' => 'nicht lesbar'];
                continue;
            }
            if (! mb_check_encoding($inhalt, 'UTF-8')) {
                $uebersprungen[] = ['pfad' => $d['pfad'], 'grund' => 'kein UTF-8-Text'];
                continue;
            }
            $untersucht++;
            $bytes += strlen($inhalt);
            $n = 0;
            foreach (explode("\n", $inhalt) as $i => $zeile) {
                $zeile = rtrim($zeile, "\r");
                if ($zeile === '') {
                    continue;
                }
                $r = @preg_match_all($muster, $zeile, $m, PREG_OFFSET_CAPTURE);
                if ($r === false) {
                    $uebersprungen[] = ['pfad' => $d['pfad'], 'grund' => 'Ausdruck zu aufwendig (ab Zeile ' . ($i + 1) . ')'];
                    break;
                }
                if ($r === 0) {
                    continue;
                }
                foreach ($m[0] as [$text, $off]) {
                    if ($text === '') {
                        continue;
                    }
                    $gesamt++;
                    $n++;
                    if ($gesamt > $ab && count($treffer) < $max) {
                        $treffer[] = self::treffer($d['pfad'], $i + 1, $zeile, (int) $off, strlen($text));
                    }
                }
            }
            if ($n > 0) {
                $dateienMit++;
                $proDatei[$d['pfad']] = $n;
            }
        }
        if ($alt !== false) {
            ini_set('pcre.backtrack_limit', $alt);
        }

        return [
            'treffer' => $treffer, 'gesamt' => $gesamt, 'dateien' => $dateienMit, 'untersucht' => $untersucht, 'bytes' => $bytes,
            'dauer_ms' => (int) round((hrtime(true) - $start) / 1e6), 'uebersprungen' => $uebersprungen,
            'unvollstaendig' => $limitiert || $ab + count($treffer) < $gesamt, 'limitiert' => $limitiert, 'ab' => $ab, 'proDatei' => $proDatei,
        ];
    }

    /** Ein Treffer mit Zeichen-Spalte (0-basiert) und kompaktem Ausschnitt; von = Position des Treffers im Ausschnitt */
    public static function treffer(string $pfad, int $zeile, string $zeilentext, int $byteOff, int $byteLaenge): array
    {
        $spalte = mb_strlen(substr($zeilentext, 0, $byteOff));
        $laenge = mb_strlen(substr($zeilentext, $byteOff, $byteLaenge));
        $len    = mb_strlen($zeilentext);
        $von    = max(0, $spalte - self::AUSSCHNITT);
        $bis    = min($len, $spalte + $laenge + self::AUSSCHNITT);
        $text   = mb_substr($zeilentext, $von, $bis - $von);
        if ($von === 0) { // führende Einrückung weg, Trefferposition mitziehen
            $getrimmt = ltrim($text);
            $von     += mb_strlen($text) - mb_strlen($getrimmt);
            $text     = $getrimmt;
        }
        $pos = $spalte - $von;
        if ($von > 0) {
            $text = '…' . $text;
            $pos++;
        }
        if ($bis < $len) {
            $text .= '…';
        }

        return ['pfad' => $pfad, 'zeile' => $zeile, 'spalte' => $spalte, 'laenge' => $laenge, 'text' => $text, 'von' => $pos];
    }
}
