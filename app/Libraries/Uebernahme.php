<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Ki\Abruf;
use RuntimeException;

/**
 * Website-Übernahme (Stefan, 22.12.2026): Eine bestehende Website wird so kopiert, wie sie der Browser
 * bekommt – HTML, CSS, JavaScript, Bilder, Schriften, Dokumente –, unabhängig vom CMS dahinter. Das
 * Verfahren betrachtet nur die ausgelieferten Dateien und ist deshalb universell. Server-Funktionen
 * (Formulare, Suche, Kommentare, Warenkörbe) werden absichtlich nicht nachgebildet: Skaldwerk ist statisch.
 *
 * Ablauf: 1. Seiten und Dateien mit dem eigenen Abruf holen (nur öffentliche Adressen, Grenzen für Größe,
 * Anzahl und Zeit), 2. jedem Abruf einen Projektpfad zuordnen, 3. am Ende in HTML und CSS die Verweise,
 * deren Ziel übernommen wurde, auf den relativen Projektpfad umschreiben. Alles andere bleibt wörtlich
 * erhalten – keine Neuformatierung, kein erneutes Serialisieren.
 *
 * Fremde Hosts: CSS, Schriften, Bilder und Medien werden unter extern/<host>/ übernommen, damit die Kopie
 * ohne fremde Server auskommt (DSGVO, Haltbarkeit). Fremde Skripte und iframes bleiben unverändert extern
 * (Tracking, Karten, Videos würden lokal nicht funktionieren) und stehen im Bericht.
 *
 * Links auf Seiten derselben Website, die nicht übernommen wurden (Umfang „seite“ oder Grenze erreicht),
 * werden absolut auf das Original gesetzt, damit sie weiter funktionieren.
 */
final class Uebernahme
{
    public const UMFANG_SEITE   = 'seite';
    public const UMFANG_WEBSITE = 'website';

    private const BROWSER_UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Skaldwerk-Uebernahme/1.0';

    /** Attribute, deren Wert eine einzelne Adresse ist, und ihre Rolle */
    private const ATTRIBUTE = ['src' => 'asset', 'href' => 'href', 'poster' => 'asset', 'background' => 'asset', 'data' => 'asset',
        'data-src' => 'asset', 'data-lazy-src' => 'asset', 'data-bg' => 'asset', 'data-background' => 'asset', 'data-poster' => 'asset',
        'data-original' => 'asset', 'data-large_image' => 'asset', 'data-thumb' => 'asset', 'data-image' => 'asset', 'data-href' => 'ignorieren'];

    /** link-rel-Werte, deren href eine Datei der Seite ist */
    private const LINK_REL_DATEI = ['stylesheet', 'icon', 'shortcut icon', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'manifest', 'preload', 'prefetch', 'modulepreload', 'mask-icon', 'alternate stylesheet'];

    /** @var array<string, true> Hosts, die zur Website gehören */
    private array $eigeneHosts = [];

    /** @var array<string, string> absolute URL (ohne Fragment) → Projektpfad */
    private array $pfade = [];

    /** @var array<string, string> Projektpfad → URL (Belegung) */
    private array $belegt = [];

    /** @var list<array{url: string, art: string}> */
    private array $warteschlange = [];

    /** @var array<string, true> */
    private array $gesehen = [];

    /** @var array<string, true> */
    private array $eingereiht = [];

    /** @var array<string, array{url: string, art: string}> Textdateien, die am Ende umgeschrieben werden: Pfad → URL, html|css */
    private array $textdateien = [];

    /** @var list<string> alle geschriebenen Pfade */
    public array $geschrieben = [];

    public array $bericht = [];

    /** Browser-Sonde (Config\Ki::$sonde); null = kein Mitschnitt möglich */
    public ?array $sonde = null;
    /** Seiten, die noch im Browser mitgeschnitten werden (URL) */
    private array $mitschnittOffen = [];

    private float $start = 0.0;
    private string $startUrl = '';
    private string $umfang = self::UMFANG_SEITE;
    private int $maxSeiten = 1;
    private int $bytes = 0;

    /** @var callable|null fn(string $meldung): void */
    private $fortschritt;

    /** @var callable|null fn(): bool – true, wenn abgebrochen werden soll */
    private $abbruch;

    /**
     * @param array{maxSeiten: int, maxDateien: int, maxBytes: int, maxDateiBytes: int, maxSekunden: int} $grenzen
     */
    public function __construct(private Dateien $dateien, private array $grenzen, ?callable $fortschritt = null, ?callable $abbruch = null)
    {
        $this->fortschritt = $fortschritt;
        $this->abbruch     = $abbruch;
    }

    /**
     * Arbeitsstand für eine Übernahme vorbereiten: Schnappschuss des bisherigen Stands (falls Dateien da sind) und leeren.
     *
     * @param array{typ: string, id: string, name: string} $akteur
     * @return int|null Schnappschuss-ID oder null, wenn nichts zu sichern war
     */
    public static function leeren(Arbeitsstand $arbeit, Dateien $dateien, array $akteur, string $bemerkung): ?int
    {
        $baum = $dateien->baum();
        if ($baum === []) {
            return null;
        }
        $id = $arbeit->schnappschuss($akteur, 'uebernahme', $bemerkung);
        foreach ($baum as $k) {
            $dateien->loeschen($k['pfad']);
        }

        return $id;
    }

    /**
     * Übernahme ausführen. Schreibt direkt in den Arbeitsordner.
     *
     * @return array Bericht (siehe berichtText)
     */
    public function ausfuehren(string $startUrl, string $umfang = self::UMFANG_SEITE, ?int $maxSeiten = null, bool $browser = true): array
    {
        $this->start   = microtime(true);
        $this->umfang  = $umfang === self::UMFANG_WEBSITE ? self::UMFANG_WEBSITE : self::UMFANG_SEITE;
        $this->maxSeiten = $this->umfang === self::UMFANG_SEITE ? 1 : max(1, min((int) ($maxSeiten ?? $this->grenzen['maxSeiten']), (int) $this->grenzen['maxSeiten']));
        $this->bericht = ['url' => '', 'umfang' => $this->umfang, 'seiten' => 0, 'dateien' => 0, 'bytes' => 0, 'extern_dateien' => 0, 'fehler' => [], 'extern_skripte' => [], 'extern_rahmen' => [], 'nicht_geholt' => [], 'links_original' => 0, 'links_parameter' => 0, 'formulare' => 0, 'abbruch' => null, 'browser_ua' => false, 'dauer_s' => 0,
            'mitschnitt_seiten' => 0, 'mitschnitt_dateien' => 0, 'mitschnitt_bytes' => 0, 'mitschnitt_fehler' => [], 'mitschnitt_fremd' => 0, 'mitschnitt_fremd_hosts' => [], 'js_adressen' => 0, 'js_dateien' => 0];
        $mitBrowser = $browser && (int) ($this->grenzen['mitschnittSeiten'] ?? 0) > 0;
        if ($mitBrowser && ($this->sonde === null || ! is_file((string) ($this->sonde['mitschnitt'] ?? '')))) {
            $mitBrowser = false;
            $this->bericht['mitschnitt_fehler'][] = 'Browser-Sonde auf diesem Server nicht eingerichtet';
        }

        $url = trim($startUrl);
        if ($url === '') {
            throw new RuntimeException('Adresse fehlt.');
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . $url;
        }
        $url  = $this->norm($url);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            throw new RuntimeException('Keine gültige Adresse: ' . $startUrl);
        }
        $this->hostAufnehmen($host);
        $this->startUrl       = $url;
        $this->bericht['url'] = $url;
        $this->warteschlange[] = ['url' => $url, 'art' => 'seite'];

