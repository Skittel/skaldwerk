<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * KI-Inspektor (UI-Auftrag Phase 3, 20.12.2026, §21–§22): ordnet ein in der Vorschau ausgewähltes Element dem
 * Quellcode zu – Seitendatei oder eingebundene Datei (SSI) mit Zeile, passende CSS-Regeln, Verbreitung der Klassen
 * über die Seiten der Website. Es werden nur eindeutige Fundstellen gemeldet (genau ein Treffer); sonst null.
 * Alle Angaben stammen aus dem Arbeitsstand, nichts wird geschrieben.
 */
final class Inspektor
{
    private const MAX_DATEI   = 1_048_576; // Dateien über 1 MB werden nicht durchsucht
    private const MAX_CSS     = 30;
    private const MAX_TREFFER = 20;

    public function __construct(private Dateien $dateien, private string $wurzel)
    {
    }

    /**
     * @param array{tag: string, id?: string, classes?: string[], text?: string} $element
     * @return array{seite: string, quelle: ?array{datei: string, zeile: int, include: bool}, css: array<int, array{datei: string, zeile: int, selektor: string}>, klassen: array<string, int>, seiten: int}
     */
    public function analyse(string $seite, array $element): array
    {
        $kandidaten = [$seite];
        $inhalt     = $this->lesen($seite);
        if ($inhalt !== null) {
            foreach ($this->includes($inhalt, $seite) as $inc) {
                $kandidaten[] = $inc;
            }
        }
        $quelle = $this->quelle($kandidaten, $seite, $element);
        $html   = array_values(array_filter($this->dateienMitEndung(['html', 'htm']), static fn ($p) => ! Einbinden::istTeil($p)));

        return [
            'seite'   => $seite,
            'quelle'  => $quelle,
            'css'     => $this->css($seite, $element),
            'klassen' => $this->klassenVerbreitung($html, (array) ($element['classes'] ?? [])),
            'seiten'  => count($html),
        ];
    }

    /** Nur die Fundstelle (Seitendatei oder Include, Zeile) – für den Reiter „Direkt“ des Visuellen Editors (22.12.2026) */
    public function fundstelle(string $seite, array $element): ?array
    {
        $kandidaten = [$seite];
        $inhalt     = $this->lesen($seite);
        if ($inhalt !== null) {
            foreach ($this->includes($inhalt, $seite) as $inc) {
                $kandidaten[] = $inc;
            }
        }

        return $this->quelle($kandidaten, $seite, $element);
    }

    /** Eindeutige Fundstelle des Elements: id, sonst Textauszug, sonst Klassenkombination – genau ein Treffer in genau einer Datei */
    private function quelle(array $kandidaten, string $seite, array $element): ?array
    {
        $muster = [];
        $id     = (string) ($element['id'] ?? '');
        if ($id !== '' && preg_match('/^[\w-]+$/', $id)) {
            $muster[] = '/\bid\s*=\s*["\']' . preg_quote($id, '/') . '["\']/u';
        }
        foreach (['href', 'src'] as $attr) {
            $wert = (string) ($element[$attr] ?? '');
            if ($wert !== '' && mb_strlen($wert) <= 500 && ! str_contains($wert, '"')) {
                $muster[] = '/<' . preg_quote((string) $element['tag'], '/') . '\b[^>]*\b' . $attr . '\s*=\s*["\']' . preg_quote($wert, '/') . '["\']/iu';
            }
        }
        $text = trim((string) ($element['text'] ?? ''));
        $textMuster = null;
        if (mb_strlen($text) >= 12) {
            $textMuster = mb_substr($text, 0, 60);
        }
        $klassen = array_values(array_filter((array) ($element['classes'] ?? []), static fn ($k) => is_string($k) && preg_match('/^[\w-]{1,80}$/', $k)));
        if ($klassen !== []) {
            $muster[] = '/<' . preg_quote((string) $element['tag'], '/') . '\b[^>]*\bclass\s*=\s*["\'](?=[^"\']*\b' . implode('\b)(?=[^"\']*\b', array_map(static fn ($k) => preg_quote($k, '/'), $klassen)) . '\b)[^"\']*["\']/iu';
        }
        foreach ([$muster, $textMuster] as $stufe) {
            if ($stufe === null || $stufe === []) {
                continue;
            }
            $treffer = [];
            foreach ($kandidaten as $datei) {
                $inhalt = $this->lesen($datei);
                if ($inhalt === null) {
                    continue;
                }
                if (is_string($stufe)) {
                    foreach ($this->textTreffer($inhalt, $stufe) as $zeile) {
                        $treffer[] = [$datei, $zeile, $this->zeileHatTag($inhalt, $zeile, (string) $element['tag'])];
                    }
                } else {
                    foreach ($stufe as $re) {
                        if (preg_match_all($re, $inhalt, $m, PREG_OFFSET_CAPTURE) > 0) {
                            foreach ($m[0] as $t) {
                                $treffer[] = [$datei, substr_count(substr($inhalt, 0, $t[1]), "\n") + 1];
                            }
                        }
                    }
                }
                if (count($treffer) > 1) {
                    break;
                }
            }
            if (is_string($stufe) && count($treffer) > 1) {
                // Mehrere Textstellen: zählt nur, was in derselben Zeile das öffnende Tag trägt
                $mitTag = array_values(array_filter($treffer, static fn ($t) => $t[2] ?? false));
                if (count($mitTag) === 1) {
                    $treffer = $mitTag;
                }
            }
            $treffer = array_values(array_unique(array_map(static fn ($t) => $t[0] . ':' . $t[1], $treffer)));
            if (count($treffer) === 1) {
                [$datei, $zeile] = explode(':', $treffer[0]);

                $include = $datei !== $seite;

                return ['datei' => $datei, 'zeile' => (int) $zeile, 'include' => $include, 'seiten' => $include ? $this->einbindendeSeiten($datei) : 1];
            }
            if (count($treffer) > 1 && is_array($stufe)) {
                // Mehrdeutig über id/Klassen: der Textauszug darf noch entscheiden
                continue;
            }
        }

        return null;
    }

