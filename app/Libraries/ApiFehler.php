<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\ResponseInterface;

/** Fehlerantworten im Format des Vertrags (7): { "fehler": { "code", "meldung", "felder"? } } */
final class ApiFehler
{
    public static function antwort(ResponseInterface $response, int $status, string $code, string $meldung, ?array $felder = null): ResponseInterface
    {
        $fehler = ['code' => $code, 'meldung' => $meldung];
        if ($felder !== null) {
            $fehler['felder'] = $felder;
        }

        return $response->setStatusCode($status)->setJSON(['fehler' => $fehler]);
    }
}
