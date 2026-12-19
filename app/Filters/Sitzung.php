<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Hostweiche;
use App\Libraries\Kontext;
use App\Libraries\Sperre;
use App\Models\SitzungModel;
use App\Models\WebseiteModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Editor-Host: Sitzung aus dem Cookie __Host-skaldwerk lesen (Vertrag 4.1), Webseite zur Kennung des Hosts
 * prüfen, Aktivität vermerken. Ohne gültige Sitzung → Hinweisseite „beendet“.
 */
class Sitzung implements FilterInterface
{
    public const COOKIE = '__Host-skaldwerk';

    public function before(RequestInterface $request, $arguments = null)
    {
        $wert = (string) ($request->getCookie(self::COOKIE) ?? '');
        $s    = $wert === '' ? null : (new SitzungModel())->zuCookie($wert);
        $w    = $s === null ? null : (new WebseiteModel())->find($s['webseite_id']);
        if ($s === null || $w === null || $w['geloescht_am'] !== null || $w['kennung'] !== (Kontext::$host?->kennung ?? '')) {
            return redirect()->to(Hostweiche::url('/beendet'));
        }
        // Aktivität höchstens einmal je Minute schreiben
        if ($s['zuletzt_aktiv'] === null || Time::parse($s['zuletzt_aktiv'])->addMinutes(1)->isBefore(Time::now())) {
            (new SitzungModel())->update($s['id'], ['zuletzt_aktiv' => Time::now()->toDateTimeString()]);
            (new Sperre())->beruehren((int) $w['id'], 'sitzung', $s['id']);
        }
        Kontext::$sitzung  = $s;
        Kontext::$webseite = $w;

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
