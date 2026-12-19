<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\Kundenvorschau;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Kundenvorschau-Links einsehen und widerrufen (ausgegeben werden sie nur im Editor). */
class Vorschauen extends ApiController
{
    public function liste(string $kennung): ResponseInterface
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        $nur = (string) $this->request->getGet('gueltig') === '1';

        return $this->response->setJSON(['vorschauen' => array_map(static fn (array $v) => Kundenvorschau::darstellen($v, $w), Kundenvorschau::liste((int) $w['id'], $nur))]);
    }

    public function widerrufen(string $id): ResponseInterface
    {
        $v = db_connect()->table('vorschauen')->where('id', (int) $id)->where('art', 'kunde')->get()->getRowArray();
        $w = $v === null ? null : (new WebseiteModel())->where('id', $v['webseite_id'])->where('verwaltung_id', $this->verwaltung()['id'])->first();
        if ($v === null || $w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Vorschau unbekannt.');
        }
        if ($v['widerrufen_am'] === null) {
            Kundenvorschau::widerrufen($v, $w, ['id' => null, 'name' => 'Verwaltung ' . $this->verwaltung()['kid']], 'verwaltung');
        }

        return $this->response->setStatusCode(204);
    }
}
