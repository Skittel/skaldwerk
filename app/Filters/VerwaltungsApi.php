<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\ApiFehler;
use App\Libraries\Signatur;
use App\Models\VerwaltungModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Absicherung der Verwaltungs-API (Vertrag 2): IP-Filter vor allem anderen, dann Kid, Zeit, Nonce, Signatur.
 * Bei Erfolg steht die Verwaltung unter $request->verwaltung (array der Tabellenzeile).
 */
class VerwaltungsApi implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        /** @var IncomingRequest $request */
        $response = service('response');
        $cfg      = config('Skaldwerk');
        $kid      = (string) $request->getHeaderLine('X-Skaldwerk-Kid');
        $zeit     = (string) $request->getHeaderLine('X-Skaldwerk-Zeit');
        $nonce    = strtolower((string) $request->getHeaderLine('X-Skaldwerk-Nonce'));
        $sig      = (string) $request->getHeaderLine('X-Skaldwerk-Signatur');

        $verwaltung = $kid === '' ? null : (new VerwaltungModel())->where('kid', $kid)->where('aktiv', 1)->first();
        if ($verwaltung === null) {
            return ApiFehler::antwort($response, 403, 'kid', 'Schlüsselkennung unbekannt oder gesperrt.');
        }

        $ipListe = json_decode((string) ($verwaltung['ip_liste'] ?? '[]'), true) ?: [];
        if ($ipListe !== [] && ! self::ipErlaubt($request->getIPAddress(), $ipListe)) {
            return ApiFehler::antwort($response, 403, 'ip', 'Absender nicht erlaubt.');
        }

        if (! ctype_digit($zeit) || abs(time() - (int) $zeit) > $cfg->signaturToleranzS) {
            return ApiFehler::antwort($response, 401, 'zeit', 'Zeitstempel fehlt oder weicht mehr als ' . $cfg->signaturToleranzS . ' s ab.');
        }
        if (! preg_match('/^[0-9a-f]{32}$/', $nonce)) {
            return ApiFehler::antwort($response, 401, 'nonce', 'Nonce fehlt oder hat nicht 16 Bytes hex.');
        }

        $db = db_connect();
        $db->table('nonces')->where('zeit <', Time::now()->subSeconds($cfg->nonceMerkenS)->toDateTimeString())->delete();
        if ($db->table('nonces')->where('nonce', $nonce)->countAllResults() > 0) {
            return ApiFehler::antwort($response, 401, 'nonce_wiederholt', 'Nonce wurde bereits verwendet.');
        }

        // Pfad und Query genau so, wie der Aufrufer sie gesendet hat (nicht der von CI umgeschriebene Pfad mit index.php)
        $pfadMitQuery = (string) $request->getServer('REQUEST_URI');
        if ($pfadMitQuery === '' || $pfadMitQuery[0] !== '/') {
            $pfadMitQuery = '/' . ltrim($pfadMitQuery, '/');
        }
        $kanonisch = Signatur::kanonisch($request->getMethod(), $pfadMitQuery, $zeit, $nonce, (string) $request->getBody());

        if (! Signatur::pruefen($kanonisch, $sig, (string) $verwaltung['public_key'])) {
            return ApiFehler::antwort($response, 401, 'signatur', 'Signatur ungültig.');
        }

        $db->table('nonces')->insert(['nonce' => $nonce, 'kid' => $kid, 'zeit' => Time::now()->toDateTimeString()]);
        \App\Libraries\Kontext::$verwaltung = $verwaltung;

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /** IPv4/IPv6, einzeln oder als Netz (CIDR). */
    public static function ipErlaubt(string $ip, array $liste): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($liste as $eintrag) {
            $eintrag = trim((string) $eintrag);
            if ($eintrag === '') {
                continue;
            }
            [$netz, $bits] = array_pad(explode('/', $eintrag, 2), 2, null);
            $netzBin = @inet_pton($netz);
            if ($netzBin === false || strlen($netzBin) !== strlen($bin)) {
                continue;
            }
            $bits = $bits === null ? strlen($bin) * 8 : (int) $bits;
            $ganz = intdiv($bits, 8);
            $rest = $bits % 8;
            if (substr($bin, 0, $ganz) !== substr($netzBin, 0, $ganz)) {
                continue;
            }
            if ($rest === 0 || ((ord($bin[$ganz]) ^ ord($netzBin[$ganz])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return true;
            }
        }

        return false;
    }
}
