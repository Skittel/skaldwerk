<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\Sperre;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Vertrag 10: Bearbeitungssperre im Notfall lösen. */
class Bearbeitung extends ApiController
{
    public function loesen(string $kennung): ResponseInterface
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        $sperre = new Sperre();
        $vorher = $sperre->lesen((int) $w['id']);
        $sperre->loesen((int) $w['id']);

        return $this->response->setJSON(['geloest' => $vorher['art'] !== 'frei', 'vorher' => $vorher, 'bearbeitung' => $sperre->lesen((int) $w['id'])]);
    }
}