        while (true) {
            while ($this->warteschlange !== []) {
                if ($this->abbruch !== null && ($this->abbruch)()) {
                    $this->bericht['abbruch'] = 'Abbruch angefordert.';
                    break;
                }
                if (microtime(true) - $this->start > $this->grenzen['maxSekunden']) {
                    $this->bericht['abbruch'] = 'Zeitgrenze von ' . $this->grenzen['maxSekunden'] . ' s erreicht; ' . count($this->warteschlange) . ' Adressen nicht mehr geholt.';
                    break;
                }
                if (count($this->pfade) >= $this->grenzen['maxDateien']) {
                    $this->bericht['abbruch'] = 'Höchstzahl von ' . $this->grenzen['maxDateien'] . ' Dateien erreicht.';
                    break;
                }
                $eintrag = array_shift($this->warteschlange);
                $this->holen($eintrag['url'], $eintrag['art']);
            }
            // Browser-Mitschnitt (Stufe 2): Seite in Chromium laden, was JavaScript nachlädt, kommt dazu – und kann neue Adressen einreihen
            if ($this->bericht['abbruch'] !== null || ! $mitBrowser || $this->mitschnittOffen === []) {
                break;
            }
            if (microtime(true) - $this->start > $this->grenzen['maxSekunden']) {
                $this->bericht['abbruch'] = 'Zeitgrenze von ' . $this->grenzen['maxSekunden'] . ' s erreicht; Browser-Mitschnitt für ' . count($this->mitschnittOffen) . ' Seite(n) entfallen.';
                break;
            }
            $this->mitschnitt((string) array_shift($this->mitschnittOffen));
        }

        $this->melden('Schreibt Verweise um …');
        $this->umschreiben();

        $this->bericht['bytes']   = $this->bytes;
        $this->bericht['dauer_s'] = (int) round(microtime(true) - $this->start);
        $this->bericht['extern_skripte'] = array_keys($this->bericht['extern_skripte']);
        $this->bericht['extern_rahmen']  = array_keys($this->bericht['extern_rahmen']);

