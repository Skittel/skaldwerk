<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\ApiFehler;
use App\Libraries\ApiZugaenge;
use App\Libraries\Kontext;
use App\Models\WebseiteModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Bearbeitungs-API auf dem Editorhost (Vertrag 11.2/11.3): Bearer-Token → Zugang, Webseite zum Host,
 * IP-Liste, heute aktiviert?, höchstens 300 Aufrufe je Minute.
 */
class BearbeitungsApi implements FilterInterface
{
    public const AUFRUFE_JE_MINUTE = 300;

    public function before(RequestInterface $request, $arguments = null)
    {
        $response = service('response');
        $w = (new WebseiteModel())->where('kennung', Kontext::$host?->kennung ?? '')->first();
        if ($w === null || $w['geloescht_am'] !== null) {
            return ApiFehler::antwort($response, 404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        $auth = (string) $request->getHeaderLine('Authorization');
        $token = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : '';
        $z = $token === '' ? null : ApiZugaenge::zuToken($token);
        if ($z === null || (int) $z['webseite_id'] !== (int) $w['id']) {
            return ApiFehler::antwort($response, 401, 'token_ungueltig', 'Token unbekannt oder gelöscht. Kopfzeile: Authorization: Bearer sw_…');
        }
        $ips = (array) json_decode((string) ($z['ip_liste'] ?? '[]'), true);
        if ($ips !== [] && ! VerwaltungsApi::ipErlaubt($request->getIPAddress(), $ips)) {
            return ApiFehler::antwort($response, 403, 'ip', 'Absender ' . $request->getIPAddress() . ' steht nicht in der IP-Liste dieses Zugangs.');
        }
        if (! ApiZugaenge::aktiv($z)) {
            return ApiFehler::antwort($response, 401, 'zugang_inaktiv', 'Bitte den API-Zugang „' . $z['bemerkung'] . '“ in Skaldwerk unter Zugänge für heute aktivieren.');
        }
        $schluessel = 'bapi_' . $z['id'] . '_' . intdiv(time(), 60);
        $n = cache()->increment($schluessel);
        if ($n === false) {
            cache()->save($schluessel, 1, 120);
            $n = 1;
        }
        if ($n > self::AUFRUFE_JE_MINUTE) {
            return ApiFehler::antwort($response->setHeader('Retry-After', '30'), 429, 'zu_viele_aufrufe', 'Mehr als ' . self::AUFRUFE_JE_MINUTE . ' Aufrufe je Minute.');
        }
        if ($z['zuletzt_benutzt'] === null || Time::parse($z['zuletzt_benutzt'])->addMinutes(1)->isBefore(Time::now())) {
            db_connect()->table('api_zugaenge')->where('id', $z['id'])->update(['zuletzt_benutzt' => Time::now()->toDateTimeString()]);
        }
        Kontext::$zugang   = $z;
        Kontext::$webseite = $w;

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
