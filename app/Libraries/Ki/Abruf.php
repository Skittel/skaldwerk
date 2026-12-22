<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use RuntimeException;

/**
 * Lädt öffentlich erreichbare Dateien herunter, ohne dass der Abruf das System erreichen kann:
 * nur http(s), nur öffentliche Adressen (keine privaten, Loopback-, Link-local- oder reservierten
 * Bereiche, auch nicht über Weiterleitungen), DNS-Ergebnis wird an curl gepinnt, Größe und Zeit
 * sind begrenzt.
 *
 * holen(): Mediendatei (Bild, Video, Audio, PDF, Schrift) für medium_herunterladen (Stefan,
 * 20.12.2026: „alle bilder und medien, die öffentlich im internet verfügbar sind, einbinden/abrufen
 * können“); HTML und Skripte werden abgewiesen. Ob ein Medium verwendet werden darf, entscheidet die
 * Person am Editor.
 *
 * abrufen(): derselbe Abruf ohne Typfilter für die Website-Übernahme (Stefan, 22.12.2026) – liefert
 * auch HTML, CSS und JavaScript roh und gibt HTTP-Fehler als Status zurück statt als Ausnahme.
 */
final class Abruf
{
    private const MEDIEN = ['image/', 'video/', 'audio/', 'font/', 'application/pdf', 'application/font-woff', 'application/font-woff2', 'application/x-font-', 'application/vnd.ms-fontobject', 'application/octet-stream'];

    public const ENDUNG_JE_TYP = [
        'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif', 'image/svg+xml' => 'svg', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico', 'image/bmp' => 'bmp',
        'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/ogg' => 'ogv', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg', 'audio/wav' => 'wav', 'audio/mp4' => 'm4a',
        'application/pdf' => 'pdf', 'font/woff2' => 'woff2', 'font/woff' => 'woff', 'font/ttf' => 'ttf', 'font/otf' => 'otf', 'application/font-woff' => 'woff', 'application/font-woff2' => 'woff2',
        'application/x-font-ttf' => 'ttf', 'application/x-font-woff' => 'woff', 'application/x-font-woff2' => 'woff2', 'application/vnd.ms-fontobject' => 'eot', 'application/font-sfnt' => 'ttf',
        'text/html' => 'html', 'application/xhtml+xml' => 'html', 'text/css' => 'css', 'text/javascript' => 'js', 'application/javascript' => 'js', 'application/x-javascript' => 'js', 'application/ecmascript' => 'js',
        'application/json' => 'json', 'application/ld+json' => 'json', 'application/manifest+json' => 'webmanifest', 'text/plain' => 'txt', 'text/xml' => 'xml', 'application/xml' => 'xml', 'application/rss+xml' => 'xml', 'text/vtt' => 'vtt',
    ];

    public const UA = 'Skaldwerk-Abruf/1.0 (+https://github.com/Skittel/skaldwerk)';

    /**
     * @return array{bytes: string, typ: string, endung: string, url: string} Inhalt, Content-Type, passende Endung, endgültige URL
     */
    public static function holen(string $url, int $maxBytes, int $sekunden = 30): array
    {
        $erg = self::abrufen($url, $maxBytes, $sekunden, ['Accept: image/*,video/*,audio/*,application/pdf,font/*,*/*;q=0.5']);
        if ($erg['status'] !== 200) {
            throw new RuntimeException('Abruf fehlgeschlagen: HTTP ' . $erg['status'] . ($erg['fehler'] !== '' ? ' (' . $erg['fehler'] . ')' : '') . ' für ' . $erg['url']);
        }
        if ($erg['typ'] === '' || ! self::istMedium($erg['typ'])) {
            throw new RuntimeException('Kein Medium, sondern ' . ($erg['typ'] ?: 'unbekannter Typ') . ' – Seiten liest web_fetch, Skripte und Seiten werden nicht übernommen.');
        }
        if ($erg['bytes'] === '') {
            throw new RuntimeException('Leere Antwort von ' . $erg['url']);
        }

        return ['bytes' => $erg['bytes'], 'typ' => $erg['typ'], 'endung' => self::endungFuer($erg['typ'], $erg['url']), 'url' => $erg['url']];
    }

