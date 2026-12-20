<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Farbanalyse des Arbeitsstands (Editor-Modernisierung, 20.12.2026, §24–§27): findet Farbangaben in CSS,
 * <style>-Bereichen, style-Attributen, SVG-Farbattributen und eindeutigen JavaScript-Zeichenketten, normalisiert
 * sie (HEX, rgb/rgba, hsl/hsla, Namen, transparent; Alpha getrennt) und ordnet CSS-Variablen zu (Definition,
 * indirekte Verwendung über var(), mehrdeutig bei mehreren Definitionen). Kein Regex über den ganzen Text:
 * CSS wird in Deklarationen zerlegt (Kommentare, Zeichenketten und url() ausgeblendet, Selektoren/Präambeln
 * übersprungen), damit #fff als ID-Selektor oder „white“ im Fließtext keine Farbe ist. Statische Analyse –
 * keine Aussage über im Browser berechnete Werte. Wird in Phase 4 für die gezielte Farbersetzung wiederverwendet.
 */
final class Farbanalyse
{
    private const NAMEN = [
        'aliceblue' => 'f0f8ff', 'antiquewhite' => 'faebd7', 'aqua' => '00ffff', 'aquamarine' => '7fffd4', 'azure' => 'f0ffff', 'beige' => 'f5f5dc',
        'bisque' => 'ffe4c4', 'black' => '000000', 'blanchedalmond' => 'ffebcd', 'blue' => '0000ff', 'blueviolet' => '8a2be2', 'brown' => 'a52a2a',
        'burlywood' => 'deb887', 'cadetblue' => '5f9ea0', 'chartreuse' => '7fff00', 'chocolate' => 'd2691e', 'coral' => 'ff7f50',
        'cornflowerblue' => '6495ed', 'cornsilk' => 'fff8dc', 'crimson' => 'dc143c', 'cyan' => '00ffff', 'darkblue' => '00008b',
        'darkcyan' => '008b8b', 'darkgoldenrod' => 'b8860b', 'darkgray' => 'a9a9a9', 'darkgreen' => '006400', 'darkgrey' => 'a9a9a9',
        'darkkhaki' => 'bdb76b', 'darkmagenta' => '8b008b', 'darkolivegreen' => '556b2f', 'darkorange' => 'ff8c00', 'darkorchid' => '9932cc',
        'darkred' => '8b0000', 'darksalmon' => 'e9967a', 'darkseagreen' => '8fbc8f', 'darkslateblue' => '483d8b', 'darkslategray' => '2f4f4f',
        'darkslategrey' => '2f4f4f', 'darkturquoise' => '00ced1', 'darkviolet' => '9400d3', 'deeppink' => 'ff1493', 'deepskyblue' => '00bfff',
        'dimgray' => '696969', 'dimgrey' => '696969', 'dodgerblue' => '1e90ff', 'firebrick' => 'b22222', 'floralwhite' => 'fffaf0',
        'forestgreen' => '228b22', 'fuchsia' => 'ff00ff', 'gainsboro' => 'dcdcdc', 'ghostwhite' => 'f8f8ff', 'gold' => 'ffd700',
        'goldenrod' => 'daa520', 'gray' => '808080', 'green' => '008000', 'greenyellow' => 'adff2f', 'grey' => '808080', 'honeydew' => 'f0fff0',
        'hotpink' => 'ff69b4', 'indianred' => 'cd5c5c', 'indigo' => '4b0082', 'ivory' => 'fffff0', 'khaki' => 'f0e68c', 'lavender' => 'e6e6fa',
        'lavenderblush' => 'fff0f5', 'lawngreen' => '7cfc00', 'lemonchiffon' => 'fffacd', 'lightblue' => 'add8e6', 'lightcoral' => 'f08080',
        'lightcyan' => 'e0ffff', 'lightgoldenrodyellow' => 'fafad2', 'lightgray' => 'd3d3d3', 'lightgreen' => '90ee90', 'lightgrey' => 'd3d3d3',
        'lightpink' => 'ffb6c1', 'lightsalmon' => 'ffa07a', 'lightseagreen' => '20b2aa', 'lightskyblue' => '87cefa', 'lightslategray' => '778899',
        'lightslategrey' => '778899', 'lightsteelblue' => 'b0c4de', 'lightyellow' => 'ffffe0', 'lime' => '00ff00', 'limegreen' => '32cd32',
        'linen' => 'faf0e6', 'magenta' => 'ff00ff', 'maroon' => '800000', 'mediumaquamarine' => '66cdaa', 'mediumblue' => '0000cd',
        'mediumorchid' => 'ba55d3', 'mediumpurple' => '9370db', 'mediumseagreen' => '3cb371', 'mediumslateblue' => '7b68ee',
        'mediumspringgreen' => '00fa9a', 'mediumturquoise' => '48d1cc', 'mediumvioletred' => 'c71585', 'midnightblue' => '191970',
        'mintcream' => 'f5fffa', 'mistyrose' => 'ffe4e1', 'moccasin' => 'ffe4b5', 'navajowhite' => 'ffdead', 'navy' => '000080',
        'oldlace' => 'fdf5e6', 'olive' => '808000', 'olivedrab' => '6b8e23', 'orange' => 'ffa500', 'orangered' => 'ff4500', 'orchid' => 'da70d6',
        'palegoldenrod' => 'eee8aa', 'palegreen' => '98fb98', 'paleturquoise' => 'afeeee', 'palevioletred' => 'db7093', 'papayawhip' => 'ffefd5',
        'peachpuff' => 'ffdab9', 'peru' => 'cd853f', 'pink' => 'ffc0cb', 'plum' => 'dda0dd', 'powderblue' => 'b0e0e6', 'purple' => '800080',
        'rebeccapurple' => '663399', 'red' => 'ff0000', 'rosybrown' => 'bc8f8f', 'royalblue' => '4169e1', 'saddlebrown' => '8b4513',
        'salmon' => 'fa8072', 'sandybrown' => 'f4a460', 'seagreen' => '2e8b57', 'seashell' => 'fff5ee', 'sienna' => 'a0522d', 'silver' => 'c0c0c0',
        'skyblue' => '87ceeb', 'slateblue' => '6a5acd', 'slategray' => '708090', 'slategrey' => '708090', 'snow' => 'fffafa',
        'springgreen' => '00ff7f', 'steelblue' => '4682b4', 'tan' => 'd2b48c', 'teal' => '008080', 'thistle' => 'd8bfd8', 'tomato' => 'ff6347',
        'turquoise' => '40e0d0', 'violet' => 'ee82ee', 'wheat' => 'f5deb3', 'white' => 'ffffff', 'whitesmoke' => 'f5f5f5', 'yellow' => 'ffff00',
        'yellowgreen' => '9acd32',
    ];
    /** Eigenschaften, in deren Werten auch Farbnamen (white, red …) als Farbe gelten */
    private const FARBEIGENSCHAFTEN = ['color', 'background', 'background-color', 'background-image', 'border', 'border-color', 'border-top', 'border-right', 'border-bottom', 'border-left',
        'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color', 'border-block', 'border-inline', 'border-block-color', 'border-inline-color', 'outline', 'outline-color',
        'fill', 'stroke', 'stop-color', 'flood-color', 'lighting-color', 'box-shadow', 'text-shadow', 'text-decoration', 'text-decoration-color', 'text-emphasis-color', 'caret-color', 'accent-color',
        'column-rule', 'column-rule-color', 'scrollbar-color', 'background-blend-mode', 'filter', 'drop-shadow', 'text-stroke', '-webkit-text-stroke', '-webkit-text-stroke-color', '-webkit-text-fill-color'];
    /** HTML/SVG-Attribute mit Farbwert */
    private const ATTRIBUTE = ['fill', 'stroke', 'stop-color', 'flood-color', 'lighting-color', 'color', 'bgcolor', 'bordercolor', 'text', 'link', 'vlink', 'alink'];
    public const MAX_FUNDSTELLEN = 300; // je Farbe in der Antwort; Gesamtzahl steht in anzahl/indirekt
    private const MODERN = '(?:oklch|oklab|lab|lch|hwb|color-mix|light-dark|color)';

