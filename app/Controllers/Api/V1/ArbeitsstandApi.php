<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\Arbeitsstand;
use App\Libraries\Protokoll;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Vertrag 3.1 / 3.2: Arbeitsstand als ZIP setzen und abholen. */
class ArbeitsstandApi extends ApiController
{
    public function setzen(string $kennung): ResponseInterface
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        if ($w['geloescht_am'] !== null) {
            return $this->fehler(409, 'geloescht', 'Webseite ist gelöscht (Frist läuft).');
        }
        $arbeit = new Arbeitsstand($w);
        if ($arbeit->kiLaufAktiv()) {
            return $this->fehler(409, 'ki_lauf_aktiv', 'Ein KI-Lauf läuft noch.');
        }
        $body = (string) $this->request->getBody();
        if ($body === '' || substr($body, 0, 2) !== 'PK') {
            return $this->fehler(422, 'ungueltig', 'Body muss ein ZIP sein (application/zip).');
        }
        if (strlen($body) > Arbeitsstand::MAX_BYTES) {
            return $this->fehler(413, 'zu_gross', 'Paket größer als 200 MB.');
        }
        $tmp = tempnam(WRITEPATH . 'uploads', 'zip');
        file_put_contents($tmp, $body);
        try {
            $fehler = $arbeit->ausZipErsetzen($tmp);
        } finally {
            @unlink($tmp);
        }
        if ($fehler !== []) {
            return $this->fehler(422, 'ungueltig', 'Paket abgelehnt.', ['zip' => implode(' ', $fehler)]);
        }
        $id = $arbeit->schnappschuss(['typ' => 'verwaltung', 'id' => (string) $this->verwaltung()['kid'], 'name' => $this->verwaltung()['name']], 'arbeitsstand_gesetzt', 'Arbeitsstand per API ersetzt');
        $kennzahlen = $arbeit->kennzahlen();
        Protokoll::schreiben((int) $w['id'], 'arbeitsstand_gesetzt', ['name' => $this->verwaltung()['name']], ['dateien' => $kennzahlen['dateien'], 'bytes' => $kennzahlen['bytes']], ['schnappschuss_nachher' => $id]);

        return $this->response->setJSON(['arbeitsstand' => $kennzahlen, 'warnungen' => $arbeit->warnungen($arbeit->manifest($id))]);
    }

    public function abholen(string $kennung): ResponseInterface
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        $arbeit = new Arbeitsstand($w);
        $tmp = tempnam(WRITEPATH . 'uploads', 'zip');
        $zip = $arbeit->zipAusArbeit($tmp);

        return $this->zipAntwort($tmp, $w['kennung'] . '-arbeitsstand.zip', $zip['sha256'], true)->setHeader('X-Skaldwerk-Dateien', (string) $zip['dateien']);
    }
}
