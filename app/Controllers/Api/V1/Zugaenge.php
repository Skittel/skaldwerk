<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\ApiZugaenge;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Vertrag 11.1: API-Zugänge einsehen und löschen (Anlegen und Aktivieren nur im Editor). */
class Zugaenge extends ApiController
{
    public function liste(string $kennung): ResponseInterface
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        $zeilen = db_connect()->table('api_zugaenge')->where('webseite_id', $w['id'])->where('geloescht_am', null)->orderBy('id', 'DESC')->get()->getResultArray();

        return $this->response->setJSON(['api_zugaenge' => array_map([ApiZugaenge::class, 'darstellen'], $zeilen)]);
    }

    public function loeschen(string $id): ResponseInterface
    {
        $db = db_connect();
        $z = $db->table('api_zugaenge')->where('id', (int) $id)->where('geloescht_am', null)->get()->getRowArray();
        $w = $z === null ? null : (new WebseiteModel())->where('id', $z['webseite_id'])->where('verwaltung_id', $this->verwaltung()['id'])->first();
        if ($z === null || $w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Zugang unbekannt.');
        }
        ApiZugaenge::loeschen($z, $w, ['id' => null, 'name' => 'Verwaltung ' . $this->verwaltung()['kid']], 'verwaltung');

        return $this->response->setStatusCode(204);
    }
}