    public function __construct(private Dateien $dateien)
    {
    }

    /** Farbangabe → [r, g, b, a] oder null (Port von farben.js parse) */
    public static function parse(string $roh): ?array
    {
        $s = trim($roh);
        if ($s === '') {
            return null;
        }
        if ($s[0] === '#') {
            $h = substr($s, 1);
            if (! preg_match('/^[0-9a-f]+$/i', $h) || ! in_array(strlen($h), [3, 4, 6, 8], true)) {
                return null;
            }
            if (strlen($h) <= 4) {
                $h = implode('', array_map(static fn ($c) => $c . $c, str_split($h)));
            }

            return ['r' => hexdec(substr($h, 0, 2)), 'g' => hexdec(substr($h, 2, 2)), 'b' => hexdec(substr($h, 4, 2)), 'a' => strlen($h) === 8 ? round(hexdec(substr($h, 6, 2)) / 255, 4) : 1.0];
        }
        if (preg_match('/^(rgba?|hsla?)\(\s*(.*?)\s*\)$/is', $s, $m)) {
            $f = strtolower($m[1]);
            $teile = array_values(array_filter(preg_split('~\s*[,/]\s*|\s+~', $m[2]) ?: [], static fn ($t) => $t !== ''));
            if (count($teile) < 3) {
                return null;
            }
            $a = 1.0;
            if (count($teile) >= 4) {
                $at = $teile[3];
                if (! is_numeric(rtrim($at, '%'))) {
                    return null;
                }
                $a = str_ends_with($at, '%') ? (float) $at / 100 : (float) $at;
            }
            $zahl = static fn (string $t): ?float => is_numeric(rtrim($t, '%')) ? (float) $t : null;
            if (str_starts_with($f, 'rgb')) {
                $kan = [];
                foreach (array_slice($teile, 0, 3) as $t) {
                    $z = $zahl($t);
                    if ($z === null) {
                        return null;
                    }
                    $kan[] = str_ends_with($t, '%') ? $z * 2.55 : $z;
                }

                return ['r' => (int) round(max(0, min(255, $kan[0]))), 'g' => (int) round(max(0, min(255, $kan[1]))), 'b' => (int) round(max(0, min(255, $kan[2]))), 'a' => round(max(0, min(1, $a)), 4)];
            }
            [$hh, $ss, $ll] = [$zahl($teile[0]), $zahl($teile[1]), $zahl($teile[2])];
            if ($hh === null || $ss === null || $ll === null) {
                return null;
            }
            $rgb = self::hslZuRgb(fmod(fmod($hh, 360) + 360, 360), max(0, min(1, $ss / 100)), max(0, min(1, $ll / 100)));

            return ['r' => $rgb[0], 'g' => $rgb[1], 'b' => $rgb[2], 'a' => round(max(0, min(1, $a)), 4)];
        }
        $n = strtolower($s);
        if ($n === 'transparent') {
            return ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 0.0];
        }
        if (isset(self::NAMEN[$n])) {
            return self::parse('#' . self::NAMEN[$n]);
        }

