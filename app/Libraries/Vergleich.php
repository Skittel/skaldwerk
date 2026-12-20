<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Versionsvergleich (Editor-Modernisierung Phase 4, 20.12.2026, §28–§30): Änderungsübersicht zweier
 * Projektstände aus ihren Manifesten (bestehende Versionsverwaltung: schnappschuesse.manifest + inhaltsadressierte
 * Blobs) und Zeilen-Diff-Zähler für Textdateien (Myers O(ND), keine externe Bibliothek). Keine eigene
 * Versionsverwaltung, keine KI, keine Kosten. Die Darstellung übernimmt vergleich.js im Browser.
 */
final class Vergleich
{
    public const MAX_ZEILEN = 20000;

    public function __construct(private Arbeitsstand $arbeit, private Dateien $dateien)
    {
    }

    /** Pfad eines Blobs in der Ablage */
    public static function blobPfad(string $sha): ?string
    {
        if (! preg_match('/^[0-9a-f]{64}$/', $sha)) {
            return null;
        }
        $p = rtrim(config('Skaldwerk')->ablage, '/') . '/blobs/' . substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha;

        return is_file($p) ? $p : null;
    }

    /** Manifest des Arbeitsstands (pfad → sha256, bytes), wie Arbeitsstand::schnappschuss es anlegt – ohne zu speichern */
    public function arbeitsManifest(): array
    {
        $erg   = [];
        $gehen = function (array $knoten) use (&$gehen, &$erg): void {
            foreach ($knoten as $k) {
                if ($k['typ'] === 'ordner') {
                    $gehen($k['kinder']);
                } else {
                    $erg[$k['pfad']] = ['sha256' => hash_file('sha256', $this->dateien->voll($k['pfad'])), 'bytes' => (int) $k['bytes']];
                }
            }
        };
        $gehen($this->dateien->baum());
        ksort($erg);

        return $erg;
    }

    /**
     * Änderungsübersicht zwischen zwei Manifesten. Unveränderte Dateien (gleicher Hash) werden übersprungen.
     * @return array{dateien: array<int, array{pfad: string, art: string, text: bool, bild: bool, bytesVor: ?int, bytesNach: ?int, shaVor: ?string, shaNach: ?string, plus: ?int, minus: ?int, grund: ?string}>, plus: int, minus: int, anzahl: int}
     */
    public function uebersicht(array $vorher, array $nachher, ?callable $lesenVor = null, ?callable $lesenNach = null): array
    {
        $lesenVor  ??= fn (string $pfad, array $e): ?string => self::blob($e['sha256']);
        $lesenNach ??= fn (string $pfad, array $e): ?string => self::blob($e['sha256']);
        $d   = Arbeitsstand::unterschied($vorher, $nachher);
        $erg = ['dateien' => [], 'plus' => 0, 'minus' => 0, 'anzahl' => 0];
        $alle = array_merge(array_map(fn ($p) => [$p, 'neu'], $d['neu']), array_map(fn ($p) => [$p, 'geaendert'], $d['geaendert']), array_map(fn ($p) => [$p, 'geloescht'], $d['geloescht']));
        usort($alle, static fn ($a, $b) => strcmp($a[0], $b[0]));
        foreach ($alle as [$pfad, $art]) {
            $v = $vorher[$pfad] ?? null;
            $n = $nachher[$pfad] ?? null;
            $e = ['pfad' => $pfad, 'art' => $art, 'text' => false, 'bild' => Dateien::istBild($pfad) && Dateien::endung($pfad) !== 'svg', 'bytesVor' => $v['bytes'] ?? null, 'bytesNach' => $n['bytes'] ?? null,
                'shaVor' => $v['sha256'] ?? null, 'shaNach' => $n['sha256'] ?? null, 'plus' => null, 'minus' => null, 'grund' => null];
            if (Dateien::istTextEndung($pfad) && ($e['bytesVor'] ?? 0) <= Dateien::MAX_TEXT_BYTES && ($e['bytesNach'] ?? 0) <= Dateien::MAX_TEXT_BYTES) {
                $a = $v === null ? '' : $lesenVor($pfad, $v);
                $b = $n === null ? '' : $lesenNach($pfad, $n);
                if ($a === null || $b === null) {
                    $e['grund'] = 'Inhalt nicht verfügbar';
                } elseif (! mb_check_encoding($a, 'UTF-8') || ! mb_check_encoding($b, 'UTF-8')) {
                    $e['grund'] = 'kein UTF-8-Text';
                } else {
                    $e['text'] = true;
                    $z = self::zeilenDiff($a, $b);
                    if ($z === null) {
                        $e['grund'] = 'zu groß für den Zeilenvergleich';
                    } else {
                        [$e['plus'], $e['minus']] = $z;
                        $erg['plus'] += $z[0];
                        $erg['minus'] += $z[1];
                    }
                }
            }
            $erg['dateien'][] = $e;
        }
        $erg['anzahl'] = count($erg['dateien']);

        return $erg;
    }

