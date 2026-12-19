<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\ApiFehler;
use App\Libraries\Idempotenz;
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

    /** Aktion idempotent ausführen (Vertrag 2.3), wenn der Aufrufer eine Kennung mitsendet. */
    protected function idempotent(callable $aktion): ResponseInterface
    {
        $schluessel = Idempotenz::schluessel();
        if ($schluessel === null) {
            return $aktion();
        }
        $kid = (string) $this->verwaltung()['kid'];
        $alt = Idempotenz::gespeichert($kid, $schluessel, $this->response);
        if ($alt !== null) {
            return $alt;
        }
        $antwort = $aktion();
        if ($antwort->getStatusCode() < 500) {
            Idempotenz::merken($kid, $schluessel, $antwort);
        }

        return $antwort;
    }

    /** ZIP-Datei ausliefern; DownloadResponse verliert eigene Kopfzeilen, deshalb von Hand. */
    protected function zipAntwort(string $pfad, string $dateiname, string $sha256, bool $danachLoeschen = false): ResponseInterface
    {
        $inhalt = (string) file_get_contents($pfad);
        if ($danachLoeschen) {
            @unlink($pfad);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/zip')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $dateiname . '"')
            ->setHeader('Content-Length', (string) strlen($inhalt))
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('X-Skaldwerk-Sha256', $sha256)
            ->setBody($inhalt);
    }

    protected static function iso(?string $datetime): ?string
    {
        return $datetime === null ? null : Time::parse($datetime)->format(DATE_ATOM);
    }
}
