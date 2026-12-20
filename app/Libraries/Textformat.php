<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Sichere Darstellung von KI-Antworten (Stefan, 20.12.2026): erst alles maskieren, dann nur ein kleiner
 * Markdown-Ausschnitt – Absätze, Aufzählungen, Überschriften als fette Zeile, **fett**, `Code`.
 * HTML, Skripte oder SSI-Anweisungen aus der Antwort bleiben reiner Text. Datenbankinhalt bleibt unverändert.
 */
final class Textformat
{
    public static function kiAntwort(string $text): string
    {
        $text = str_replace("\r\n", "\n", trim($text));
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text; // Leerzeilenstapel zusammenziehen
        $html = '';
        foreach (preg_split("/\n\s*\n/", $text) ?: [] as $block) {
            $zeilen = explode("\n", trim($block));
            if ($zeilen === ['']) {
                continue;
            }
            if (count($zeilen) > 1 && preg_match('/^#{1,6}\s+(.+)$/', $zeilen[0], $m)) { // Überschrift direkt über dem Text
                $html .= '<p><strong>' . self::inline($m[1]) . '</strong></p>';
                array_shift($zeilen);
            }
            $istListe = true;
            foreach ($zeilen as $z) {
                if (! preg_match('/^\s*(?:[-*•]|\d+[.)])\s+/', $z)) { $istListe = false; break; }
            }
            if ($istListe) {
                $nummeriert = (bool) preg_match('/^\s*\d+[.)]\s+/', $zeilen[0]);
                $html .= $nummeriert ? '<ol>' : '<ul>';
                foreach ($zeilen as $z) {
                    $html .= '<li>' . self::inline(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s+/', '', $z) ?? $z) . '</li>';
                }
                $html .= $nummeriert ? '</ol>' : '</ul>';
                continue;
            }
            if (count($zeilen) === 1 && preg_match('/^#{1,6}\s+(.+)$/', $zeilen[0], $m)) {
                $html .= '<p><strong>' . self::inline($m[1]) . '</strong></p>';
                continue;
            }
            $html .= '<p>' . implode('<br>', array_map([self::class, 'inline'], $zeilen)) . '</p>';
        }

        return $html;
    }

    /** Eine Zeile: maskieren, dann `Code` und **fett** */
    private static function inline(string $z): string
    {
        $z = esc(trim($z));
        $z = preg_replace('/`([^`\n]+)`/', '<code>$1</code>', $z) ?? $z;
        $z = preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $z) ?? $z;

        return $z;
    }
}