    private function zeileHatTag(string $inhalt, int $zeile, string $tag): bool
    {
        $zeilen = explode("\n", $inhalt);
        $z = $zeilen[$zeile - 1] ?? '';

        return $tag !== '' && preg_match('/<' . preg_quote($tag, '/') . '\b/i', $z) === 1;
    }

    /** Wie viele Seiten (ohne teile/) eine eingebundene Datei per SSI nutzen */
    private function einbindendeSeiten(string $include): int
    {
        $n = 0;
        foreach ($this->dateienMitEndung(['html', 'htm']) as $datei) {
            if (Einbinden::istTeil($datei)) {
                continue;
            }
            $inhalt = $this->lesen($datei);
            if ($inhalt !== null && in_array($include, $this->includes($inhalt, $datei), true)) {
                $n++;
            }
        }

        return $n;
    }

    /** Zeilen, in denen der Textauszug (Leerraum und Entities normalisiert) vorkommt */
    private function textTreffer(string $inhalt, string $text): array
    {
        $norm  = static fn (string $s): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        $such  = $norm($text);
        if ($such === '') {
            return [];
        }
        // <head> (Titel, Meta) ausblenden, Zeilenzahl erhalten; dann Zeilen zu einem Text ohne Tags zusammenführen
        $inhalt = (string) preg_replace_callback('#<head\b.*?</head>#is', static fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $inhalt);
        $zeilen = explode("\n", $inhalt);
        $ganz   = '';
        $karte  = [];
        foreach ($zeilen as $i => $z) {
            $ohne = $norm((string) preg_replace('/<[^>]*>/', ' ', $z));
            if ($ohne === '') {
                continue;
            }
            $karte[] = [mb_strlen($ganz), $i + 1];
            $ganz   .= $ohne . ' ';
        }
        $erg = [];
        $pos = 0;
        while (($p = mb_strpos($ganz, $such, $pos)) !== false) {
            $zeile = 1;
            foreach ($karte as [$start, $nr]) {
                if ($start <= $p) {
                    $zeile = $nr;
                } else {
                    break;
                }
            }
            $erg[] = $zeile;
            $pos   = $p + 1;
            if (count($erg) > 3) {
                break;
            }
        }

        return $erg;
    }

