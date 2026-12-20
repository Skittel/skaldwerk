<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Gemeinsame Seitenteile (Kopf, Fuß) per SSI-Markierung einbinden (Stefan, 20.12.2026).
 *
 * In einer HTML-Datei steht   <!--#include virtual="/teile/kopf.html" -->   oder   <!--#include file="teile/kopf.html" -->.
 * Skaldwerk setzt das beim Ausliefern der Vorschau und beim Paket für die Besucherversion zusammen; die Quelldateien im
 * Arbeitsstand bleiben unverändert, der Ordner teile/ wird nicht veröffentlicht. „virtual“ zählt von der Wurzel, „file“
 * vom Ordner der einbindenden Seite – und zur Sicherheit noch einmal von der Wurzel, wenn dort nichts liegt.
 */
final class Einbinden
{
    public const ORDNER = 'teile';

    private const MUSTER    = '#<!--\s*\#include\s+(file|virtual)\s*=\s*"([^"\n]{1,200})"\s*-->#i';
    private const MAX_TIEFE = 5;

    /**
     * @param callable(string): ?string $lesen liefert den Inhalt einer Datei (Pfad relativ zur Wurzel, ohne führenden /) oder null
     */
    public static function aufloesen(string $html, string $pfad, callable $lesen, int $tiefe = 0): string
    {
        if ($tiefe > self::MAX_TIEFE || ! self::hatMarkierung($html)) {
            return $html;
        }
        $ordner = str_contains($pfad, '/') ? substr($pfad, 0, (int) strrpos($pfad, '/')) : '';

        return (string) preg_replace_callback(self::MUSTER, static function (array $m) use ($ordner, $lesen, $tiefe): string {
            $kandidaten = strtolower($m[1]) === 'virtual' || str_starts_with($m[2], '/')
                ? [self::zielPfad($m[2], '')]
                : [self::zielPfad($m[2], $ordner), self::zielPfad($m[2], '')];
            foreach (array_unique(array_filter($kandidaten)) as $ziel) {
                $inhalt = $lesen($ziel);
                if ($inhalt !== null) {
                    return self::aufloesen($inhalt, $ziel, $lesen, $tiefe + 1);
                }
            }

            return '<!-- Skaldwerk: Teil „' . htmlspecialchars($m[2], ENT_QUOTES) . '“ nicht gefunden -->';
        }, $html);
    }

    public static function hatMarkierung(string $html): bool
    {
        return str_contains($html, '#include');
    }

    /** Pfad der Angabe relativ zu $ordner, normalisiert; null, wenn er die Wurzel verlässt */
    public static function zielPfad(string $angabe, string $ordner): ?string
    {
        $angabe = str_replace('\\', '/', trim($angabe));
        $voll   = str_starts_with($angabe, '/') ? substr($angabe, 1) : ($ordner === '' ? $angabe : $ordner . '/' . $angabe);
        $stapel = [];
        foreach (explode('/', $voll) as $t) {
            if ($t === '' || $t === '.') {
                continue;
            }
            if ($t === '..') {
                if ($stapel === []) {
                    return null;
                }
                array_pop($stapel);
                continue;
            }
            $stapel[] = $t;
        }

        return $stapel === [] ? null : implode('/', $stapel);
    }

    /** Dateien unter teile/ gehören nicht in die Besucherversion */
    public static function istTeil(string $rel): bool
    {
        return str_starts_with($rel, self::ORDNER . '/');
    }

    public static function istHtml(string $rel): bool
    {
        return in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), ['html', 'htm'], true);
    }
}
