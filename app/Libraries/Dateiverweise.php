<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/**
 * Dateiverweise in KI-Antworten (K5 §5, 20.12.2026): In der bereits sicher gerenderten Antwort (Textformat::kiAntwort)
 * werden `Code`-Stellen, die eine vorhandene Datei des Arbeitsstands eindeutig benennen, zu Verweisen auf den Editor
 * (Textdateien, optional mit Zeile oder Zeilenbereich aus dem umgebenden Text) oder die Bilderverwaltung (Bilddateien).
 *
 * Sicherheit: Es wird nie KI-HTML übernommen – nur der bereits maskierte Text wird gelesen. Pfade laufen durch
 * Dateien::normalisieren() (keine .., keine Sonderzeichen, nur Projektpfade), müssen im Arbeitsstand existieren und
 * dürfen nicht mehrdeutig sein (ein bloßer Dateiname wird nur verlinkt, wenn es ihn genau einmal gibt). Zeilenangaben
 * werden gegen die aktuelle Zeilenzahl geprüft; ungültige Angaben ergeben nur den Dateiverweis. Wurde die Datei nach der
 * Antwort geändert (Änderungszeit der Datei > Ende des KI-Auftrags), wird das im Tooltip gesagt. Kein KI-Aufruf, keine
 * Schreibvorgänge, keine Serverpfade in der Ausgabe.
 */
final class Dateiverweise
{
    /** @var array<string, self> je Arbeitsordner einmal pro Anfrage */
    private static array $cache = [];

    /** @var array<string, int> relativer Pfad → Änderungszeit */
    private array $dateien = [];

    /** @var array<string, string[]> Dateiname (klein) → Pfade */
    private array $namen = [];

    private function __construct(private string $wurzel)
    {
        $this->einlesen('');
    }

    public static function fuer(?string $arbeitsordner): ?self
    {
        if ($arbeitsordner === null || $arbeitsordner === '' || ! is_dir($arbeitsordner)) {
            return null;
        }
        $k = rtrim($arbeitsordner, '/');

        return self::$cache[$k] ??= new self($k);
    }

    private function einlesen(string $rel, int $tiefe = 0): void
    {
        if ($tiefe > 12) {
            return;
        }
        $voll = $rel === '' ? $this->wurzel : $this->wurzel . '/' . $rel;
        foreach (scandir($voll) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $kind = ($rel === '' ? '' : $rel . '/') . $name;
            if (is_dir($voll . '/' . $name)) {
                $this->einlesen($kind, $tiefe + 1);
            } elseif (Dateien::erlaubt($kind)) {
                $this->dateien[$kind] = (int) (filemtime($voll . '/' . $name) ?: 0);
                $this->namen[mb_strtolower($name)][] = $kind;
            }
        }
    }

    /**
     * Antwort-HTML (Ausgabe von Textformat::kiAntwort) um Dateiverweise ergänzen.
     *
     * @param string|null $antwortZeit Zeitpunkt der Antwort (ki_laeufe.beendet_am) für den Hinweis „seit der Antwort geändert“
     */
    public function verlinken(string $html, ?string $antwortZeit): string
    {
        if ($this->dateien === []) {
            return $html;
        }
        $zeit = null;
        if ($antwortZeit !== null && $antwortZeit !== '') {
            try {
                $zeit = Time::parse($antwortZeit)->getTimestamp();
            } catch (\Throwable) {
                $zeit = null;
            }
        }

        $html = $this->textNennungen($html);
        if (! str_contains($html, '<code>')) {
            return $html;
        }

        return preg_replace_callback('#<code>([^<]{1,300})</code>((?:(?!<code>|</p>|</li>|<br>).){0,90})#su', function (array $m) use ($zeit): string {
            $roh  = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $pfad = $this->aufloesen($roh);
            if ($pfad === null) {
                return $m[0];
            }
            $folge = $m[2];
            if (Dateien::istBild($pfad)) { // auch SVG: Bilder gehören in die Bilderverwaltung (§5.7)
                return $this->verweis($pfad, '/bilder?bild=' . rawurlencode($pfad), 'In der Bildverwaltung öffnen', 'bild', 'le-datei bild', []) . $folge;
            }
            [$von, $bis] = $this->zeilen(strip_tags($folge), $pfad);
            $url  = '/dateien?datei=' . rawurlencode($pfad) . ($von !== null ? '&zeile=' . $von . ($bis !== null && $bis !== $von ? '&bis=' . $bis : '') : '');
            $tipp = 'Im Editor öffnen' . ($von !== null ? ' · Zeile ' . $von . ($bis !== null && $bis !== $von ? '–' . $bis : '') : '');
            $attr = [];
            if ($von !== null) {
                $attr['data-zeile'] = (string) $von;
                if ($bis !== null && $bis !== $von) {
                    $attr['data-bis'] = (string) $bis;
                }
                if ($zeit !== null && ($this->dateien[$pfad] ?? 0) > $zeit) {
                    $tipp .= ' · Die Datei wurde seit dieser Antwort geändert, die Zeilenangabe kann abweichen.';
                    $attr['data-geaendert'] = '1';
                }
            }

            return $this->verweis($pfad, $url, $tipp, 'editor', 'le-datei', $attr) . $folge;
        }, $html) ?? $html;
    }