    /**
     * Allgemeiner Abruf mit denselben Schutzregeln, aber ohne Typfilter. Weiterleitungen werden bis
     * 5-mal gefolgt, jede Zieladresse wird neu geprüft. Ungültige oder nicht öffentliche Adressen und
     * zu große Antworten lösen eine RuntimeException aus; HTTP-Fehler kommen als Status zurück.
     *
     * @param  string[] $kopfzeilen zusätzliche Anfragekopfzeilen (z. B. Accept)
     * @return array{status: int, bytes: string, typ: string, kopf: array<string, string>, url: string, fehler: string}
     */
    public static function abrufen(string $url, int $maxBytes, int $sekunden = 30, array $kopfzeilen = [], ?string $userAgent = null): array
    {
        $url = trim($url);

        for ($sprung = 0; $sprung <= 5; $sprung++) {
            $teile = parse_url($url);
            if (! is_array($teile) || ! in_array(strtolower((string) ($teile['scheme'] ?? '')), ['http', 'https'], true) || empty($teile['host'])) {
                throw new RuntimeException('Nur http(s)-Adressen mit Hostnamen sind erlaubt: ' . $url);
            }
            if (isset($teile['user']) || isset($teile['pass'])) {
                throw new RuntimeException('Adressen mit Zugangsdaten sind nicht erlaubt.');
            }
            $host = strtolower(trim($teile['host'], '[]'));
            $ip   = self::oeffentlicheAdresse($host);
            $port = (int) ($teile['port'] ?? (strtolower($teile['scheme']) === 'https' ? 443 : 80));
            if (! in_array($port, [80, 443, 8080, 8443], true)) {
                throw new RuntimeException('Port ' . $port . ' ist nicht erlaubt.');
            }

            $kopf    = [];
            $daten   = '';
            $zuGross = false;
            $c = curl_init($url);
            curl_setopt_array($c, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => $sekunden,
                CURLOPT_RESOLVE        => [$host . ':' . $port . ':' . $ip],
                CURLOPT_USERAGENT      => $userAgent ?? self::UA,
                CURLOPT_HTTPHEADER     => $kopfzeilen,
                CURLOPT_ENCODING       => '', // gzip/br annehmen, curl entpackt
                CURLOPT_HEADERFUNCTION => static function ($c, string $zeile) use (&$kopf): int {
                    if (str_contains($zeile, ':')) {
                        [$k, $v] = explode(':', $zeile, 2);
                        $kopf[strtolower(trim($k))] = trim($v);
                    }

                    return strlen($zeile);
                },
                CURLOPT_WRITEFUNCTION => static function ($c, string $stueck) use (&$daten, &$zuGross, $maxBytes): int {
                    $daten .= $stueck;
                    if (strlen($daten) > $maxBytes) {
                        $zuGross = true;

                        return 0; // bricht die Übertragung ab
                    }

                    return strlen($stueck);
                },
            ]);
            curl_exec($c);
            $status = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            $fehler = curl_error($c);
            curl_close($c);

            if ($zuGross) {
                throw new RuntimeException('Datei größer als ' . round($maxBytes / 1048576) . ' MB – nicht geladen.');
            }
            if (in_array($status, [301, 302, 303, 307, 308], true) && isset($kopf['location'])) {
                $url  = self::absolut($kopf['location'], $url);
                $kopf = [];
                continue;
            }
            $typ = strtolower(trim(explode(';', (string) ($kopf['content-type'] ?? ''))[0]));

            return ['status' => $status, 'bytes' => $daten, 'typ' => $typ, 'kopf' => $kopf, 'url' => $url, 'fehler' => $fehler];
        }

        throw new RuntimeException('Zu viele Weiterleitungen.');
    }

    /** Dateiendung zu einem Content-Type; sonst die Endung aus dem URL-Pfad */
    public static function endungFuer(string $typ, string $url): string
    {
        return self::ENDUNG_JE_TYP[$typ] ?? strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    }

    /** Hostname auflösen und prüfen, dass alle Adressen öffentlich sind; gibt die erste zurück. */
    /** @var array<string, array{ip: string, bis: int}> aufgelöste Hosts, 10 Minuten gültig (Übernahme holt hunderte Dateien je Host) */
    private static array $dns = [];

    private static function oeffentlicheAdresse(string $host): string
    {
        if (isset(self::$dns[$host]) && self::$dns[$host]['bis'] > time()) {
            return self::$dns[$host]['ip'];
        }
        $ip = self::oeffentlicheAdresseAufloesen($host);
        self::$dns[$host] = ['ip' => $ip, 'bis' => time() + 600];

        return $ip;
    }

    private static function oeffentlicheAdresseAufloesen(string $host): string
    {
        $adressen = [];
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $adressen[] = $host;
        } else {
            foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $r) {
                if (! empty($r['ip'])) {
                    $adressen[] = $r['ip'];
                } elseif (! empty($r['ipv6'])) {
                    $adressen[] = $r['ipv6'];
                }
            }
        }
        if ($adressen === []) {
            throw new RuntimeException('Hostname nicht auflösbar: ' . $host);
        }
        foreach ($adressen as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
                || str_starts_with($ip, '169.254.') || preg_match('/^fe[89ab][0-9a-f]:/i', $ip) || str_starts_with(strtolower($ip), '::ffff:')) {
                throw new RuntimeException('Adresse ' . $host . ' zeigt auf ein nicht öffentliches Netz – nicht erlaubt.');
            }
        }

        return $adressen[0];
    }

    public static function istMedium(string $typ): bool
    {
        foreach (self::MEDIEN as $m) {
            if (str_starts_with($typ, $m)) {
                return true;
            }
        }

        return false;
    }

    public static function absolut(string $ziel, string $basis): string
    {
        if (preg_match('#^https?://#i', $ziel)) {
            return $ziel;
        }
        $b = parse_url($basis);
        $wurzel = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($ziel, '//')) {
            return $b['scheme'] . ':' . $ziel;
        }
        if (str_starts_with($ziel, '/')) {
            return $wurzel . $ziel;
        }

        return $wurzel . rtrim(dirname((string) ($b['path'] ?? '/')), '/') . '/' . $ziel;
    }
}
