<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Ordnet den HTTP-Host einer Rolle zu (Vertrag: Hostschema):
 *   skaldwerk.site                      → apex     (Startseite, Verwaltungs-API)
 *   api.eu01.skaldwerk.online           → api      (Verwaltungs- und Bearbeitungs-API, Webseite aus dem Token; Config apiHost)
 *   <kennung>.skaldwerk.site            → editor
 *   <zufall>-<kennung>.skaldwerk.site   → vorschau (zufall = xxxx-xxxx)
 *   alles andere                        → fremd
 */
final class Hostweiche
{
    public function __construct(
        public readonly string $art,
        public readonly ?string $kennung = null,
        public readonly ?string $zufall = null,
        public readonly string $host = '',
    ) {
    }

    public static function ermitteln(string $host, ?string $domain = null): self
    {
        $domain = strtolower($domain ?? config('Skaldwerk')->domain);
        $host   = strtolower(trim(explode(':', $host, 2)[0]));
        $api    = strtolower((string) (config('Skaldwerk')->apiHost ?? ''));
        if ($api !== '' && $host === $api) {
            return new self('api', null, null, $host);
        }
        if ($host === '' || $host === $domain) {
            return new self('apex', null, null, $host);
        }
        if (! str_ends_with($host, '.' . $domain)) {
            return new self('fremd', null, null, $host);
        }
        $label = substr($host, 0, -strlen('.' . $domain));
        if (preg_match('/^([a-z0-9]{4}-[a-z0-9]{4})-([a-z][a-z0-9]{2,11})$/', $label, $m)) {
            return new self('vorschau', $m[2], $m[1], $host);
        }
        if (preg_match('/^[a-z][a-z0-9]{2,11}$/', $label)) {
            return new self('editor', $label, null, $host);
        }

        return new self('fremd', null, null, $host);
    }

    /** Absolute URL auf dem aktuellen Host (site_url() zeigt immer auf den Apex) */
    public static function url(string $pfad): string
    {
        $host = Kontext::$host?->host ?: config('Skaldwerk')->domain;

        return 'https://' . $host . '/' . ltrim($pfad, '/');
    }

    /** Absolute URL der APIs: auf dem konfigurierten API-Host, sonst auf dem aktuellen Host */
    public static function apiUrl(string $pfad): string
    {
        $api = (string) (config('Skaldwerk')->apiHost ?? '');

        return $api !== '' ? 'https://' . $api . '/' . ltrim($pfad, '/') : self::url($pfad);
    }

    /** Zufallsteil für Vorschauhosts: xxxx-xxxx aus [a-z0-9] */
    public static function zufall(): string
    {
        $z = '';
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
        for ($i = 0; $i < 8; $i++) {
            $z .= $alphabet[random_int(0, 35)];
        }

        return substr($z, 0, 4) . '-' . substr($z, 4, 4);
    }
}
