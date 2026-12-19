<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\ApiFehler;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Gemeinsames für die Verwaltungs-API: Verwaltung aus dem Filter, JSON-Body, Fehler, Zeiten. */
abstract class ApiController extends Controller
{
    protected function verwaltung(): array
    {
        return (array) \App\Libraries\Kontext::$verwaltung;
    }

    /** @return array<string,mixed> */
    protected function body(): array
    {
        $roh = (string) $this->request->getBody();
        if (trim($roh) === '') {
            return [];
        }
        $daten = json_decode($roh, true);

        return is_array($daten) ? $daten : ['__ungueltig' => true];
    }

    protected function fehler(int $status, string $code, string $meldung, ?array $felder = null): ResponseInterface
    {
        return ApiFehler::antwort($this->response, $status, $code, $meldung, $felder);
    }

    protected static function iso(?string $datetime): ?string
    {
        return $datetime === null ? null : Time::parse($datetime)->format(DATE_ATOM);
    }
}
