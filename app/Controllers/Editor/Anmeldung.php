<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Controllers\Api\V1\Sitzungen;
use App\Filters\Sitzung as SitzungFilter;
use App\Libraries\Hostweiche;
use App\Libraries\Kontext;
use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use App\Models\SitzungModel;
use App\Models\WebseiteModel;
use CodeIgniter\Controller;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Einmal-Anmeldung, Abmeldung und Hinweisseiten des Editors (Vertrag 4.1). */
class Anmeldung extends Controller
{
    public function anmelden(string $schluessel): ResponseInterface
    {
        $kennung = Kontext::$host?->kennung ?? '';
        $w = (new WebseiteModel())->where('kennung', $kennung)->first();
        if ($w === null || $w['geloescht_am'] !== null) {
            return $this->hinweis('Diese Webseite gibt es hier nicht.', null, 404);
        }
        $m = new SitzungModel();
        $s = $m->where('anmelde_hash', hash('sha256', $schluessel))->where('webseite_id', $w['id'])->first();
        if ($s === null) {
            return $this->hinweis('Der Anmeldelink ist ungültig.', null, 404);
        }
        if ($s['angemeldet_am'] !== null || $s['beendet_am'] !== null) {
            return $this->hinweis('Dieser Anmeldelink wurde schon benutzt. Bitte von der Verwaltung aus erneut öffnen.', $s['rueckkehr_url'], 410);
        }
        if (Time::parse($s['anmelde_gueltig_bis'])->isBefore(Time::now())) {
            $m->update($s['id'], ['beendet_am' => Time::now()->toDateTimeString()]);

            return $this->hinweis('Der Anmeldelink ist abgelaufen (5 Minuten). Bitte von der Verwaltung aus erneut öffnen.', $s['rueckkehr_url'], 410);
        }

        $cookie = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $jetzt  = Time::now();
        $ablauf = $jetzt->addMinutes((int) $s['dauer_min']);
        $m->update($s['id'], [
            'cookie_hash'   => hash('sha256', $cookie),
            'anmelde_hash'  => null,
            'angemeldet_am' => $jetzt->toDateTimeString(),
            'zuletzt_aktiv' => $jetzt->toDateTimeString(),
            'laeuft_ab'     => $ablauf->toDateTimeString(),
            'ip'            => $this->request->getIPAddress(),
            'client'        => mb_substr((string) $this->request->getUserAgent(), 0, 255),
        ]);
        $s = $m->find($s['id']);

        // Arbeitsvorschau mit eigenem Zufallshost, gültig wie die Sitzung
        db_connect()->table('vorschauen')->insert([
            'webseite_id' => $w['id'], 'zufall' => Hostweiche::zufall(), 'art' => 'arbeit', 'sitzung_id' => $s['id'],
            'ausgegeben_von' => $s['benutzer_name'], 'gueltig_bis' => $ablauf->toDateTimeString(), 'created_at' => $jetzt->toDateTimeString(),
        ]);
        $sperre = null;
        if (SitzungModel::darf($s, 'bearbeiten')) {
            $sperre = (new Sperre())->erwerben((int) $w['id'], 'sitzung', $s['id'], $s['benutzer_name']) ? 'erworben' : 'belegt';
        }
        Protokoll::schreiben((int) $w['id'], 'anmeldung', ['id' => $s['benutzer_id'], 'name' => $s['benutzer_name']], ['sitzung_id' => $s['id'], 'ip' => $s['ip'], 'sperre' => $sperre]);

        // Cookie an die Weiterleitungsantwort hängen, nicht an $this->response (die wird verworfen)
        return redirect()->to(Hostweiche::url('/start'))->setCookie(new Cookie(SitzungFilter::COOKIE, $cookie, [
            'expires' => $ablauf->getTimestamp(), 'path' => '/', 'domain' => '', 'secure' => true, 'httponly' => true, 'samesite' => Cookie::SAMESITE_LAX, 'prefix' => '',
        ]));
    }

    public function abmelden(): ResponseInterface
    {
        $s = Kontext::$sitzung;
        Sitzungen::sitzungBeenden($s, 'abmelden');
        return redirect()->to($s['rueckkehr_url'] ?: Hostweiche::url('/beendet'))->deleteCookie(SitzungFilter::COOKIE, '', '/');
    }

    public function beendet(): ResponseInterface
    {
        return $this->hinweis('Die Sitzung ist beendet oder abgelaufen. Bitte von der Verwaltung aus erneut öffnen.', null, 403);
    }

    public function unbekannt(): ResponseInterface
    {
        return $this->hinweis('Diese Seite gibt es hier nicht.', null, 404);
    }

    private function hinweis(string $text, ?string $rueckkehr, int $status): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setHeader('X-Robots-Tag', 'noindex')->setBody(view('editor/hinweis', ['text' => $text, 'rueckkehr' => $rueckkehr, 'kennung' => Kontext::$host?->kennung]));
    }
}
