<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use RuntimeException;

/**
 * Lädt eine öffentlich erreichbare Mediendatei (Bild, Video, Audio, PDF, Schrift) für das
 * Modell herunter (Stefan, 20.12.2026: „alle bilder und medien, die öffentlich im internet
 * verfügbar sind, einbinden/abrufen können“). Ob ein Medium verwendet werden darf, entscheidet
 * die Person am Editor – hier wird nur dafür gesorgt, dass der Abruf das System nicht erreicht:
 * nur http(s), nur öffentliche Adressen (keine privaten, Loopback-, Link-local- oder
 * reservierten Bereiche, auch nicht über Weiterleitungen), DNS-Ergebnis wird an curl gepinnt,
 * Größe und Zeit sind begrenzt, HTML und Skripte werden abgewiesen.
 */
final class Abruf
{
    private const MEDIEN = ['image/', 'video/', 'audio/', 'font/', 'application/pdf', 'application/font-woff', 'application/font-woff2', 'application/x-font-', 'application/vnd.ms-fontobject', 'application/octet-stream'];

    private const ENDUNG_JE_TYP = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif', 'image/svg+xml' => 'svg', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico', 'image/bmp' => 'bmp',
        'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/ogg' => 'ogv', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg', 'audio/wav' => 'wav', 'audio/mp4' => 'm4a',
        'application/pdf' => 'pdf', 'font/woff2' => 'woff2', 'font/woff' => 'woff', 'font/ttf' => 'ttf', 'font/otf' => 'otf', 'application/font-woff' => 'woff', 'application/font-woff2' => 'woff2',
    ];

    /**
     * @return array{bytes: string, typ: string, endung: string, url: string} Inhalt, Content-Type, passende Endung, endgültige URL
     */
    public static function holen(string $url, int $maxBytes, int $sekunden = 30): array
    {
        $url = trim($url);

        for ($sprung = 0; $sprung <= 4; $sprung++) {
            $teile = parse_url($url);
            if (! is_array($teile) || ! in_array(strtolower((string) ($teile['scheme'] ?? '')), ['http', 'https'], true) || empty($teile['host'])) {
                throw new RuntimeException('Nur http(s)-Adressen mit Hostnamen sind erlaubt: ' . $url);
            }
            if (isset($teile['user']) || isset($teile['pass'])) {
                throw new RuntimeException('Adressen mit Zugangsdaten sind nicht erlaubt.');
            }
            $host = strtolower(trim($teile['host'], '[]'));
            $ip   = self::oeffentlicheAdresse($host);
            $port = (int) ($teile['port'] ?? ($teile['scheme'] === 'https' ? 443 : 80));
            if (! in_array($port, [80, 443, 8080, 8443], true)) {
                throw new RuntimeException('Port ' . $port . ' ist nicht erlaubt.');
            }

            $kopf   = [];
            $daten  = '';
            $zuGross = false;
            $c = curl_init($url);
            curl_setopt_array($c, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => $sekunden,
                CURLOPT_RESOLVE        => [$host . ':' . $port . ':' . $ip],
                CURLOPT_USERAGENT      => 'Skaldwerk-Medienabruf/1.0 (+https://github.com/Skittel/skaldwerk)',
                CURLOPT_HTTPHEADER     => ['Accept: image/*,video/*,audio/*,application/pdf,font/*,*/*;q=0.5'],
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
                $url = self::absolut($kopf['location'], $url);
                continue;
            }
            if ($status !== 200) {
                throw new RuntimeException('Abruf fehlgeschlagen: HTTP ' . $status . ($fehler !== '' ? ' (' . $fehler . ')' : '') . ' für ' . $url);
            }

            $typ = strtolower(trim(explode(';', (string) ($kopf['content-type'] ?? ''))[0]));
            if ($typ === '' || ! self::istMedium($typ)) {
                throw new RuntimeException('Kein Medium, sondern ' . ($typ ?: 'unbekannter Typ') . ' – Seiten liest web_fetch, Skripte und Seiten werden nicht übernommen.');
            }
            if ($daten === '') {
                throw new RuntimeException('Leere Antwort von ' . $url);
            }

            return ['bytes' => $daten, 'typ' => $typ, 'endung' => self::ENDUNG_JE_TYP[$typ] ?? strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)), 'url' => $url];
        }

        throw new RuntimeException('Zu viele Weiterleitungen.');
    }

    /** Hostname auflösen und prüfen, dass alle Adressen öffentlich sind; gibt die erste zurück. */
    private static function oeffentlicheAdresse(string $host): string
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

    private static function absolut(string $ziel, string $basis): string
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
