<?php

declare(strict_types=1);

namespace App\Controllers\Api\Bearbeitung;

use App\Controllers\Api\V1\Log;
use App\Libraries\ApiZugaenge;
use App\Libraries\Hostweiche;
use App\Libraries\Ki\Kosten;
use App\Libraries\Sperre;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** GET /webseite, /vorschau, /log */
class WebseiteApi extends BearbeitungController
{
    public function lesen(): ResponseInterface
    {
        $stand = Kosten::limitStand($this->webseite);
        $sperre = (new Sperre())->lesen((int) $this->webseite['id']);

        return $this->response->setJSON([
            'kennung' => $this->webseite['kennung'], 'name' => $this->webseite['name'], 'sprache' => $this->webseite['sprache'] ?? 'de',
            'stilprofil' => $this->webseite['stilprofil'] ?? null,
            'bearbeitung' => ['art' => $sperre['art'], 'inhaber' => $sperre['inhaber'], 'eigene' => $sperre['art'] === 'api_zugang' && $sperre['inhaber_id'] === (string) $this->zugang['id'], 'bis' => $sperre['bis']],
            'zugang' => ['id' => (int) $this->zugang['id'], 'bemerkung' => $this->zugang['bemerkung'], 'rechte' => ApiZugaenge::rechte($this->zugang), 'aktiv_bis' => self::iso($this->zugang['aktiv_bis'])],
            'limit' => ['limit_monat_cent' => $stand['limit'], 'monat_verbraucht_cent' => $stand['verbraucht'], 'frei_cent' => $stand['frei'], 'erschoepft' => $stand['erschoepft'], 'reset' => $stand['reset']],
            'ki_lauf_aktiv' => $this->arbeit->kiLaufAktiv(),
            'vorschau_url' => $this->vorschauUrl(),
            'kennzahlen' => $this->arbeit->kennzahlen(),
        ]);
    }

    public function vorschau(): ResponseInterface
    {
        return $this->response->setJSON(['url' => $this->vorschauUrl(), 'gueltig_bis' => self::iso($this->zugang['aktiv_bis']), 'hinweis' => 'Ohne Cookie abrufbar, nur solange der Zugang aktiv ist. Pfade wie auf der Webseite: url + "ueber-uns.html".']);
    }

    public function log(): ResponseInterface
    {
        $q = db_connect()->table('log')->where('webseite_id', $this->webseite['id']);
        $seit = (string) $this->request->getGet('seit');
        if ($seit !== '') {
            try {
                $q->where('zeit >=', Time::parse($seit)->toDateTimeString());
            } catch (\Throwable) {
                return $this->fehler(422, 'ungueltig', 'seit muss ein Datum oder Zeitpunkt sein.');
            }
        }
        $zeilen = $q->orderBy('id', 'DESC')->limit(200)->get()->getResultArray();

        return $this->response->setJSON(['eintraege' => array_map([Log::class, 'eintrag'], $zeilen)]);
    }

    private function vorschauUrl(): ?string
    {
        $v = db_connect()->table('vorschauen')->where('zugang_id', $this->zugang['id'])->where('widerrufen_am', null)->where('gueltig_bis >', Time::now()->toDateTimeString())->get()->getRowArray();
        if ($v === null) {
            $v = ['zufall' => Hostweiche::zufall()];
            db_connect()->table('vorschauen')->insert(['webseite_id' => $this->webseite['id'], 'zufall' => $v['zufall'], 'art' => 'api', 'zugang_id' => $this->zugang['id'], 'ausgegeben_von' => ApiZugaenge::anzeigename($this->zugang), 'gueltig_bis' => $this->zugang['aktiv_bis'], 'created_at' => Time::now()->toDateTimeString()]);
        }

        return 'https://' . $v['zufall'] . '-' . $this->webseite['kennung'] . '.' . config('Skaldwerk')->domain . '/';
    }
}
