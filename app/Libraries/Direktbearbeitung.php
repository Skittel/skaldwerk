<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Visueller Editor, Reiter „Direkt“ (Phase B, 22.12.2026): ändert ein in der Vorschau gewähltes Element unmittelbar
 * im Quellcode – Text, Verlinkung, Bild, HTML-Tag und Gestaltung (Inline-Stil, nur dieses Element).
 *
 * Arbeitet rein textuell: die Fundstelle (Datei, Zeile) liefert der Inspektor, hier wird das Element an dieser Stelle
 * abgegrenzt (öffnendes Tag, Inhalt, schließendes Tag) und nur dieser Ausschnitt ersetzt. Alles andere in der Datei
 * bleibt byteidentisch – Einrückung, Kommentare, SSI-Includes. Es wird nichts geschrieben; der Aufrufer speichert.
 */
final class Direktbearbeitung
{
    /** Tags, zwischen denen gewechselt werden darf (Text-Elemente) */
    public const TAGS_WECHSEL = ['h1' => 'Überschrift 1', 'h2' => 'Überschrift 2', 'h3' => 'Überschrift 3', 'h4' => 'Überschrift 4', 'h5' => 'Überschrift 5', 'h6' => 'Überschrift 6', 'p' => 'Absatz', 'div' => 'Bereich', 'span' => 'Textstück', 'strong' => 'Fett', 'em' => 'Kursiv', 'small' => 'Klein', 'blockquote' => 'Zitat'];

    /** Inline-Stil-Eigenschaften, die der Reiter kennt, mit erlaubtem Wertemuster */
    public const STIL = [
        'color'            => '/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%\/]{5,40}\)|hsla?\([\d\s.,%\/deg]{5,40}\)|[a-z]{3,30}|inherit|transparent)$/i',
        'background-color' => '/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%\/]{5,40}\)|hsla?\([\d\s.,%\/deg]{5,40}\)|[a-z]{3,30}|inherit|transparent)$/i',
        'font-size'        => '/^\d{1,3}(\.\d{1,2})?(px|rem|em|%|pt)$/',
        'font-family'      => '/^[\p{L}\d\s,\'"-]{1,120}$/u',
        'font-weight'      => '/^(normal|bold|[1-9]00)$/',
        'text-align'       => '/^(left|center|right|justify)$/',
        'width'            => '/^(\d{1,4}(\.\d{1,2})?(px|%|rem|em|vw)|auto)$/',   // Bilder
        'border-radius'    => '/^\d{1,3}(\.\d{1,2})?(px|%|rem|em)$/',             // Bilder, Schaltflächen
        'padding'          => '/^((\d{1,3}(\.\d{1,2})?(px|rem|em|%)|0)\s*){1,4}$/', // Bereiche
    ];

    private const VOID    = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
    private const MAX_TEXT = 100_000;