    public static function blob(string $sha): ?string
    {
        $p = self::blobPfad($sha);

        return $p === null ? null : (string) file_get_contents($p);
    }

    /**
     * Zeilen-Diff-Zähler [hinzugefügt, entfernt] nach Myers (O(ND)); null, wenn zu groß.
     * @return array{0: int, 1: int}|null
     */
    public static function zeilenDiff(string $a, string $b): ?array
    {
        if ($a === $b) {
            return [0, 0];
        }
        $za = $a === '' ? [] : explode("\n", str_replace("\r\n", "\n", $a));
        $zb = $b === '' ? [] : explode("\n", str_replace("\r\n", "\n", $b));
        $n  = count($za);
        $m  = count($zb);
        if ($n + $m > 2 * self::MAX_ZEILEN) {
            return null;
        }
        // gemeinsamen Anfang und Ende abschneiden
        $i = 0;
        while ($i < $n && $i < $m && $za[$i] === $zb[$i]) {
            $i++;
        }
        $j = 0;
        while ($j < $n - $i && $j < $m - $i && $za[$n - 1 - $j] === $zb[$m - 1 - $j]) {
            $j++;
        }
        $za = array_slice($za, $i, $n - $i - $j);
        $zb = array_slice($zb, $i, $m - $i - $j);
        $n  = count($za);
        $m  = count($zb);
        if ($n === 0 || $m === 0) {
            return [$m, $n];
        }
        // Zeilen auf Ganzzahlen abbilden
        $ids = [];
        $ia  = [];
        $ib  = [];
        foreach ($za as $z) {
            $ia[] = $ids[$z] ??= count($ids);
        }
        foreach ($zb as $z) {
            $ib[] = $ids[$z] ??= count($ids);
        }
        $max = $n + $m;
        $v   = [1 => 0];
        for ($d = 0; $d <= $max; $d++) {
            for ($k = -$d; $k <= $d; $k += 2) {
                if ($k === -$d || ($k !== $d && ($v[$k - 1] ?? -1) < ($v[$k + 1] ?? -1))) {
                    $x = $v[$k + 1] ?? 0;
                } else {
                    $x = ($v[$k - 1] ?? 0) + 1;
                }
                $y = $x - $k;
                while ($x < $n && $y < $m && $ia[$x] === $ib[$y]) {
                    $x++;
                    $y++;
                }
                $v[$k] = $x;
                if ($x >= $n && $y >= $m) {
                    // D = Anzahl Einfügungen + Löschungen; gemeinsame Zeilen = (n + m - D) / 2
                    $gemeinsam = intdiv($n + $m - $d, 2);

                    return [$m - $gemeinsam, $n - $gemeinsam];
                }
            }
            if ($d > 4000 && $n * $m > 4_000_000) { // Laufzeitschutz bei sehr unterschiedlichen großen Dateien
                return null;
            }
        }

        return null;
    }
}
