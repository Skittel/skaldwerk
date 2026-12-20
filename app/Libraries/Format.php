<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Ki\Kosten;
use CodeIgniter\I18n\Time;
use Throwable;

/**
 * Darstellung von Datum, Zahlen und Mengen in der Oberfläche (Phase 1 des UI-Auftrags, 20.12.2026, §3):
 * „20.12.2026 · 16:37 Uhr“, „1.234,56 €“, „1 Datei“ / „2 Dateien“, „Heute, 16:37“. Keine ISO-Daten in der UI.
 * Die Sprache kommt aus webseiten.sprache; außer Deutsch wird neutral formatiert (ISO-nahe Reihenfolge).
 */
final class Format
{
    private const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const TAGE   = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];

    public static function zeit(mixed $z): ?Time
    {
        if ($z instanceof Time) {
            return $z;
        }
        if ($z === null || $z === '' || $z === 0) {
            return null;
        }
        try {
            return Time::parse((string) $z);
        } catch (Throwable) {
            return null;
        }
    }

    /** „20.12.2026 · 16:37 Uhr“ bzw. „20.12.2026“; „–“ ohne Wert */
    public static function datum(mixed $z, bool $mitZeit = true, string $sprache = 'de'): string
    {
        $t = self::zeit($z);
        if ($t === null) {
            return '–';
        }
        if ($sprache === 'de') {
            return $t->format('d.m.Y') . ($mitZeit ? ' · ' . $t->format('H:i') . ' Uhr' : '');
        }

        return $t->format('Y-m-d') . ($mitZeit ? ' · ' . $t->format('H:i') : '');
    }

    /** „16:37“ */
    public static function uhrzeit(mixed $z): string
    {
        $t = self::zeit($z);

        return $t === null ? '–' : $t->format('H:i');
    }

    /** „Heute, 16:37“ · „Gestern, 09:12“ · „18.12.2026, 14:02“ (§69) */
    public static function relativ(mixed $z, string $sprache = 'de'): string
    {
        $t = self::zeit($z);
        if ($t === null) {
            return '–';
        }
        $tag = self::tagGruppe($t, $sprache, false);

        return $tag . ', ' . $t->format('H:i');
    }

    /** Gruppenüberschrift der Zeitleiste (§26): „Heute“, „Gestern“, sonst „Freitag, 18. Dezember 2026“ (lang) oder „18.12.2026“ (kurz) */
    public static function tagGruppe(mixed $z, string $sprache = 'de', bool $lang = true): string
    {
        $t = self::zeit($z);
        if ($t === null) {
            return '–';
        }
        $heute = Time::today();
        if ($t->format('Y-m-d') === $heute->format('Y-m-d')) {
            return $sprache === 'de' ? 'Heute' : 'Today';
        }
        if ($t->format('Y-m-d') === $heute->subDays(1)->format('Y-m-d')) {
            return $sprache === 'de' ? 'Gestern' : 'Yesterday';
        }
        if (! $lang || $sprache !== 'de') {
            return self::datum($t, false, $sprache);
        }

        return self::TAGE[(int) $t->format('w')] . ', ' . (int) $t->format('j') . '. ' . self::MONATE[(int) $t->format('n') - 1] . ' ' . $t->format('Y');
    }

    /** Restdauer bis zu einem Zeitpunkt in Alltagssprache (UI-Auftrag Phase 5, §42): „noch 6 Tage“, „noch 5 Stunden“, „noch 20 Minuten“, „abgelaufen“ */
    public static function restdauer(mixed $bis, string $sprache = 'de'): string
    {
        $t = self::zeit($bis);
        if ($t === null) {
            return '–';
        }
        $s = $t->getTimestamp() - Time::now()->getTimestamp();
        if ($s <= 0) {
            return $sprache === 'de' ? 'abgelaufen' : 'expired';
        }
        if ($s < 3600) {
            $n = max(1, intdiv($s, 60));

            return $sprache === 'de' ? 'noch ' . self::anzahl($n, 'Minute', 'Minuten') : $n . ' min left';
        }
        if ($s < 86400) {
            $n = intdiv($s, 3600);

            return $sprache === 'de' ? 'noch ' . self::anzahl($n, 'Stunde', 'Stunden') : $n . ' h left';
        }
        $n = intdiv($s + 43200, 86400);

        return $sprache === 'de' ? 'noch ' . self::anzahl($n, 'Tag', 'Tage') : $n . ' days left';
    }

    /** „Dezember 2026“ */
    public static function monat(mixed $z, string $sprache = 'de'): string
    {
        $t = self::zeit($z);
        if ($t === null) {
            return '–';
        }

        return $sprache === 'de' ? self::MONATE[(int) $t->format('n') - 1] . ' ' . $t->format('Y') : $t->format('F Y');
    }

    public static function monatsname(int $monat): string
    {
        return self::MONATE[max(1, min(12, $monat)) - 1];
    }

    /** „1.234“ */
    public static function zahl(int|float $n, int $dezimal = 0): string
    {
        return number_format((float) $n, $dezimal, ',', '.');
    }

    /** „1 Datei“ / „1.234 Dateien“ – Einzahl und Mehrzahl ausgeschrieben (§3) */
    public static function anzahl(int $n, string $einzahl, string $mehrzahl): string
    {
        return self::zahl($n) . ' ' . ($n === 1 ? $einzahl : $mehrzahl);
    }

    /** „1.234,56 €“ aus Cent (Dezimal) */
    public static function euro(float|int $cent): string
    {
        return Kosten::euro((float) $cent);
    }

    /** „5,25 %“ */
    public static function prozent(float $wert, int $dezimal = 2): string
    {
        return self::zahl($wert, $dezimal) . ' %';
    }

    /** „318 KB“ · „1,2 MB“ (wie Dateien::groesse) */
    public static function bytes(int $b): string
    {
        return Dateien::groesse($b);
    }

    /** Text auf $max Zeichen kürzen, mit Auslassungspunkten */
    public static function kuerzen(string $s, int $max = 60): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? $s);

        return mb_strlen($s) <= $max ? $s : rtrim(mb_substr($s, 0, $max - 1)) . '…';
    }
}