    /** CSS-Regeln zu Klassen und id des Elements: alle .css-Dateien plus <style> der Seite */
    private function css(string $seite, array $element): array
    {
        $selektoren = [];
        $id = (string) ($element['id'] ?? '');
        if ($id !== '' && preg_match('/^[\w-]+$/', $id)) {
            $selektoren[] = '#' . preg_quote($id, '/');
        }
        foreach ((array) ($element['classes'] ?? []) as $k) {
            if (is_string($k) && preg_match('/^[\w-]{1,80}$/', $k)) {
                $selektoren[] = '\.' . preg_quote($k, '/');
            }
        }
        if ($selektoren === []) {
            return [];
        }
        $re      = '/(?<![\w-])(?:' . implode('|', $selektoren) . ')(?![\w-])/u';
        $quellen = [];
        foreach (array_slice($this->dateienMitEndung(['css']), 0, self::MAX_CSS) as $datei) {
            $inhalt = $this->lesen($datei);
            if ($inhalt !== null) {
                $quellen[] = [$datei, $inhalt, 0];
            }
        }
        $seiteInhalt = $this->lesen($seite);
        if ($seiteInhalt !== null && preg_match_all('/<style\b[^>]*>(.*?)<\/style>/isu', $seiteInhalt, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as $t) {
                $quellen[] = [$seite, $t[0], substr_count(substr($seiteInhalt, 0, $t[1]), "\n")];
            }
        }
        $erg = [];
        foreach ($quellen as [$datei, $inhalt, $versatz]) {
            // Regeln grob zerlegen: Selektor bis zur öffnenden Klammer
            if (! preg_match_all('/([^{}]+)\{/u', $inhalt, $r, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($r[1] as $sel) {
                $s = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('#/\*.*?\*/#s', '', $sel[0])));
                if ($s === '' || str_starts_with($s, '@') || ! preg_match($re, $s)) {
                    continue;
                }
                $erg[] = ['datei' => $datei, 'zeile' => $versatz + substr_count(substr($inhalt, 0, $sel[1]), "\n") + 1 + substr_count(ltrim($sel[0]) === $sel[0] ? '' : substr($sel[0], 0, strlen($sel[0]) - strlen(ltrim($sel[0]))), "\n"), 'selektor' => mb_substr($s, 0, 120)];
                if (count($erg) >= self::MAX_TREFFER) {
                    return $erg;
                }
            }
        }

        return $erg;
    }

    /** Auf wie vielen HTML-Seiten jede Klasse vorkommt (für „gleichartige der Website“, §22) */
    private function klassenVerbreitung(array $html, array $klassen): array
    {
        $erg = [];
        foreach (array_slice($klassen, 0, 10) as $k) {
            if (! is_string($k) || ! preg_match('/^[\w-]{1,80}$/', $k)) {
                continue;
            }
            $re = '/\bclass\s*=\s*["\'][^"\']*\b' . preg_quote($k, '/') . '\b[^"\']*["\']/u';
            $n  = 0;
            foreach ($html as $datei) {
                $inhalt = $this->lesen($datei);
                if ($inhalt !== null && preg_match($re, $inhalt)) {
                    $n++;
                }
            }
            $erg[$k] = $n;
        }

        return $erg;
    }

    /** SSI-Includes einer Seite (eine Ebene, höchstens 20) */
    private function includes(string $inhalt, string $seite): array
    {
        $erg = [];
        if (preg_match_all('#<!--\s*\#include\s+(?:file|virtual)\s*=\s*"([^"\n]{1,200})"\s*-->#i', $inhalt, $m)) {
            $ordner = str_contains($seite, '/') ? substr($seite, 0, strrpos($seite, '/')) : '';
            foreach (array_slice($m[1], 0, 20) as $angabe) {
                $ziel = Einbinden::zielPfad($angabe, $ordner);
                if ($ziel !== null && ! in_array($ziel, $erg, true) && is_file($this->dateien->voll($ziel))) {
                    $erg[] = $ziel;
                }
            }
        }

        return $erg;
    }

    private function lesen(string $rel): ?string
    {
        $voll = $this->dateien->voll($rel);
        if (! is_file($voll) || filesize($voll) > self::MAX_DATEI) {
            return null;
        }
        $s = file_get_contents($voll);

        return $s === false ? null : str_replace("\r\n", "\n", $s);
    }

    /** @return string[] relative Pfade, ohne Systemdateien */
    private function dateienMitEndung(array $endungen): array
    {
        $erg = [];
        if (! is_dir($this->wurzel)) {
            return $erg;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->wurzel, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if (! $f->isFile() || ! in_array(strtolower($f->getExtension()), $endungen, true)) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($this->wurzel))), '/');
            if (str_starts_with($rel, '.') || str_contains($rel, '/.')) {
                continue;
            }
            $erg[] = $rel;
            if (count($erg) >= 500) {
                break;
            }
        }
        sort($erg);

        return $erg;
    }
}