    /**
     * Element in der Datei abgrenzen. Rückgabe: [start, innenStart, innenEnde, ende] (Byte-Offsets) oder null,
     * wenn an der Fundstelle kein passendes Element eindeutig abzugrenzen ist.
     *
     * @param array{tag: string, id?: string, classes?: string[], text?: string} $element
     */
    public static function abgrenzen(string $src, int $zeile, array $element): ?array
    {
        $tag = strtolower((string) ($element['tag'] ?? ''));
        if ($tag === '' || $zeile < 1 || ! preg_match('/^[a-z][a-z0-9-]{0,30}$/', $tag)) {
            return null;
        }
        $zeilen = explode("\n", $src);
        if ($zeile > count($zeilen)) {
            return null;
        }
        $zeilenStart = 0;
        for ($i = 0; $i < $zeile - 1; $i++) {
            $zeilenStart += strlen($zeilen[$i]) + 1;
        }
        $zeilenEnde = $zeilenStart + strlen($zeilen[$zeile - 1]);
        if (! preg_match_all('/<' . preg_quote($tag, '/') . '(?=[\s>\/])/i', $src, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $kommentare = self::kommentare($src);
        $klassen    = array_values(array_filter((array) ($element['classes'] ?? []), 'is_string'));
        $id         = (string) ($element['id'] ?? '');
        $text       = self::norm((string) ($element['text'] ?? ''));
        $textProbe  = mb_strlen($text) >= 12 ? mb_substr($text, 0, 60) : '';
        $treffer    = null;
        foreach ($m[0] as [$ignoriert, $pos]) {
            if (self::inKommentar($kommentare, $pos)) {
                continue;
            }
            $s = self::spanne($src, $pos, $tag, $kommentare);
            if ($s === null) {
                continue;
            }
            $startetHier = $pos >= $zeilenStart && $pos <= $zeilenEnde;
            $enthaelt    = $pos < $zeilenStart && $s[3] >= $zeilenStart;
            if (! $startetHier && ! $enthaelt) {
                continue;
            }
            $oeffnend = substr($src, $s[0], $s[1] - $s[0]);
            if ($id !== '' && self::attribut($oeffnend, 'id') !== $id) {
                continue;
            }
            if ($klassen !== []) {
                $da = preg_split('/\s+/', trim((string) self::attribut($oeffnend, 'class')), -1, PREG_SPLIT_NO_EMPTY);
                if (array_diff($klassen, $da) !== []) {
                    continue;
                }
            }
            if ($textProbe !== '' && ! in_array($tag, self::VOID, true)) {
                $innen = self::norm(strip_tags(substr($src, $s[1], $s[2] - $s[1])));
                if (! str_contains($innen, $textProbe)) {
                    continue;
                }
            }
            // innerstes passendes Element gewinnt (bei verschachtelten gleichen Tags)
            if ($treffer === null || $s[0] > $treffer[0]) {
                $treffer = $s;
            }
        }

        return $treffer;
    }

    /**
     * Ist-Werte des Elements für den Reiter „Direkt“.
     *
     * @return array{tag: string, einfach: bool, innen: string, text: string, href: string, target: string, src: string, alt: string, stil: array<string,string>, wechselbar: bool}|null
     */
    public static function lesen(string $src, int $zeile, array $element): ?array
    {
        $s = self::abgrenzen($src, $zeile, $element);
        if ($s === null) {
            return null;
        }
        $oeffnend = substr($src, $s[0], $s[1] - $s[0]);
        $innen    = substr($src, $s[1], $s[2] - $s[1]);
        $tag      = strtolower((string) $element['tag']);
        $einfach  = ! preg_match('/<(?!br\b)[a-z!\/]/i', $innen);
        $stil     = [];
        foreach (self::stilLesen((string) self::attribut($oeffnend, 'style')) as $k => $v) {
            if (isset(self::STIL[$k])) {
                $stil[$k] = $v;
            }
        }

        return [
            'tag'        => $tag,
            'einfach'    => $einfach,
            'innen'      => mb_strlen($innen) > 20000 ? '' : trim($innen),
            'text'       => $einfach ? html_entity_decode(trim((string) preg_replace('/<br\s*\/?>\s*/i', "\n", $innen)), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
            'href'       => html_entity_decode((string) self::attribut($oeffnend, 'href'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'target'     => (string) self::attribut($oeffnend, 'target'),
            'src'        => html_entity_decode((string) self::attribut($oeffnend, 'src'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'alt'        => html_entity_decode((string) self::attribut($oeffnend, 'alt'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'stil'       => $stil,
            'wechselbar' => isset(self::TAGS_WECHSEL[$tag]),
            'bild'       => $tag === 'img' ? null : self::bildImInhalt($innen), // genau ein <img> im Element (Logo im Link, Abbildung): austauschbar
        ];
    }

    /**
     * Änderungen anwenden. $aenderungen: text {modus: text|html, wert}, href, target, src, alt, tag, stil {eigenschaft: wert|''}.
     * Rückgabe: neuer Dateiinhalt und Liste der geänderten Dinge (für das Protokoll); null + $fehler bei Ablehnung.
     *
     * @return array{0: string, 1: string[]}|null
     */
    public static function anwenden(string $src, int $zeile, array $element, array $aenderungen, ?string &$fehler = null): ?array
    {
        $fehler = null;
        $s = self::abgrenzen($src, $zeile, $element);
        if ($s === null) {
            $fehler = 'Das Element ist an der Fundstelle nicht mehr eindeutig abzugrenzen – bitte die Seite neu laden.';

            return null;
        }
        $tag      = strtolower((string) $element['tag']);
        $oeffnend = substr($src, $s[0], $s[1] - $s[0]);
        $innen    = substr($src, $s[1], $s[2] - $s[1]);
        $schluss  = substr($src, $s[2], $s[3] - $s[2]);
        $was      = [];

        if (isset($aenderungen['text']) && is_array($aenderungen['text']) && ! in_array($tag, self::VOID, true)) {
            $wert = str_replace("\r\n", "\n", (string) ($aenderungen['text']['wert'] ?? ''));
            if (strlen($wert) > self::MAX_TEXT) {
                $fehler = 'Der Text ist zu lang.';

                return null;
            }
            $modus = ($aenderungen['text']['modus'] ?? 'text') === 'html' ? 'html' : 'text';
            if ($modus === 'text') {
                if (preg_match('/<(?!br\b)[a-z!\/]/i', $innen)) {
                    $fehler = 'Der Inhalt enthält Formatierungen – bitte im HTML-Modus ändern.';

                    return null;
                }
                $neu = str_replace("\n", "<br>\n", htmlspecialchars(trim($wert), ENT_NOQUOTES | ENT_HTML5, 'UTF-8', false));
            } else {
                if (preg_match('/<\s*(script|iframe|object|embed)\b|\son[a-z]+\s*=|javascript:/i', $wert)) {
                    $fehler = 'Skripte und Ereignisattribute sind hier nicht erlaubt – bitte den Editor verwenden.';

                    return null;
                }
                $neu = trim($wert);
            }
            // Einrückung/Zeilenumbrüche um den Inhalt beibehalten
            preg_match('/^\s*/', $innen, $vor);
            preg_match('/\s*$/', $innen, $nach);
            $neuInnen = $vor[0] . $neu . ($neu === '' ? '' : $nach[0]);
            if ($neuInnen !== $innen) {
                $innen = $neuInnen;
                $was[] = 'Text';
            }
        }
        foreach (['href' => 'Verlinkung', 'src' => 'Bild', 'alt' => 'Alternativtext', 'target' => 'Zielfenster'] as $attr => $name) {
            if (! array_key_exists($attr, $aenderungen) || ! is_string($aenderungen[$attr])) {
                continue;
            }
            if (($attr === 'href' || $attr === 'target') && $tag !== 'a') {
                continue;
            }
            $imInhalt = in_array($attr, ['src', 'alt'], true) && $tag !== 'img';
            if ($imInhalt && self::einzigesBild($innen) === null) {
                continue;
            }
            $wert = trim($aenderungen[$attr]);
            if (! self::attributWertOk($attr, $wert)) {
                $fehler = 'Ungültiger Wert für ' . $name . '.';

                return null;
            }
            if ($imInhalt) {
                [$p, $l] = self::einzigesBild($innen);
                $img     = self::attributSetzen(substr($innen, $p, $l), $attr, $wert === '' && $attr !== 'alt' ? null : $wert);
                if ($img !== substr($innen, $p, $l)) {
                    $innen = substr($innen, 0, $p) . $img . substr($innen, $p + $l);
                    $was[] = $name;
                }
                continue;
            }
            $neuOeffnend = self::attributSetzen($oeffnend, $attr, $wert === '' && $attr !== 'alt' ? null : $wert);
            if ($neuOeffnend !== $oeffnend) {
                $oeffnend = $neuOeffnend;
                $was[]    = $name;
            }
        }
        if (isset($aenderungen['stil']) && is_array($aenderungen['stil'])) {
            $stil   = self::stilLesen((string) self::attribut($oeffnend, 'style'));
            $vorher = $stil;
            foreach ($aenderungen['stil'] as $k => $v) {
                $k = (string) $k;
                $v = trim((string) $v);
                if (! isset(self::STIL[$k])) {
                    continue;
                }
                if ($v === '') {
                    unset($stil[$k]);
                    continue;
                }
                if (! preg_match(self::STIL[$k], $v)) {
                    $fehler = 'Ungültiger Wert für ' . $k . '.';

                    return null;
                }
                $stil[$k] = $v;
            }
            if ($stil !== $vorher) {
                $oeffnend = self::attributSetzen($oeffnend, 'style', $stil === [] ? null : self::stilSchreiben($stil));
                $was[]    = 'Gestaltung';
            }
        }
        if (isset($aenderungen['tag']) && is_string($aenderungen['tag'])) {
            $neuTag = strtolower(trim($aenderungen['tag']));
            if ($neuTag !== '' && $neuTag !== $tag) {
                if (! isset(self::TAGS_WECHSEL[$tag]) || ! isset(self::TAGS_WECHSEL[$neuTag])) {
                    $fehler = 'Dieses Element kann nicht in ‹' . $neuTag . '› umgewandelt werden.';

                    return null;
                }
                $oeffnend = (string) preg_replace('/^<' . preg_quote($tag, '/') . '/i', '<' . $neuTag, $oeffnend, 1);
                $schluss  = (string) preg_replace('/^<\/' . preg_quote($tag, '/') . '/i', '</' . $neuTag, $schluss, 1);
                $was[]    = 'HTML-Tag';
            }
        }
        if ($was === []) {
            return [$src, []];
        }

        return [substr($src, 0, $s[0]) . $oeffnend . $innen . $schluss . substr($src, $s[3]), $was];
    }

    // ---- Hilfen ----

    /** Öffnendes Tag ab $start: Ende des Tags unter Beachtung von Anführungszeichen; dann schließendes Tag per Verschachtelung */
    private static function spanne(string $src, int $start, string $tag, array $kommentare): ?array
    {
        $len = strlen($src);
        $i   = $start + 1;
        $q   = null;
        for (; $i < $len; $i++) {
            $c = $src[$i];
            if ($q !== null) {
                if ($c === $q) {
                    $q = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $q = $c;
            } elseif ($c === '>') {
                break;
            }
        }
        if ($i >= $len) {
            return null;
        }
        $tagEnde = $i + 1;
        if (in_array($tag, self::VOID, true) || $src[$i - 1] === '/') {
            return [$start, $tagEnde, $tagEnde, $tagEnde];
        }
        $tiefe = 1;
        $pos   = $tagEnde;
        $re    = '/<(\/?)' . preg_quote($tag, '/') . '(?=[\s>\/])[^>]*>/i';
        while (preg_match($re, $src, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $p = $m[0][1];
            $pos = $p + strlen($m[0][0]);
            if (self::inKommentar($kommentare, $p)) {
                continue;
            }
            if ($m[1][0] === '/') {
                if (--$tiefe === 0) {
                    return [$start, $tagEnde, $p, $pos];
                }
            } elseif (! str_ends_with(rtrim($m[0][0], '>'), '/')) {
                $tiefe++;
            }
        }

        return null;
    }

    /** @return array<int, array{0:int,1:int}> Bereiche von HTML-Kommentaren */
    private static function kommentare(string $src): array
    {
        $erg = [];
        if (preg_match_all('/<!--.*?-->/s', $src, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$t, $p]) {
                $erg[] = [$p, $p + strlen($t)];
            }
        }

        return $erg;
    }

    private static function inKommentar(array $kommentare, int $pos): bool
    {
        foreach ($kommentare as [$a, $b]) {
            if ($pos >= $a && $pos < $b) {
                return true;
            }
            if ($a > $pos) {
                break;
            }
        }

        return false;
    }

    /** Position und Länge des einzigen <img>-Tags im Inhalt, sonst null */
    private static function einzigesBild(string $innen): ?array
    {
        if (preg_match_all('/<img\b[^>]*>/i', $innen, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return [$m[0][0][1], strlen($m[0][0][0])];
    }

    /** @return array{src: string, alt: string}|null */
    private static function bildImInhalt(string $innen): ?array
    {
        $b = self::einzigesBild($innen);
        if ($b === null) {
            return null;
        }
        $img = substr($innen, $b[0], $b[1]);

        return ['src' => html_entity_decode((string) self::attribut($img, 'src'), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'alt' => html_entity_decode((string) self::attribut($img, 'alt'), ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    }

    public static function attribut(string $oeffnend, string $name): ?string
    {
        if (preg_match('/\s' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $oeffnend, $m)) {
            return $m[1] !== '' ? $m[1] : ($m[2] !== '' ? $m[2] : ($m[3] ?? ''));
        }

        return null;
    }

    /** Attribut setzen (null = entfernen); Wert wird HTML-kodiert */
    public static function attributSetzen(string $oeffnend, string $name, ?string $wert): string
    {
        $re = '/\s' . preg_quote($name, '/') . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i';
        if ($wert === null) {
            return (string) preg_replace($re, '', $oeffnend, 1);
        }
        $kodiert = htmlspecialchars($wert, ENT_COMPAT | ENT_HTML5, 'UTF-8', false);
        if (preg_match($re, $oeffnend)) {
            return (string) preg_replace($re, ' ' . $name . '="' . str_replace(['\\', '$'], ['\\\\', '\$'], $kodiert) . '"', $oeffnend, 1);
        }
        $ende = str_ends_with($oeffnend, '/>') ? 2 : 1;

        return rtrim(substr($oeffnend, 0, -$ende)) . ' ' . $name . '="' . $kodiert . '"' . ($ende === 2 ? ' />' : '>');
    }

    private static function attributWertOk(string $attr, string $wert): bool
    {
        if (preg_match('/[\x00-\x1F]/', $wert)) {
            return false;
        }
        if ($attr === 'href' || $attr === 'src') {
            if (mb_strlen($wert) > 2000) {
                return false;
            }
            if (preg_match('/^\s*([a-z][a-z0-9+.-]*):/i', $wert, $m)) {
                return in_array(strtolower($m[1]), $attr === 'href' ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'], true);
            }

            return true;
        }
        if ($attr === 'target') {
            return $wert === '' || $wert === '_blank' || $wert === '_self';
        }

        return mb_strlen($wert) <= 500;
    }

    /** @return array<string,string> */
    public static function stilLesen(string $style): array
    {
        $erg = [];
        foreach (explode(';', $style) as $teil) {
            if (! str_contains($teil, ':')) {
                continue;
            }
            [$k, $v] = explode(':', $teil, 2);
            $k = strtolower(trim($k));
            $v = trim($v);
            if ($k !== '' && $v !== '') {
                $erg[$k] = $v;
            }
        }

        return $erg;
    }

    public static function stilSchreiben(array $stil): string
    {
        $t = [];
        foreach ($stil as $k => $v) {
            $t[] = $k . ': ' . $v;
        }

        return implode('; ', $t);
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }
}