    /**
     * Dateinennungen im Fließtext (ohne Backticks, z. B. „in index.html“ oder „(bilder/logo.png)“) in <code> setzen, damit
     * sie dieselbe Verlinkung erhalten. Nur außerhalb von Tags, <code> und <a>; nur Namen mit bekannter Endung, die sich
     * eindeutig auflösen lassen. Vor „/“ oder „.“ stehende Teile (URLs, Domains) bleiben unberührt.
     */
    private function textNennungen(string $html): string
    {
        $teile = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $inCode = 0;
        $inA = 0;
        foreach ($teile as $i => $t) {
            if ($t === '') {
                continue;
            }
            if ($t[0] === '<') {
                if (preg_match('#^<(/?)(code|a)\b#i', $t, $m)) {
                    if ($m[2] === 'code' || $m[2] === 'CODE') {
                        $inCode += $m[1] === '/' ? -1 : 1;
                    } else {
                        $inA += $m[1] === '/' ? -1 : 1;
                    }
                }
                continue;
            }
            if ($inCode > 0 || $inA > 0 || ! str_contains($t, '.')) {
                continue;
            }
            $teile[$i] = preg_replace_callback('#(?<![\p{L}\p{N}/._\-])(/?(?:[\p{L}\p{N}_\-. ]+/)*[\p{L}\p{N}_\-]+\.(?:html?|css|js|mjs|json|txt|md|xml|svg|png|jpe?g|gif|webp|avif|ico|webmanifest))(?![\p{L}\p{N}_\-]|\.[\p{L}])#u', function (array $m): string {
                return $this->aufloesen(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== null ? '<code>' . $m[1] . '</code>' : $m[0];
            }, $t) ?? $t;
        }

        return implode('', $teile);
    }

    /** Eindeutiger Projektpfad zu einer Code-Stelle oder null (nichts erraten) */
    private function aufloesen(string $roh): ?string
    {
        $t = trim($roh);
        $t = preg_replace('/^[„"\'(\[]+|[“"\'),.;:!?\]]+$/u', '', $t) ?? $t; // Anführungs-/Satzzeichen am Rand
        if ($t === '' || mb_strlen($t) > 200 || preg_match('#^[a-z][a-z0-9+.-]*://#i', $t) || str_starts_with($t, '<') || str_starts_with($t, '.') || str_contains($t, ' ') && ! str_contains($t, '.')) {
            return null;
        }
        if (str_starts_with($t, 'www.') || preg_match('/^[\w.-]+\.(?:de|com|net|org|eu|at|ch|info|io|site|online)(?:\/|$)/i', $t)) {
            return null; // Domains sind keine Projektdateien
        }
        $t = ltrim($t, '/');
        $t = preg_replace('/[?#].*$/', '', $t) ?? $t; // Query/Anker abschneiden (z. B. stil.css?v=3)
        if (! preg_match('/\.[A-Za-z0-9]{1,12}$/', $t)) {
            return null; // ohne Endung keine Datei (Klassen, Begriffe, Ordner)
        }
        $norm = Dateien::normalisieren($t);
        if ($norm === null || $norm === '') {
            return null;
        }
        if (isset($this->dateien[$norm])) {
            return $norm;
        }
        if (! str_contains($norm, '/')) {
            $kand = $this->namen[mb_strtolower($norm)] ?? [];
            if (count($kand) === 1) {
                return $kand[0];
            }
        }

        return null;
    }

    /**
     * Zeilenangabe im Text direkt hinter dem Dateinamen: „Zeile 28“, „Zeile 24–37“, „Zeilen 5 bis 12“, „:28“, „(Z. 15)“.
     * Geprüft gegen die aktuelle Zeilenzahl; ungültig → [null, null].
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function zeilen(string $folge, string $pfad): array
    {
        $f = html_entity_decode($folge, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (! preg_match('/^\s*(?:[:,·]\s*|[,(·]?\s*(?:etwa|ca\.|ungefähr|ab|in|im Bereich|um)?\s*(?:Zeilen?|Z\.)\s*)(\d{1,6})(?:\s*(?:–|-|—|bis)\s*(\d{1,6}))?/iu', $f, $m)
            && ! preg_match('/^\s*(?:,|\(|–|-|—|·)?\s*(?:etwa|ca\.|ungefähr|ab|in)?\s*(?:Zeilen?|Z\.)\s*(\d{1,6})(?:\s*(?:–|-|—|bis)\s*(\d{1,6}))?/iu', $f, $m)) {
            return [null, null];
        }
        $von = (int) $m[1];
        $bis = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null;
        if ($von < 1 || ($bis !== null && $bis < $von)) {
            return [null, null];
        }
        $voll = $this->wurzel . '/' . $pfad;
        if (! Dateien::istTextEndung($pfad) || ! is_file($voll) || filesize($voll) > 2_000_000) {
            return [null, null];
        }
        $n = substr_count((string) file_get_contents($voll), "\n") + 1;
        if ($von > $n) {
            return [null, null];
        }
        if ($bis !== null && $bis > $n) {
            $bis = $n;
        }

        return [$von, $bis];
    }

    /** @param array<string, string> $attr */
    private function verweis(string $pfad, string $url, string $tipp, string $ikon, string $klasse, array $attr): string
    {
        $a = '';
        foreach ($attr as $k => $v) {
            $a .= ' ' . $k . '="' . esc($v, 'attr') . '"';
        }

        return '<a class="' . $klasse . '" href="' . esc($url, 'attr') . '" data-datei="' . esc($pfad, 'attr') . '" data-tipp="' . esc($tipp, 'attr') . '"' . $a . '><code>' . esc($pfad) . '</code>' . Ikonen::svg($ikon, 12) . '</a>';
    }
}
