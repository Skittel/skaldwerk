<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use CodeIgniter\HTTP\ResponseInterface;

/** Vertrag 7: prüft IP-Filter und Signatur in einem Schritt. */
class Ping extends ApiController
{
    public function index(): ResponseInterface
    {
        $zeitVerwaltung = (int) $this->request->getHeaderLine('X-Skaldwerk-Zeit');

        return $this->response->setJSON([
            'verwaltung'   => $this->verwaltung()['name'],
            'zeit'         => date(DATE_ATOM),
            'version'      => SKALDWERK_VERSION,
            'abweichung_s' => time() - $zeitVerwaltung,
        ]);
    }
}
