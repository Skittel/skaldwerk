<?php

declare(strict_types=1);

namespace App\Controllers\Api\Bearbeitung;

use App\Libraries\ApiZugaenge;
use App\Libraries\Arbeitsstand;
use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/** Verlauf und Rückgängig (Vertrag 11.2) */
class SchnappschuesseApi extends BearbeitungController
{
    public function liste(): ResponseInterface
    {
        $zeilen = db_connect()->table('schnappschuesse')->select('id, kennung, zeit, akteur_typ, akteur_name, aktion, bemerkung, zusammenfassung, dateien, bytes, manifest')->where('webseite_id', $this->webseite['id'])->orderBy('id', 'DESC')->limit(101)->get()->getResultArray();
        $aus = [];
        for ($i = 0; $i < min(100, count($zeilen)); $i++) {
            $vorher = isset($zeilen[$i + 1]) ? (array) json_decode((string) $zeilen[$i + 1]['manifest'], true) : [];
            $d = Arbeitsstand::unterschied($vorher, (array) json_decode((string) $zeilen[$i]['manifest'], true));
            $z = $zeilen[$i];
            $aus[] = ['id' => (int) $z['id'], 'zeit' => self::iso($z['zeit']), 'akteur' => ['typ' => $z['akteur_typ'], 'name' => $z['akteur_name']], 'aktion' => $z['aktion'], 'bemerkung' => $z['bemerkung'], 'zusammenfassung' => $z['zusammenfassung'], 'dateien' => (int) $z['dateien'], 'bytes' => (int) $z['bytes'], 'geaendert' => $d];
        }

        return $this->response->setJSON(['schnappschuesse' => $aus]);
    }

    public function anlegen(): ResponseInterface
    {
        if ($r = $this->schreibenPruefen()) {
            return $r;
        }
        $b = $this->body() ?? [];
        $bemerkung = mb_substr(trim((string) ($b['bemerkung'] ?? '')), 0, 191);
        $id = $this->arbeit->schnappschuss(ApiZugaenge::schnappschussAkteur($this->zugang), 'markiert', $bemerkung ?: 'Von Hand angelegt');
        Protokoll::schreiben((int) $this->webseite['id'], 'schnappschuss', ApiZugaenge::akteur($this->zugang), ['bemerkung' => $bemerkung, 'api' => true], ['schnappschuss_nachher' => $id]);
        (new Sperre())->beruehren((int) $this->webseite['id'], 'api_zugang', (string) $this->zugang['id']);

        return $this->response->setStatusCode(201)->setJSON(['id' => $id]);
    }

    public function zurueck(string $id): ResponseInterface
    {
        if ($r = $this->schreibenPruefen()) {
            return $r;
        }
        $z = db_connect()->table('schnappschuesse')->where('id', (int) $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($z === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Schnappschuss unbekannt.');
        }
        try {
            $neu = $this->arbeit->wiederherstellen((int) $id, ApiZugaenge::schnappschussAkteur($this->zugang));
        } catch (RuntimeException $e) {
            return $this->fehler(500, 'fehler', $e->getMessage());
        }
        Protokoll::schreiben((int) $this->webseite['id'], 'wiederhergestellt', ApiZugaenge::akteur($this->zugang), ['schnappschuss' => (int) $id, 'zeit' => $z['zeit'], 'api' => true], ['schnappschuss_vorher' => (int) $id, 'schnappschuss_nachher' => $neu]);
        (new Sperre())->beruehren((int) $this->webseite['id'], 'api_zugang', (string) $this->zugang['id']);

        return $this->response->setJSON(['zurueck_auf' => (int) $id, 'neuer_schnappschuss' => $neu]);
    }
}