        return null;
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function hslZuRgb(float $h, float $s, float $l): array
    {
        $f = static function (float $n) use ($h, $s, $l): int {
            $k = fmod($n + $h / 30, 12);
            $a = $s * min($l, 1 - $l);

            return (int) round(255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1))));
        };

        return [$f(0), $f(8), $f(4)];
    }

    public static function hex(array $c): string
    {
        return sprintf('#%02X%02X%02X', $c['r'], $c['g'], $c['b']);
    }

    /** Schlüssel der normalisierten Farbe: HEX plus Alpha, wenn nicht deckend (Alpha wird nicht zusammengelegt) */
    public static function schluessel(array $c): string
    {
        return self::hex($c) . ($c['a'] < 1 ? '/' . rtrim(rtrim(number_format($c['a'], 2, '.', ''), '0'), '.') : '');
    }

    /**
     * Palette des Arbeitsstands. Rückgabe: farben[{schluessel, hex, alpha, r, g, b, anzahl, dateien, indirekt,
     * variablen[], gekuerzt, fundstellen[{pfad, zeile, spalte, laenge, roh, art direkt|variable|indirekt|js,
     * eigenschaft, variable, mehrdeutig, text, von}] (höchstens MAX_FUNDSTELLEN)}], untersucht, bytes, dauer_ms, uebersprungen, nichtUnterstuetzt,
     * unbekannteVariablen, variablen{name: [schluessel…]}
     */
    public function palette(bool $mitSystem = false): array
    {
        $start = hrtime(true);
        $suche = new Suche($this->dateien);
        $farben = $vars = $nutzung = $modern = $uebersprungen = [];
        $untersucht = $bytes = 0;
        foreach ($suche->textdateien($mitSystem) as $d) {
            $sprache = self::sprache($d['pfad']);
            if ($sprache === null) {
                continue;
            }
            if ($d['bytes'] > Dateien::MAX_TEXT_BYTES) {
                $uebersprungen[] = ['pfad' => $d['pfad'], 'grund' => 'größer als 2 MB'];
                continue;
            }
            if ((hrtime(true) - $start) / 1e9 > Suche::MAX_SEKUNDEN) {
                $uebersprungen[] = ['pfad' => $d['pfad'], 'grund' => 'Zeitgrenze erreicht'];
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
            $erg = self::scannen($inhalt, $sprache);
            $starts = self::zeilenStarts($inhalt);
            foreach ($erg['tokens'] as $t) {
                $f = self::fundstelle($d['pfad'], $inhalt, $starts, $t['von'], $t['laenge']) + ['byte' => $t['von'], 'roh' => $t['roh'], 'art' => $t['art'], 'eigenschaft' => $t['eigenschaft'], 'variable' => $t['variable'] ?? null, 'mehrdeutig' => false];
                $k = self::schluessel($t['farbe']);
                if (! isset($farben[$k])) {
                    $farben[$k] = ['schluessel' => $k, 'hex' => self::hex($t['farbe']), 'alpha' => $t['farbe']['a'] < 1 ? $t['farbe']['a'] : null, 'r' => $t['farbe']['r'], 'g' => $t['farbe']['g'], 'b' => $t['farbe']['b'], 'anzahl' => 0, 'dateien' => [], 'indirekt' => 0, 'variablen' => [], 'fundstellen' => []];
                }
                $farben[$k]['anzahl']++;
                $farben[$k]['dateien'][$d['pfad']] = true;
                $farben[$k]['fundstellen'][] = $f;
                if ($t['art'] === 'variable') {
                    $vars[$t['variable']][$k] = true;
                    $farben[$k]['variablen'][$t['variable']] = true;
                }
            }
            foreach ($erg['nutzung'] as $u) {
                $nutzung[] = $u + ['pfad' => $d['pfad'], 'inhalt' => &$inhalt, 'starts' => $starts];
                // Inhalt wird unten für die Fundstelle gebraucht; Referenz vermeidet Kopien großer Dateien
                $nutzung[count($nutzung) - 1]['inhalt'] = $inhalt;
            }
            foreach ($erg['modern'] as $mo) {
                if (count($modern) < 30) {
                    $modern[] = self::fundstelle($d['pfad'], $inhalt, $starts, $mo['von'], $mo['laenge']) + ['roh' => $mo['roh']];
                }
            }
        }
        // Indirekte Verwendungen über var(--name): eindeutig, wenn die Variable genau eine Farbe definiert
        $unbekannt = 0;
        foreach ($nutzung as $u) {
            $keys = array_keys($vars[$u['name']] ?? []);
            if ($keys === []) {
                $unbekannt++;
                continue;
            }
            $f = self::fundstelle($u['pfad'], $u['inhalt'], $u['starts'], $u['von'], $u['laenge']) + ['byte' => $u['von'], 'roh' => $u['roh'], 'art' => 'indirekt', 'eigenschaft' => $u['eigenschaft'], 'variable' => $u['name'], 'mehrdeutig' => count($keys) > 1];
            foreach ($keys as $k) {
                $farben[$k]['indirekt']++;
                $farben[$k]['fundstellen'][] = $f;
            }
        }
        foreach ($farben as &$f) {
            $f['dateien']   = count($f['dateien']);
            $f['variablen'] = array_keys($f['variablen']);
            usort($f['fundstellen'], static fn ($a, $b) => [$a['pfad'], $a['zeile'], $a['spalte']] <=> [$b['pfad'], $b['zeile'], $b['spalte']]);
            $f['gekuerzt'] = count($f['fundstellen']) > self::MAX_FUNDSTELLEN;
            if ($f['gekuerzt']) {
                $f['fundstellen'] = array_slice($f['fundstellen'], 0, self::MAX_FUNDSTELLEN);
            }
        }
        unset($f);
        $liste = array_values($farben);
        usort($liste, static fn ($a, $b) => [$b['anzahl'] + $b['indirekt'], $a['hex']] <=> [$a['anzahl'] + $a['indirekt'], $b['hex']]);

        return [
            'farben' => $liste, 'untersucht' => $untersucht, 'bytes' => $bytes, 'dauer_ms' => (int) round((hrtime(true) - $start) / 1e6),
            'uebersprungen' => $uebersprungen, 'nichtUnterstuetzt' => $modern, 'unbekannteVariablen' => $unbekannt,
            'variablen' => array_map(static fn ($v) => array_keys($v), $vars),
        ];
    }

    /**
     * Farb-Tokens, Variablennutzungen und nicht unterstützte Notationen eines Textes mit Byte-Positionen.
     * @return array{tokens: array, nutzung: array, modern: array}
     */
    public static function scannen(string $text, string $sprache): array
    {
        $erg = ['tokens' => [], 'nutzung' => [], 'modern' => []];
        if ($sprache === 'css') {
            self::cssScannen($text, 0, false, $erg);

            return $erg;
        }
        if ($sprache === 'js') {
            if (preg_match_all('/(["\'])(#[0-9a-fA-F]{3,8}|(?:rgba?|hsla?)\([^"\'()]*\))\1/', $text, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[2] as [$roh, $off]) {
                    $c = self::parse($roh);
                    if ($c !== null) {
                        $erg['tokens'][] = ['von' => $off, 'laenge' => strlen($roh), 'roh' => $roh, 'farbe' => $c, 'art' => 'js', 'eigenschaft' => 'Zeichenkette'];
                    }
                }
            }

            return $erg;
        }
        // HTML/SVG/XML: Kommentare ausblenden, <style> als CSS, dann Attribute in Tags
        $m = preg_replace_callback('/<!--.*?-->/s', static fn ($x) => str_repeat(' ', strlen($x[0])), $text) ?? $text;
        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style\s*>/is', $m, $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[1] as [$css, $off]) {
                self::cssScannen($css, $off, false, $erg);
                $m = substr_replace($m, str_repeat(' ', strlen($css)), $off, strlen($css));
            }
        }
        if (preg_match_all('/<[a-zA-Z][^<>]*>/', $m, $tags, PREG_OFFSET_CAPTURE)) {
            foreach ($tags[0] as [$tag, $toff]) {
                if (preg_match('/\bstyle\s*=\s*(["\'])(.*?)\1/is', $tag, $sm, PREG_OFFSET_CAPTURE)) {
                    $voff = $toff + $sm[2][1];
                    self::cssScannen($sm[2][0], $voff, true, $erg);
                }
                if (preg_match_all('/\b(' . implode('|', self::ATTRIBUTE) . ')\s*=\s*(["\'])(.*?)\2/i', $tag, $am, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                    foreach ($am as $a) {
                        $roh = trim($a[3][0]);
                        if ($roh === '' || preg_match('/^(none|currentcolor|inherit|url\(|var\()/i', $roh)) {
                            continue;
                        }
                        $c = self::parse($roh);
                        if ($c !== null) {
                            $erg['tokens'][] = ['von' => $toff + $a[3][1] + (strlen($a[3][0]) - strlen(ltrim($a[3][0]))), 'laenge' => strlen($roh), 'roh' => $roh, 'farbe' => $c, 'art' => 'direkt', 'eigenschaft' => strtolower($a[1][0]) . '='];
                        } elseif (preg_match('/^' . self::MODERN . '\(/i', $roh)) {
                            $erg['modern'][] = ['von' => $toff + $a[3][1], 'laenge' => strlen($roh), 'roh' => $roh];
                        }
                    }
                }
            }
        }

        return $erg;
    }

    /** Kommentare, Zeichenketteninhalte und unquotierte url()-Inhalte durch Leerzeichen ersetzen – Längen bleiben */
    private static function maskieren(string $css): string
    {
        $css = preg_replace_callback('~/\*.*?\*/~s', static fn ($m) => str_repeat(' ', strlen($m[0])), $css) ?? $css;
        $css = preg_replace_callback('~(["\'])(?:\\\\.|(?!\1).)*\1~s', static fn ($m) => $m[1] . str_repeat(' ', strlen($m[0]) - 2) . $m[1], $css) ?? $css;

        return preg_replace_callback('~url\(\s*([^)"\'\s]+)\s*\)~i', static fn ($m) => 'url(' . str_repeat(' ', strlen($m[0]) - 5) . ')', $css) ?? $css;
    }

    /** CSS in Deklarationen zerlegen; Präambeln (Selektoren, @-Regeln) überspringen; $alsBlock: Text ist schon Blockinhalt (style="…") */
    private static function cssScannen(string $css, int $basis, bool $alsBlock, array &$erg): void
    {
        $m = self::maskieren($css);
        $tiefe = $alsBlock ? 1 : 0;
        $segStart = 0;
        $n = strlen($m);
        for ($i = 0; $i < $n; $i++) {
            $c = $m[$i];
            if ($c === '{') {
                $tiefe++;
                $segStart = $i + 1;
            } elseif ($c === ';' || $c === '}') {
                if ($tiefe > 0) {
                    self::deklaration(substr($m, $segStart, $i - $segStart), $segStart + $basis, $erg);
                }
                if ($c === '}') {
                    $tiefe = max(0, $tiefe - 1);
                }
                $segStart = $i + 1;
            }
        }
        if ($tiefe > 0 && $segStart < $n) {
            self::deklaration(substr($m, $segStart), $segStart + $basis, $erg);
        }
    }

    /** Eine Deklaration „eigenschaft: wert“: Farb-Tokens im Wert, Variablendefinitionen, var()-Nutzungen */
    private static function deklaration(string $seg, int $segOff, array &$erg): void
    {
        $p = strpos($seg, ':');
        if ($p === false) {
            return;
        }
        $prop = strtolower(trim(substr($seg, 0, $p)));
        if ($prop === '' || ! preg_match('/^-{0,2}[a-z][\w-]*$/i', $prop)) {
            return;
        }
        $wert = substr($seg, $p + 1);
        $woff = $segOff + $p + 1;
        $istVar = str_starts_with($prop, '--');
        $tokens = self::farbTokens($wert, $woff, $prop, $erg['modern']);
        // Reine Farbvariable: der ganze Wert ist genau eine Farbe → Definition; sonst zusammengesetzter Wert (direkt)
        $rein = $istVar && count($tokens) === 1 && trim($wert) === $tokens[0]['roh'];
        foreach ($tokens as $t) {
            $t['art'] = $rein ? 'variable' : 'direkt';
            $t['eigenschaft'] = $prop;
            if ($rein) {
                $t['variable'] = $prop;
            }
            $erg['tokens'][] = $t;
        }
        if (preg_match_all('/var\(\s*(--[\w-]+)/i', $wert, $vm, PREG_OFFSET_CAPTURE)) {
            foreach ($vm[1] as [$name, $off]) {
                $erg['nutzung'][] = ['von' => $woff + $off, 'laenge' => strlen($name), 'roh' => $name, 'name' => $name, 'eigenschaft' => $prop];
            }
        }
    }

    /** Farbangaben in einem Deklarationswert (maskiert): HEX, rgb/hsl-Funktionen, Namen nur bei Farbeigenschaften */
    private static function farbTokens(string $wert, int $woff, string $prop, array &$modern): array
    {
        $erg = [];
        if (preg_match_all('/(?<![\w&])#([0-9a-fA-F]{3,8})(?![\w-])/', $wert, $hm, PREG_OFFSET_CAPTURE)) {
            foreach ($hm[0] as [$roh, $off]) {
                $c = self::parse($roh);
                if ($c !== null) {
                    $erg[] = ['von' => $woff + $off, 'laenge' => strlen($roh), 'roh' => $roh, 'farbe' => $c];
                }
            }
        }
        if (preg_match_all('/(?<![\w-])(rgba?|hsla?)\(\s*[^()]*?\s*\)/i', $wert, $fm, PREG_OFFSET_CAPTURE)) {
            foreach ($fm[0] as [$roh, $off]) {
                $c = self::parse($roh);
                if ($c !== null) {
                    $erg[] = ['von' => $woff + $off, 'laenge' => strlen($roh), 'roh' => $roh, 'farbe' => $c];
                }
            }
        }
        if (preg_match_all('/(?<![\w-])' . self::MODERN . '\([^()]*(?:\([^()]*\)[^()]*)*\)/i', $wert, $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[0] as [$roh, $off]) {
                $modern[] = ['von' => $woff + $off, 'laenge' => strlen($roh), 'roh' => $roh];
            }
        }
        $namenErlaubt = str_starts_with($prop, '--') || in_array($prop, self::FARBEIGENSCHAFTEN, true) || str_starts_with($prop, 'border') || str_starts_with($prop, 'outline');
        if ($namenErlaubt && preg_match_all('/(?<![\w#.-])([a-zA-Z]{3,20})(?![\w(-])/', $wert, $nm, PREG_OFFSET_CAPTURE)) {
            foreach ($nm[1] as [$roh, $off]) {
                $n = strtolower($roh);
                if ($n !== 'transparent' && ! isset(self::NAMEN[$n])) {
                    continue;
                }
                $erg[] = ['von' => $woff + $off, 'laenge' => strlen($roh), 'roh' => $roh, 'farbe' => self::parse($n)];
            }
        }
        usort($erg, static fn ($a, $b) => $a['von'] <=> $b['von']);

        return $erg;
    }

    /** Sprache einer Datei für scannen(); null, wenn die Farbanalyse sie nicht betrachtet */
    public static function sprache(string $pfad): ?string
    {
        $e = Dateien::endung($pfad);

        return match (true) {
            $e === 'css'                  => 'css',
            $e === 'html' || $e === 'htm' => 'html',
            $e === 'svg' || $e === 'xml'  => 'svg',
            $e === 'js' || $e === 'mjs'   => 'js',
            default                       => null,
        };
    }

    /**
     * Neue Schreibweise für eine Fundstelle (§31.3): Notation der bisherigen Angabe beibehalten – Kurz-/Lang-HEX,
     * Groß-/Kleinschreibung, rgb()/hsl() mit Komma- oder Leerzeichen-Syntax –, vorhandene Deckkraft erhalten,
     * sofern die neue Farbe nicht selbst eine Deckkraft < 1 mitbringt. Farbnamen werden zu HEX.
     */
    public static function neuerWert(string $roh, array $neu): string
    {
        $alt     = self::parse($roh) ?? ['a' => 1.0];
        $alpha   = $neu['a'] < 1 ? $neu['a'] : $alt['a'];
        $hexLang = sprintf('%02x%02x%02x', $neu['r'], $neu['g'], $neu['b']);
        if ($roh[0] === '#') {
            $gross = strtoupper(substr($roh, 1)) === substr($roh, 1) && preg_match('/[A-F]/', $roh);
            $kurz  = $hexLang[0] === $hexLang[1] && $hexLang[2] === $hexLang[3] && $hexLang[4] === $hexLang[5];
            $aHex  = $alpha < 1 ? sprintf('%02x', (int) round($alpha * 255)) : '';
            if ($aHex !== '' && $aHex[0] !== $aHex[1]) {
                $kurz = false;
            }
            $kurz = $kurz && strlen($roh) <= 5; // nur kurz schreiben, wenn es bisher kurz war
            $h    = $kurz ? $hexLang[0] . $hexLang[2] . $hexLang[4] . ($aHex !== '' ? $aHex[0] : '') : $hexLang . $aHex;

            return '#' . ($gross ? strtoupper($h) : $h);
        }
        if (preg_match('/^(rgba?|hsla?)\((.*)\)$/is', $roh, $m)) {
            $f       = strtolower($m[1]);
            $komma   = str_contains($m[2], ',');
            $aText   = $alpha < 1 ? rtrim(rtrim(number_format($alpha, 3, '.', ''), '0'), '.') : null;
            if (str_starts_with($f, 'rgb')) {
                $kan = [$neu['r'], $neu['g'], $neu['b']];
            } else {
                $kan = self::rgbZuHsl($neu['r'], $neu['g'], $neu['b']);
                $kan = [$kan[0], $kan[1] . '%', $kan[2] . '%'];
            }
            $fn = substr($f, 0, 3);
            if ($komma) {
                return $fn . ($aText !== null ? 'a' : '') . '(' . implode(', ', $kan) . ($aText !== null ? ', ' . $aText : '') . ')';
            }

            return $fn . '(' . implode(' ', $kan) . ($aText !== null ? ' / ' . $aText : '') . ')';
        }
        // Farbname oder transparent → HEX (mit Alpha-Kanal, wenn nötig)
        return '#' . $hexLang . ($alpha < 1 ? sprintf('%02x', (int) round($alpha * 255)) : '');
    }

    /** @return array{0: int, 1: int, 2: int} h (0–359), s (0–100), l (0–100) */
    public static function rgbZuHsl(int $r, int $g, int $b): array
    {
        $r /= 255;
        $g /= 255;
        $b /= 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l   = ($max + $min) / 2;
        if ($max === $min) {
            return [0, 0, (int) round($l * 100)];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r      => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g      => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [(int) round($h * 60) % 360, (int) round($s * 100), (int) round($l * 100)];
    }

    /**
     * Fundstellen in einem Dateiinhalt ersetzen. $stellen: [{byte, roh}] – jede muss exakt einem aktuell erkannten
     * Token (direkt/variable/js) entsprechen, sonst Fehler (Datei hat sich geändert oder Stelle ist unsicher).
     * @return array{inhalt: string, anzahl: int, fehler: ?string}
     */
    public static function ersetzen(string $inhalt, string $sprache, array $stellen, array $neu): array
    {
        $tokens = [];
        foreach (self::scannen($inhalt, $sprache)['tokens'] as $t) {
            $tokens[$t['von']] = $t;
        }
        $liste = [];
        foreach ($stellen as $st) {
            $byte = (int) ($st['byte'] ?? -1);
            $t    = $tokens[$byte] ?? null;
            if ($t === null || $t['roh'] !== (string) ($st['roh'] ?? '')) {
                return ['inhalt' => $inhalt, 'anzahl' => 0, 'fehler' => 'Fundstelle bei Byte ' . $byte . ' stimmt nicht mehr mit der Datei überein.'];
            }
            $liste[$byte] = $t;
        }
        krsort($liste); // von hinten nach vorn, damit Positionen gültig bleiben
        foreach ($liste as $byte => $t) {
            $inhalt = substr($inhalt, 0, $byte) . self::neuerWert($t['roh'], $neu) . substr($inhalt, $byte + $t['laenge']);
        }

        return ['inhalt' => $inhalt, 'anzahl' => count($liste), 'fehler' => null];
    }

    /** @return int[] Byte-Offsets der Zeilenanfänge */
    public static function zeilenStarts(string $text): array
    {
        $starts = [0];
        $p = 0;
        while (($p = strpos($text, "\n", $p)) !== false) {
            $starts[] = ++$p;
        }

        return $starts;
    }

    /** Byte-Position → Zeile (1-basiert), Zeichen-Spalte (0-basiert), Länge in Zeichen, Ausschnitt */
    public static function fundstelle(string $pfad, string $text, array $starts, int $von, int $laenge): array
    {
        $lo = 0;
        $hi = count($starts) - 1;
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);
            if ($starts[$mid] <= $von) {
                $lo = $mid;
            } else {
                $hi = $mid - 1;
            }
        }
        $zs = $starts[$lo];
        $ze = $starts[$lo + 1] ?? strlen($text) + 1;
        $zeile = rtrim(substr($text, $zs, $ze - $zs - 1), "\r");

        return Suche::treffer($pfad, $lo + 1, $zeile, $von - $zs, $laenge);
    }
}