        return $this->bericht;
    }

    // ---------------------------------------------------------------- Abruf

    private function holen(string $url, string $art): void
    {
        if (isset($this->gesehen[$url])) {
            return;
        }
        $this->gesehen[$url] = true;
        $istStart = $url === $this->startUrl;

        try {
            $accept = $art === 'seite' ? 'text/html,application/xhtml+xml,*/*;q=0.8' : 'text/css,image/*,font/*,*/*;q=0.8';
            $erg = Abruf::abrufen($url, (int) $this->grenzen['maxDateiBytes'], 40, ['Accept: ' . $accept, 'Accept-Language: de,en;q=0.7'], $this->bericht['browser_ua'] ? self::BROWSER_UA : null);
            if (in_array($erg['status'], [403, 406, 429], true) && ! $this->bericht['browser_ua'] && $istStart) {
                // Manche Server weisen unbekannte Clients ab; die Website gehört dem Auftraggeber – mit üblicher Browserkennung erneut
                $this->bericht['browser_ua'] = true;
                $erg = Abruf::abrufen($url, (int) $this->grenzen['maxDateiBytes'], 40, ['Accept: ' . $accept, 'Accept-Language: de,en;q=0.7'], self::BROWSER_UA);
            }
        } catch (RuntimeException $e) {
            $this->fehler($url, $e->getMessage());
            if ($istStart) {
                throw new RuntimeException('Startseite nicht abrufbar: ' . $e->getMessage());
            }

            return;
        }
        if ($erg['status'] !== 200) {
            $this->fehler($url, 'HTTP ' . $erg['status'] . ($erg['fehler'] !== '' ? ' (' . $erg['fehler'] . ')' : ''));
            if ($istStart) {
                throw new RuntimeException('Startseite nicht abrufbar: HTTP ' . $erg['status']);
            }

            return;
        }

        $endUrl = $this->norm($erg['url']);
        if ($istStart && $endUrl !== $url) {
            // Weiterleitung der Startadresse (http→https, ohne/mit www): der Zielhost gehört dazu
            $this->hostAufnehmen(strtolower((string) parse_url($endUrl, PHP_URL_HOST)));
            $this->startUrl = $endUrl;
        }
        $this->gesehen[$endUrl] = true;
        if (isset($this->pfade[$endUrl])) {
            $this->pfade[$url] = $this->pfade[$endUrl];

            return;
        }

        $typ     = $erg['typ'];
        $istHtml = in_array($typ, ['text/html', 'application/xhtml+xml'], true) || ($typ === '' && $art === 'seite');
        if ($istHtml && $art !== 'seite') {
            $this->bericht['nicht_geholt'][] = $url . ' – liefert eine HTML-Seite statt einer Datei';

            return;
        }
        if ($istHtml) {
            if ($this->bericht['seiten'] >= $this->maxSeiten) {
                $this->bericht['nicht_geholt'][] = $url . ' – Seitengrenze erreicht';

                return;
            }
            if ($erg['bytes'] === '') {
                $this->fehler($url, 'leere Antwort');

                return;
            }
            $pfad = $this->pfadFuer($endUrl, true, $typ);
            $this->schreiben($pfad, $erg['bytes'], $url, $endUrl);
            $this->bericht['seiten']++;
            $this->textdateien[$pfad] = ['url' => $endUrl, 'art' => 'html'];
            if (count($this->mitschnittOffen) + $this->bericht['mitschnitt_seiten'] < (int) ($this->grenzen['mitschnittSeiten'] ?? 0)) {
                $this->mitschnittOffen[] = $endUrl;
            }
            $this->melden('Übernimmt ' . $this->hostVon($this->startUrl) . ': ' . $this->bericht['seiten'] . ' Seite(n), ' . $this->bericht['dateien'] . ' Dateien');
            $this->seiteAuswerten($erg['bytes'], $endUrl);

            return;
        }

        if ($this->bytes + strlen($erg['bytes']) > $this->grenzen['maxBytes']) {
            $this->bericht['nicht_geholt'][] = $url . ' – Gesamtgröße von ' . round($this->grenzen['maxBytes'] / 1048576) . ' MB erreicht';

            return;
        }
        $pfad = $this->pfadFuer($endUrl, false, $typ);
        $this->schreiben($pfad, $erg['bytes'], $url, $endUrl);
        $this->bericht['dateien']++;
        if (! $this->istEigen($this->hostVon($endUrl))) {
            $this->bericht['extern_dateien']++;
        }
        if ($typ === 'text/css' || Dateien::endung($pfad) === 'css') {
            $this->textdateien[$pfad] = ['url' => $endUrl, 'art' => 'css'];
            $this->verweiseCss($erg['bytes'], $endUrl, function (string $abs): ?string {
                $this->einreihen($abs, 'datei', true);

                return null;
            });
        } elseif (self::istSkript($typ, $pfad) && $this->istEigen($this->hostVon($endUrl))) {
            $this->textdateien[$pfad] = ['url' => $endUrl, 'art' => 'js'];
        }
        if ($this->bericht['dateien'] % 10 === 0) {
            $this->melden('Übernimmt ' . $this->hostVon($this->startUrl) . ': ' . $this->bericht['seiten'] . ' Seite(n), ' . $this->bericht['dateien'] . ' Dateien');
        }
    }

    private function schreiben(string $pfad, string $bytes, string $url, string $endUrl): void
    {
        $this->dateien->schreiben($pfad, $bytes);
        $this->pfade[$url]    = $pfad;
        $this->pfade[$endUrl] = $pfad;
        $this->belegt[$pfad]  = $endUrl;
        $this->geschrieben[]  = $pfad;
        $this->bytes += strlen($bytes);
    }

    // ---------------------------------------------------------------- Browser-Mitschnitt (Stufe 2, 22.12.2026)

    /**
     * Fremde Dateien, die erst ein Skript anforderte, bleiben draußen (Stefan, 22.12.2026): kein Verweis in HTML oder CSS
     * zeigt auf sie, und Skripte behalten fremde Adressen – die Kopie würde sie nie benutzen, nur Ballast unter extern/.
     * Fremde Dateien aus Stylesheets (Schriften, Hintergrundbilder) und alles von eigenen Hosts bleiben erhalten.
     */
    public static function mitschnittAusnehmen(array $antwort, bool $eigen): bool
    {
        return ! $eigen && strtolower((string) ($antwort['ausloeser']['typ'] ?? '')) === 'script';
    }

    /**
     * Darf eine im Browser beobachtete Antwort in die Kopie? 'datei' (übernehmen), 'skript' (fremdes Skript, nur melden) oder null.
     * Eigene Hosts: alles außer HTML. Fremde Hosts: nur Stylesheets, Schriften, Bilder, Medien (wie beim Scanner).
     */
    public static function mitschnittRolle(string $art, string $typ, bool $eigen): ?string
    {
        if (in_array($typ, ['text/html', 'application/xhtml+xml'], true) || $art === 'document') {
            return null;
        }
        if ($eigen) {
            return 'datei';
        }
        if ($art === 'script' || str_contains($typ, 'javascript') || str_contains($typ, 'ecmascript')) {
            return 'skript';
        }
        $medien = in_array($art, ['stylesheet', 'font', 'image', 'media'], true) || $typ === 'text/css' || str_starts_with($typ, 'image/') || str_starts_with($typ, 'font/') || str_starts_with($typ, 'video/') || str_starts_with($typ, 'audio/') || str_contains($typ, 'font');

        return $medien ? 'datei' : null;
    }

    /** Seite im Browser laden und alles übernehmen, was der Browser zusätzlich geholt hat (Lazy-Loading, Skript-Nachladungen) */
    private function mitschnitt(string $seiteUrl): void
    {
        $this->melden('Lädt ' . $this->hostVon($this->startUrl) . ' im Browser (' . ($this->bericht['mitschnitt_seiten'] + 1) . '. Seite) …');
        $ordner = rtrim((string) ($this->sonde['home'] ?? '/tmp'), '/') . '/mitschnitt/' . bin2hex(random_bytes(6));
        if (! is_dir($ordner) && ! @mkdir($ordner, 0750, true)) {
            $this->bericht['mitschnitt_fehler'][] = 'Ablageordner der Sonde nicht beschreibbar';

            return;
        }
        $sekunden = max(10, (int) ($this->grenzen['mitschnittSekunden'] ?? 60));
        $auftrag  = json_encode(['url' => $seiteUrl, 'ordner' => $ordner, 'breite' => 1366, 'hoehe' => 900, 'sekunden' => $sekunden, 'max_datei_bytes' => (int) $this->grenzen['maxDateiBytes']], JSON_UNESCAPED_SLASHES);
        $cmd  = ['/usr/bin/timeout', (string) ($sekunden + 20), (string) $this->sonde['python'], '-I', (string) $this->sonde['mitschnitt'], (string) $auftrag];
        $env  = ['HOME' => (string) $this->sonde['home'], 'PLAYWRIGHT_BROWSERS_PATH' => (string) $this->sonde['browsers'], 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'LANG' => 'C.UTF-8'];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        $erg  = null;
        if (is_resource($proc)) {
            fclose($pipes[0]);
            $aus = (string) stream_get_contents($pipes[1]);
            $err = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code   = proc_close($proc);
            $zeilen = array_values(array_filter(explode("\n", trim($aus))));
            $erg    = $zeilen === [] ? null : json_decode((string) end($zeilen), true);
            if (! is_array($erg) || empty($erg['ok'])) {
                $this->bericht['mitschnitt_fehler'][] = $seiteUrl . ' – ' . (string) ($erg['fehler'] ?? ($code === 124 ? 'Zeitüberschreitung' : 'Sonde ohne Ergebnis'));
                log_message('warning', 'Übernahme-Mitschnitt fehlgeschlagen (Code ' . $code . '): ' . mb_substr($err !== '' ? $err : $aus, -400));
                $erg = null;
            }
        } else {
            $this->bericht['mitschnitt_fehler'][] = 'Browser-Sonde konnte nicht gestartet werden';
        }

        if ($erg !== null) {
            $this->bericht['mitschnitt_seiten']++;
            foreach ((array) $erg['antworten'] as $a) {
                $abs = $this->norm((string) ($a['url'] ?? ''));
                $end = $this->norm((string) ($a['end_url'] ?? '') ?: $abs);
                if ($abs === '' || ! preg_match('#^https?://#i', $abs) || isset($this->pfade[$abs]) || isset($this->pfade[$end])) {
                    continue;
                }
                $eigen = $this->istEigen($this->hostVon($end));
                if (self::mitschnittAusnehmen((array) $a, $eigen)) {
                    $this->bericht['mitschnitt_fremd']++;
                    $h = $this->hostVon($end);
                    if ($h !== '' && count($this->bericht['mitschnitt_fremd_hosts']) < 8) {
                        $this->bericht['mitschnitt_fremd_hosts'][$h] = true;
                    }
                    continue;
                }
                $rolle = self::mitschnittRolle((string) ($a['art'] ?? ''), (string) ($a['typ'] ?? ''), $eigen);
                if ($rolle === 'skript') {
                    if (count($this->bericht['extern_skripte']) < 50) {
                        $this->bericht['extern_skripte'][$abs] = true;
                    }
                    continue;
                }
                if ($rolle !== 'datei' || empty($a['datei']) || ! is_file((string) $a['datei'])) {
                    if (! empty($a['zu_gross'])) {
                        $this->bericht['nicht_geholt'][] = $abs . ' – Datei größer als ' . round($this->grenzen['maxDateiBytes'] / 1048576) . ' MB – nicht geladen.';
                    }
                    continue;
                }
                $bytes = (string) file_get_contents((string) $a['datei']);
                if ($this->bytes + strlen($bytes) > $this->grenzen['maxBytes']) {
                    $this->bericht['nicht_geholt'][] = $abs . ' – Gesamtgröße von ' . round($this->grenzen['maxBytes'] / 1048576) . ' MB erreicht';
                    continue;
                }
                if (count($this->pfade) >= $this->grenzen['maxDateien']) {
                    $this->bericht['abbruch'] ??= 'Höchstzahl von ' . $this->grenzen['maxDateien'] . ' Dateien erreicht.';
                    break;
                }
                $typ = (string) ($a['typ'] ?? '');
                // Dateien, die nur ein Skript anfordert, werden nirgends umgeschrieben: deshalb möglichst unter der Adresse ohne Parameter ablegen
                $pfad = null;
                if ((string) parse_url($end, PHP_URL_QUERY) !== '') {
                    $ohne = (string) preg_replace('/\?.*$/', '', $end);
                    $k    = $this->pfadFuer($ohne, false, $typ);
                    if (! isset($this->belegt[$k])) {
                        $pfad = $k;
                    }
                }
                $pfad ??= $this->pfadFuer($end, false, $typ);
                $this->schreiben($pfad, $bytes, $abs, $end);
                $this->gesehen[$abs] = true;
                $this->bericht['dateien']++;
                $this->bericht['mitschnitt_dateien']++;
                $this->bericht['mitschnitt_bytes'] += strlen($bytes);
                if (! $eigen) {
                    $this->bericht['extern_dateien']++;
                }
                if ($typ === 'text/css' || Dateien::endung($pfad) === 'css') {
                    $this->textdateien[$pfad] = ['url' => $end, 'art' => 'css'];
                    $this->verweiseCss($bytes, $end, function (string $abs): ?string {
                        $this->einreihen($abs, 'datei', true);

                        return null;
                    });
                } elseif (self::istSkript($typ, $pfad) && $eigen) {
                    $this->textdateien[$pfad] = ['url' => $end, 'art' => 'js'];
                }
            }
            $this->melden('Übernimmt ' . $this->hostVon($this->startUrl) . ': ' . $this->bericht['seiten'] . ' Seite(n), ' . $this->bericht['dateien'] . ' Dateien (' . $this->bericht['mitschnitt_dateien'] . ' aus dem Browser)');
        }
        // Ablage der Sonde wegräumen
        foreach (glob($ordner . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($ordner);
    }

    private function fehler(string $url, string $grund): void
    {
        if (count($this->bericht['fehler']) < 200) {
            $this->bericht['fehler'][] = $url . ' – ' . $grund;
        }
    }

    private function melden(string $text): void
    {
        if ($this->fortschritt !== null) {
            ($this->fortschritt)($text);
        }
    }

    /** Adresse in die Warteschlange, wenn sie dazugehört: eigene Hosts immer, fremde nur als Datei (CSS, Schrift, Bild) */
    private function einreihen(string $abs, string $art, bool $fremdErlaubt): void
    {
        if (! preg_match('#^https?://#i', $abs)) {
            return;
        }
        $abs = $this->norm($abs);
        if (isset($this->gesehen[$abs]) || isset($this->pfade[$abs])) {
            return;
        }
        $eigen = $this->istEigen($this->hostVon($abs));
        if (! $eigen && ! $fremdErlaubt) {
            return;
        }
        if ($art === 'seite') {
            if (! $eigen || $this->umfang !== self::UMFANG_WEBSITE) {
                return;
            }
            if ((string) parse_url($abs, PHP_URL_QUERY) !== '' && (string) parse_url($this->startUrl, PHP_URL_QUERY) === '') {
                $this->bericht['links_parameter']++; // Suchen, Kommentar-Antworten, Sortierungen – keine eigenen Seiten

                return;
            }
        }
        if (isset($this->eingereiht[$abs])) {
            return;
        }
        $this->eingereiht[$abs] = true;
        $this->warteschlange[]  = ['url' => $abs, 'art' => $art];
    }

    // ---------------------------------------------------------------- Auswertung einer Seite

    private function seiteAuswerten(string $html, string $basis): void
    {
        $basis = $this->basisAus($html, $basis);
        $this->bericht['formulare'] += (int) preg_match_all('/<form\b/i', $html);
        $this->verweiseHtml($html, $basis, function (string $abs, string $rolle, string $tag): ?string {
            switch ($rolle) {
                case 'seite':
                    $this->einreihen($abs, 'seite', false);
                    break;

                case 'skript':
                    if ($this->istEigen($this->hostVon($abs))) {
                        $this->einreihen($abs, 'datei', false);
                    } elseif (count($this->bericht['extern_skripte']) < 50) {
                        $this->bericht['extern_skripte'][$abs] = true;
                    }
                    break;

                case 'rahmen':
                    if ($this->istEigen($this->hostVon($abs))) {
                        $this->einreihen($abs, 'seite', false);
                    } elseif (count($this->bericht['extern_rahmen']) < 50) {
                        $this->bericht['extern_rahmen'][$abs] = true;
                    }
                    break;

                case 'asset':
                    $this->einreihen($abs, 'datei', true);
                    break;
            }

            return null;
        });
    }

    /**
     * Entfernt ein <base href> aus der Kopie. Auch wenn es auf die Seitenadresse selbst zeigt (Joomla setzt das standardmäßig),
     * würde der Browser die jetzt relativen Pfade sonst gegen das Original auflösen (Fund 22.12.2026, reiss-erdbau-galabau.de).
     */
    public static function ohneBase(string $html): string
    {
        return preg_replace('/<base\b[^>]*\bhref\s*=[^>]*>/i', '', $html, 1) ?? $html;
    }

    /** <base href> berücksichtigen */
    private function basisAus(string $html, string $basis): string
    {
        if (preg_match('/<base\b[^>]*\bhref\s*=\s*(["\']?)([^"\'\s>]+)\1/i', $html, $m)) {
            $b = $this->aufloesen($m[2], $basis);
            if ($b !== null) {
                return $b;
            }
        }

        return $basis;
    }

    // ---------------------------------------------------------------- Verweise finden und umschreiben (gemeinsamer Scanner)

    /**
     * Geht alle Verweise eines HTML-Dokuments durch. $f(absoluteUrl, rolle, tag) liefert einen Ersatz für den
     * Attributwert oder null (unverändert). Rollen: seite (a/area href), asset (Datei), skript (script src),
     * rahmen (iframe/embed). Skriptinhalte und Kommentare werden nicht angefasst, <style> wird als CSS behandelt.
     */
    public function verweiseHtml(string $html, string $basis, callable $f): string
    {
        $teile = preg_split('/(<!--.*?-->|<script\b[^>]*>.*?<\/script\s*>|<style\b[^>]*>.*?<\/style\s*>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($teile === false) {
            return $html;
        }
        foreach ($teile as $i => $t) {
            if ($t === '' || str_starts_with($t, '<!--')) {
                continue;
            }
            if (preg_match('/^<(script|style)\b([^>]*)>(.*)(<\/(?:script|style)\s*>)$/is', $t, $m)) {
                $tag   = strtolower($m[1]);
                $start = $this->tagsBearbeiten('<' . $m[1] . $m[2] . '>', $basis, $f);
                $innen = $tag === 'style' ? $this->verweiseCss($m[3], $basis, fn (string $abs): ?string => $f($abs, 'asset', 'style')) : $m[3];
                $teile[$i] = $start . $innen . $m[4];
                continue;
            }
            $teile[$i] = $this->tagsBearbeiten($t, $basis, $f);
        }

        return implode('', $teile);
    }

    private function tagsBearbeiten(string $html, string $basis, callable $f): string
    {
        return preg_replace_callback('/<([a-zA-Z][a-zA-Z0-9:-]*)((?:\s+[^\s"\'>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*)(\s*\/?>)/s', function (array $m) use ($basis, $f): string {
            $tag  = strtolower($m[1]);
            $attr = $m[2];
            if ($attr === '' || ! str_contains($attr, '=')) {
                return $m[0];
            }
            $rel = '';
            if (($tag === 'link' || $tag === 'a') && preg_match('/\srel\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i', $attr, $r)) {
                $rel = strtolower(trim(($r[1] ?? '') . ($r[2] ?? '') . ($r[3] ?? '')));
            }
            $typAttr = '';
            if ($tag === 'input' && preg_match('/\stype\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i', $attr, $r)) {
                $typAttr = strtolower(trim(($r[1] ?? '') . ($r[2] ?? '') . ($r[3] ?? '')));
            }
            $neu = preg_replace_callback('/(\s+)([^\s"\'>\/=]+)(\s*=\s*)("([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/s', function (array $a) use ($tag, $rel, $typAttr, $basis, $f): string {
                $name  = strtolower($a[2]);
                $quote = $a[4][0] === '"' ? '"' : ($a[4][0] === "'" ? "'" : '');
                $wert  = $quote === '"' ? $a[5] : ($quote === "'" ? $a[6] : $a[7]);
                $rolle     = $this->rolle($tag, $name, $rel, $typAttr);
                $dekodiert = html_entity_decode($wert, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($rolle === null) {
                    if (! self::siehtNachJsonAus($dekodiert)) {
                        return $a[0];
                    }
                    $ersatz = $this->jsonBearbeiten($dekodiert, $basis, fn (string $abs): ?string => $f($abs, 'asset', $tag));

                    return $ersatz === null ? $a[0] : $a[1] . $a[2] . $a[3] . $this->zitieren($ersatz, $quote);
                }
                if ($rolle === 'style') {
                    $ersatz = $this->verweiseCss($dekodiert, $basis, fn (string $abs): ?string => $f($abs, 'asset', $tag));

                    return $ersatz === $dekodiert ? $a[0] : $a[1] . $a[2] . $a[3] . $this->zitieren($ersatz, $quote);
                }
                if ($rolle === 'srcset') {
                    $ersatz = $this->srcsetBearbeiten($dekodiert, $basis, fn (string $abs): ?string => $f($abs, 'asset', $tag));

                    return $ersatz === null ? $a[0] : $a[1] . $a[2] . $a[3] . $this->zitieren($ersatz, $quote);
                }
                $abs = $this->aufloesen(trim($dekodiert), $basis);
                if ($abs === null) {
                    return $a[0];
                }
                $ersatz = $f($abs, $rolle, $tag);
                if ($ersatz === null) {
                    return $a[0];
                }

                return $a[1] . $a[2] . $a[3] . $this->zitieren($ersatz, $quote);
            }, $attr) ?? $attr;

            return '<' . $m[1] . $neu . $m[3];
        }, $html) ?? $html;
    }

    /** Rolle eines Attributs: seite | asset | skript | rahmen | style | srcset | null (nicht anfassen) */
    private function rolle(string $tag, string $attr, string $rel, string $typAttr): ?string
    {
        if ($attr === 'style') {
            return 'style';
        }
        if ($attr === 'srcset' || $attr === 'data-srcset' || $attr === 'data-lazy-srcset') {
            return 'srcset';
        }
        if (! isset(self::ATTRIBUTE[$attr]) || self::ATTRIBUTE[$attr] === 'ignorieren') {
            return null;
        }
        if ($attr === 'href') {
            if ($tag === 'a' || $tag === 'area') {
                return 'seite';
            }
            if ($tag === 'link') {
                foreach (self::LINK_REL_DATEI as $r) {
                    if ($rel === $r || str_contains(' ' . $rel . ' ', ' ' . $r . ' ')) {
                        return 'asset';
                    }
                }

                return null; // canonical, alternate, shortlink, pingback, preconnect, dns-prefetch …
            }
            if ($tag === 'use' || $tag === 'image') {
                return 'asset'; // SVG-Sprites
            }

            return null;
        }
        if ($attr === 'src') {
            if ($tag === 'script') {
                return 'skript';
            }
            if ($tag === 'iframe' || $tag === 'frame' || $tag === 'embed') {
                return 'rahmen';
            }
            if ($tag === 'input' && $typAttr !== 'image') {
                return null;
            }

            return 'asset';
        }
        if ($attr === 'data') {
            return $tag === 'object' ? 'asset' : null;
        }

        return 'asset';
    }

    /** Attributwert, der JSON enthält (Elementor data-settings u. a.)? */
    public static function siehtNachJsonAus(string $wert): bool
    {
        $w = ltrim($wert);

        return strlen($w) > 12 && ($w[0] === '{' || $w[0] === '[') && str_contains($w, '"');
    }

    /**
     * Dateiadressen in einem JSON-Attribut (z. B. Elementor <code>data-settings</code> mit <code>background_video_link</code>)
     * finden und ersetzen. Nur absolute Adressen (http(s):// oder //) mit Dateiendung, keine Seitenlinks. Das JSON wird nicht
     * neu erzeugt, sondern nur die betroffenen Zeichenketten werden im Text ersetzt (Schrägstrich-Maskierung bleibt, wie sie war).
     * null, wenn nichts zu ersetzen war.
     */
    public function jsonBearbeiten(string $roh, string $basis, callable $f): ?string
    {
        $daten = json_decode($roh, true);
        if (! is_array($daten)) {
            return null;
        }
        $paare = [];
        $sammeln = function ($wert) use (&$sammeln, &$paare, $basis, $f): void {
            if (is_array($wert)) {
                foreach ($wert as $v) {
                    $sammeln($v);
                }

                return;
            }
            if (! is_string($wert) || isset($paare[$wert]) || ! preg_match('#^(?:https?:)?//[^\s"\'<>]+$#i', $wert)) {
                return;
            }
            $pfad = (string) parse_url($wert, PHP_URL_PATH);
            if (! preg_match('/\.([a-z0-9]{2,5})$/i', $pfad, $e) || in_array(strtolower($e[1]), ['html', 'htm', 'php', 'asp', 'aspx', 'jsp'], true)) {
                return; // keine Seitenlinks aus JSON holen
            }
            $abs = $this->aufloesen($wert, $basis);
            if ($abs === null) {
                return;
            }
            $ersatz = $f($abs);
            if ($ersatz !== null) {
                $paare[$wert] = $ersatz;
            }
        };
        $sammeln($daten);
        if ($paare === []) {
            return null;
        }
        $neu = $roh;
        foreach ($paare as $alt => $ersatz) {
            foreach ([0, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE] as $flags) {
                $von = json_encode($alt, $flags);
                $zu  = json_encode($ersatz, $flags);
                if (is_string($von) && is_string($zu)) {
                    $neu = str_replace($von, $zu, $neu);
                }
            }
        }

        return $neu === $roh ? null : $neu;
    }

    /** srcset-Kandidaten einzeln behandeln; null, wenn nichts zu ersetzen war */
    private function srcsetBearbeiten(string $roh, string $basis, callable $f): ?string
    {
        $teile  = preg_split('/\s*,\s*(?=[^\s,]+(?:\s+[\d.]+[wx])?\s*(?:,|$))/', trim($roh)) ?: [];
        $neu    = [];
        $anders = false;
        foreach ($teile as $k) {
            $k = trim($k);
            if ($k === '') {
                continue;
            }
            $p   = preg_split('/\s+/', $k, 2) ?: [$k];
            $abs = $this->aufloesen($p[0], $basis);
            $e   = $abs !== null ? $f($abs) : null;
            if ($e !== null) {
                $anders = true;
                $p[0]   = $e;
            }
            $neu[] = implode(' ', $p);
        }

        return $anders ? implode(', ', $neu) : null;
    }

    /** url(...) und @import in CSS; $f(absoluteUrl) liefert Ersatz oder null */
    public function verweiseCss(string $css, string $basis, callable $f): string
    {
        $css = preg_replace_callback('/url\(\s*(["\']?)([^"\')]+?)\1\s*\)/i', function (array $m) use ($basis, $f): string {
            $abs = $this->aufloesen(trim($m[2]), $basis);
            $e   = $abs !== null ? $f($abs) : null;

            return $e === null ? $m[0] : 'url(' . ($m[1] ?: '"') . $e . ($m[1] ?: '"') . ')';
        }, $css) ?? $css;

        return preg_replace_callback('/(@import\s+)(["\'])([^"\']+)\2/i', function (array $m) use ($basis, $f): string {
            $abs = $this->aufloesen(trim($m[3]), $basis);
            $e   = $abs !== null ? $f($abs) : null;

            return $e === null ? $m[0] : $m[1] . $m[2] . $e . $m[2];
        }, $css) ?? $css;
    }

    /** Attributwert in Anführungszeichen setzen; nur &, <, > und das verwendete Anführungszeichen maskieren */
    private function zitieren(string $wert, string $quote): string
    {
        if ($quote === '') {
            $quote = '"';
        }
        $wert = htmlspecialchars($wert, ENT_NOQUOTES | ENT_HTML5, 'UTF-8', false);
        $wert = str_replace($quote, $quote === '"' ? '&quot;' : '&#39;', $wert);

        return $quote . $wert . $quote;
    }

    // ---------------------------------------------------------------- Umschreiben am Ende

    private function umschreiben(): void
    {
        foreach ($this->textdateien as $pfad => $info) {
            if (! $this->dateien->existiert($pfad)) {
                continue;
            }
            $inhalt = $this->dateien->lesen($pfad);
            if ($info['art'] === 'css') {
                $neu = $this->verweiseCss($inhalt, $info['url'], fn (string $abs): ?string => $this->ziel($abs, $pfad, false));
            } elseif ($info['art'] === 'js') {
                $neu = $this->wurzelrelativ($inhalt, $n);
                $this->jsZaehlen($n);
            } else {
                $basis = $this->basisAus($inhalt, $info['url']);
                $neu   = $this->verweiseHtml($inhalt, $basis, function (string $abs, string $rolle, string $tag) use ($pfad): ?string {
                    if ($rolle === 'style' || $rolle === 'srcset') {
                        return null;
                    }

                    return $this->ziel($abs, $pfad, $rolle === 'seite');
                });
                $neu = self::ohneBase($neu); // Pfade sind jetzt relativ, <base href> würde sie auf das Original zurückbiegen
                $neu = $this->jsonSkripteUmschreiben($neu, $basis, fn (string $abs): ?string => $this->ziel($abs, $pfad, false));
                $neu = $this->skripteWurzelrelativ($neu, $n);
                $this->jsZaehlen($n);
            }
            if ($neu !== $inhalt) {
                $this->dateien->schreiben($pfad, $neu);
            }
        }
    }

    // ---------------------------------------------------------------- Absolute Adressen in JavaScript (Entscheidung Stefan, 22.12.2026)

    /** JavaScript-Datei? (Typ oder Endung) */
    public static function istSkript(string $typ, string $pfad): bool
    {
        return str_contains($typ, 'javascript') || str_contains($typ, 'ecmascript') || in_array(Dateien::endung($pfad), ['js', 'mjs'], true);
    }

    /**
     * Absolute Adressen der eigenen Hosts auf wurzelrelative Pfade umschreiben: https://www.beispiel.de/wp-content/… → /wp-content/…,
     * auch protokollrelativ (//host/…) und in JSON-Schreibweise (https:\/\/host\/… → \/…). Nur mit folgendem Schrägstrich, damit
     * Origin-Vergleiche und fremde Hosts (cdn.beispiel.de) unberührt bleiben. $anzahl = Zahl der Ersetzungen.
     */
    public function wurzelrelativ(string $text, ?int &$anzahl = null): string
    {
        $anzahl = 0;
        if ($this->eigeneHosts === [] || ! str_contains($text, '//')) {
            return $text;
        }
        $hosts  = implode('|', array_map(static fn (string $h): string => preg_quote($h, '#'), array_keys($this->eigeneHosts)));
        $muster = '#(?<![\w.@-])(?:https?:)?(?:(?://)(?:' . $hosts . ')(?=/)|(?:\\\\/\\\\/)(?:' . $hosts . ')(?=\\\\/))#i';
        $neu    = preg_replace($muster, '', $text, -1, $anzahl);

        return $neu ?? $text;
    }

    /**
     * JSON-Skriptblöcke (<script type="importmap|application/json|text/json">): Dateiadressen der eigenen Website auf die Kopie
     * zeigen lassen – Importmap (WordPress 6.5+ @wordpress/interactivity, sonst CORS-Fehler beim Modul) und JSON-Konfigurationen
     * wie wp-emoji-settings (concatemoji → wp-emoji-release.min.js). Nur Dateiadressen, keine Seitenlinks (jsonBearbeiten);
     * JSON-LD bleibt unverändert (Strukturdaten für Suchmaschinen). Funde grevelau.de, 22.12.2026.
     */
    public function jsonSkripteUmschreiben(string $html, string $basis, callable $f): string
    {
        $neu = preg_replace_callback('#(<script\b[^>]*\stype\s*=\s*["\']?(?:importmap|application/json|text/json)["\']?[^>]*>)(.*?)(</script\s*>)#is', function (array $m) use ($basis, $f): string {
            $innen = $this->jsonBearbeiten($m[2], $basis, $f);

            return $innen === null ? $m[0] : $m[1] . $innen . $m[3];
        }, $html);

        return $neu ?? $html;
    }

    /** Inline-Skripte einer HTML-Seite (ohne JSON-LD, Templates usw.) wurzelrelativ machen */
    public function skripteWurzelrelativ(string $html, ?int &$anzahl = null): string
    {
        $anzahl = 0;
        if ($this->eigeneHosts === []) {
            return $html;
        }
        $gesamt = 0;
        $neu    = preg_replace_callback('#(<script\b[^>]*>)(.*?)(</script\s*>)#is', function (array $m) use (&$gesamt): string {
            if (preg_match('/\stype\s*=\s*["\']?\s*([^"\'\s>]+)/i', $m[1], $t)) {
                $typ = strtolower($t[1]);
                if (! str_contains($typ, 'javascript') && ! str_contains($typ, 'ecmascript') && $typ !== 'module') {
                    return $m[0]; // application/ld+json, text/template, importmap …
                }
            }
            $innen = $this->wurzelrelativ($m[2], $n);
            $gesamt += $n;

            return $m[1] . $innen . $m[3];
        }, $html);
        $anzahl = $gesamt;

        return $neu ?? $html;
    }

    private function jsZaehlen(int $n): void
    {
        if ($n > 0) {
            $this->bericht['js_adressen'] += $n;
            $this->bericht['js_dateien']++;
        }
    }

    /** Ersatz für eine Adresse aus Sicht der Datei $von: relativer Projektpfad, bei eigenen Seiten ohne Kopie die absolute Originaladresse */
    private function ziel(string $abs, string $von, bool $istSeitenlink): ?string
    {
        $fragment = '';
        if (($p = strpos($abs, '#')) !== false) {
            $fragment = substr($abs, $p);
            $abs      = substr($abs, 0, $p);
        }
        $n = $this->norm($abs);
        if (isset($this->pfade[$n])) {
            $ziel = $this->pfade[$n];
            if ($ziel === $von && $fragment !== '') {
                return $fragment;
            }

            return $this->relativ($von, $ziel) . $fragment;
        }
        if ($istSeitenlink && $this->istEigen($this->hostVon($n))) {
            $this->bericht['links_original']++;

            return $n . $fragment; // bleibt erreichbar – auf dem Original
        }

        return null;
    }

    /** Relativer Pfad von Datei $von zu Datei $zu (beide relativ zur Wurzel) */
    public static function relativ(string $von, string $zu): string
    {
        $a = explode('/', $von);
        array_pop($a);
        $b = explode('/', $zu);
        while ($a !== [] && $b !== [] && $a[0] === $b[0]) {
            array_shift($a);
            array_shift($b);
        }
        $rel = str_repeat('../', count($a)) . implode('/', $b);

        return implode('/', array_map('rawurlencode', explode('/', $rel)));
    }

    // ---------------------------------------------------------------- Adressen und Pfade

    /** Relative Adresse gegen Basis auflösen; null für data:, javascript:, mailto:, leere und reine Anker */
    public function aufloesen(string $roh, string $basis): ?string
    {
        $roh = trim($roh);
        if ($roh === '' || $roh[0] === '#' || preg_match('/^(data|javascript|mailto|tel|sms|blob|about|file):/i', $roh)) {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $roh)) {
            return preg_match('#^https?://#i', $roh) ? $roh : null;
        }
        $b = parse_url($basis);
        if (! is_array($b) || empty($b['host'])) {
            return null;
        }
        $schema  = $b['scheme'] ?? 'https';
        $wurzel  = $schema . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        $bpfad   = $b['path'] ?? '/';
        if (str_starts_with($roh, '//')) {
            return $schema . ':' . $roh;
        }
        if (str_starts_with($roh, '/')) {
            return $wurzel . $roh;
        }
        if (str_starts_with($roh, '?')) {
            return $wurzel . $bpfad . $roh;
        }
        $pos = strrpos($bpfad, '/');
        $dir = $pos === false ? '/' : substr($bpfad, 0, $pos + 1);
        $ges = $dir . $roh;
        $rest = '';
        if (preg_match('/[?#]/', $ges, $m, PREG_OFFSET_CAPTURE)) {
            $rest = substr($ges, $m[0][1]);
            $ges  = substr($ges, 0, $m[0][1]);
        }
        $teile = [];
        foreach (explode('/', $ges) as $s) {
            if ($s === '' || $s === '.') {
                continue;
            }
            if ($s === '..') {
                array_pop($teile);
                continue;
            }
            $teile[] = $s;
        }
        $pfad = '/' . implode('/', $teile);
        if (str_ends_with($ges, '/') && ! str_ends_with($pfad, '/')) {
            $pfad .= '/';
        }

        return $wurzel . $pfad . $rest;
    }

    /** Adresse vereinheitlichen: ohne Fragment, Host klein, Standardport weg, leerer Pfad = / */
    private function norm(string $url): string
    {
        $url = trim(str_replace('&amp;', '&', $url));
        if (($p = strpos($url, '#')) !== false) {
            $url = substr($url, 0, $p);
        }
        $t = parse_url($url);
        if (! is_array($t) || empty($t['host'])) {
            return $url;
        }
        $schema = strtolower($t['scheme'] ?? 'https');
        $host   = strtolower($t['host']);
        $port   = isset($t['port']) && ! (($schema === 'https' && $t['port'] === 443) || ($schema === 'http' && $t['port'] === 80)) ? ':' . $t['port'] : '';
        $pfad   = $t['path'] ?? '/';
        if ($pfad === '') {
            $pfad = '/';
        }

        return $schema . '://' . $host . $port . $pfad . (isset($t['query']) && $t['query'] !== '' ? '?' . $t['query'] : '');
    }

    private function hostVon(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    private function hostAufnehmen(string $host): void
    {
        $this->eigeneHosts[$host] = true;
        $this->eigeneHosts[str_starts_with($host, 'www.') ? substr($host, 4) : 'www.' . $host] = true;
    }

    private function istEigen(string $host): bool
    {
        return isset($this->eigeneHosts[$host]);
    }

    /**
     * Projektpfad zu einer Adresse. Eigene Hosts: ab Wurzel; fremde: extern/<host>/…. Seiten enden auf .html
     * (Verzeichnisadressen → index.html), Dateien bekommen bei fehlender oder unpassender Endung die zum
     * Content-Type. Abfrageparameter werden als .q-<hash> vor der Endung eingebaut.
     */
    public function pfadFuer(string $url, bool $istSeite, string $typ): string
    {
        $t     = parse_url($url);
        $host  = strtolower((string) ($t['host'] ?? ''));
        $pfad  = rawurldecode((string) ($t['path'] ?? '/'));
        $query = (string) ($t['query'] ?? '');
        $eigen = $this->istEigen($host);

        $segmente = array_values(array_filter(explode('/', $pfad), static fn (string $s): bool => $s !== '' && $s !== '.' && $s !== '..'));
        $verzeichnis = $pfad === '' || str_ends_with($pfad, '/') || $segmente === [];
        $name = $verzeichnis ? '' : (string) array_pop($segmente);

        if ($istSeite) {
            if ($name === '') {
                $name = 'index.html';
            } else {
                $e = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if ($e === '') {
                    $segmente[] = $name; // /ueber-uns → ueber-uns/index.html (wie die Verzeichnisadresse)
                    $name = 'index.html';
                } elseif (! in_array($e, ['html', 'htm'], true)) {
                    $name = pathinfo($name, PATHINFO_FILENAME) . '.html'; // seite.php, seite.aspx
                }
            }
        } else {
            $erwartet = Abruf::ENDUNG_JE_TYP[$typ] ?? '';
            if ($name === '') {
                $name = 'datei' . ($erwartet !== '' ? '.' . $erwartet : '');
            }
            $e = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            // Endung nur ändern, wenn sie fehlt, verboten ist (style.php) oder ein Stylesheet/Skript eine fremde Endung trägt (loader.axd)
            $falsch = in_array($erwartet, ['css', 'js'], true) && ! in_array($e, ['css', 'js', 'mjs'], true);
            if ($e === '' || ! Dateien::erlaubt($name) || $falsch) {
                $name = ($e === '' ? $name : pathinfo($name, PATHINFO_FILENAME)) . '.' . ($erwartet !== '' ? $erwartet : 'bin');
            }
        }
        if ($query !== '') {
            $e    = pathinfo($name, PATHINFO_EXTENSION);
            $name = pathinfo($name, PATHINFO_FILENAME) . '.q-' . substr(sha1($query), 0, 8) . ($e !== '' ? '.' . $e : '');
        }

        $segmente[] = $name;
        if (! $eigen) {
            array_unshift($segmente, 'extern', $host);
        }
        $segmente = array_map([self::class, 'segment'], $segmente);
        $kandidat = implode('/', $segmente);
        $norm     = Dateien::normalisieren($kandidat);
        if ($norm === null || $norm === '' || ! Dateien::erlaubt($norm)) {
            $norm = ($eigen ? 'dateien/' : 'extern/' . self::segment($host) . '/') . substr(sha1($url), 0, 12) . '.' . (pathinfo($name, PATHINFO_EXTENSION) ?: 'bin');
        }
        // Belegung durch eine andere Adresse: -2, -3 …
        $basis = $norm;
        for ($n = 2; isset($this->belegt[$norm]) && $this->belegt[$norm] !== $url; $n++) {
            $e    = pathinfo($basis, PATHINFO_EXTENSION);
            $norm = ($e !== '' ? substr($basis, 0, -strlen($e) - 1) : $basis) . '-' . $n . ($e !== '' ? '.' . $e : '');
        }

        return $norm;
    }

    /** Ein Pfadsegment so bereinigen, dass Dateien::normalisieren es annimmt */
    public static function segment(string $s): string
    {
        $s = preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '-', $s) ?? $s;
        $s = preg_replace('/-{2,}/', '-', $s) ?? $s;
        $s = trim($s, '- ');
        if ($s === '' || $s === '.' || $s === '..') {
            return 'x';
        }
        if (! preg_match('/^[\p{L}\p{N}]/u', $s) && ! preg_match('/^\.[\p{L}\p{N}_\-]+$/u', $s)) {
            $s = 'x' . ltrim($s, '.');
        }

        return mb_substr($s, 0, 120);
    }

    // ---------------------------------------------------------------- Bericht

    /** Bericht als Text für das Modell und die Kommandozeile */
    public static function berichtText(array $b): string
    {
        $z   = [];
        $z[] = 'Übernahme von ' . $b['url'] . ' (' . ($b['umfang'] === self::UMFANG_WEBSITE ? 'ganze Website' : 'nur diese Seite') . '): ' . $b['seiten'] . ' Seite(n), ' . $b['dateien'] . ' Dateien (' . Dateien::groesse((int) $b['bytes']) . '), davon ' . $b['extern_dateien'] . ' von fremden Hosts unter extern/, in ' . $b['dauer_s'] . ' s.';
        $z[] = 'HTML, CSS und JavaScript sind unverändert übernommen; nur Verweise auf übernommene Dateien zeigen jetzt auf die Kopie' . (($b['js_adressen'] ?? 0) > 0 ? ', und ' . $b['js_adressen'] . ' absolute Adresse(n) der eigenen Website in JavaScript (' . $b['js_dateien'] . ' Datei(en)/Seite(n)) sind wurzelrelativ (/pfad), damit Skripte ihre Dateien in der Kopie finden' : '') . '. Formulare, Suche und andere Server-Funktionen sind nur Anzeige ohne Funktion (statische Kopie, so gewollt).' . ($b['formulare'] > 0 ? ' Gefundene Formulare: ' . $b['formulare'] . '.' : '');
        if ($b['links_original'] > 0) {
            $z[] = $b['links_original'] . ' Link(s) auf nicht übernommene Seiten derselben Website zeigen weiter auf das Original.';
        }
        if ($b['links_parameter'] > 0) {
            $z[] = $b['links_parameter'] . ' Link(s) mit Abfrageparametern (Suche, Sortierung, Kommentare) wurden nicht als Seiten übernommen.';
        }
        if ($b['extern_skripte'] !== []) {
            $z[] = 'Fremde Skripte bleiben extern eingebunden (' . count($b['extern_skripte']) . '): ' . implode(', ', array_slice($b['extern_skripte'], 0, 12)) . (count($b['extern_skripte']) > 12 ? ', …' : '');
        }
        if ($b['extern_rahmen'] !== []) {
            $z[] = 'Fremde Einbettungen (iframe) bleiben extern (' . count($b['extern_rahmen']) . '): ' . implode(', ', array_slice($b['extern_rahmen'], 0, 8)) . (count($b['extern_rahmen']) > 8 ? ', …' : '');
        }
        if ($b['nicht_geholt'] !== []) {
            $z[] = 'Nicht geholt (' . count($b['nicht_geholt']) . '): ' . implode('; ', array_slice($b['nicht_geholt'], 0, 10)) . (count($b['nicht_geholt']) > 10 ? '; …' : '');
        }
        if ($b['fehler'] !== []) {
            $z[] = 'Fehler beim Abruf (' . count($b['fehler']) . '): ' . implode('; ', array_slice($b['fehler'], 0, 15)) . (count($b['fehler']) > 15 ? '; …' : '');
        }
        if ($b['browser_ua']) {
            $z[] = 'Der Server hat die Skaldwerk-Kennung abgewiesen; der Abruf lief mit üblicher Browserkennung.';
        }
        if (($b['mitschnitt_seiten'] ?? 0) > 0) {
            $z[] = 'Browser-Mitschnitt: ' . $b['mitschnitt_seiten'] . ' Seite(n) zusätzlich in Chromium geladen und durchgescrollt; ' . $b['mitschnitt_dateien'] . ' Datei(en) (' . Dateien::groesse((int) ($b['mitschnitt_bytes'] ?? 0)) . ') kamen erst durch JavaScript hinzu (Lazy-Loading, nachgeladene Skripte, Stylesheets, Schriften).'
                . (($b['mitschnitt_fremd'] ?? 0) > 0 ? ' ' . $b['mitschnitt_fremd'] . ' fremde Datei(en), die erst Skripte anforderten, blieben draußen' . (! empty($b['mitschnitt_fremd_hosts']) ? ' (' . implode(', ', array_keys((array) $b['mitschnitt_fremd_hosts'])) . ')' : '') . ' – die Skripte laden sie weiter von dort.' : '');
        }
        if (! empty($b['mitschnitt_fehler'])) {
            $z[] = 'Browser-Mitschnitt nicht vollständig (' . count($b['mitschnitt_fehler']) . '): ' . implode('; ', array_slice($b['mitschnitt_fehler'], 0, 5));
        }
        if (! empty($b['abbruch'])) {
            $z[] = 'Abgebrochen: ' . $b['abbruch'];
        }

        return implode("\n", $z);
    }
}
