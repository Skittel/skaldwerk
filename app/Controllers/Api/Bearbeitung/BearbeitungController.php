<?php

declare(strict_types=1);

namespace App\Controllers\Api\Bearbeitung;

use App\Libraries\ApiFehler;
use App\Libraries\ApiZugaenge;
use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Kontext;
use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Gemeinsames für die Bearbeitungs-API (Vertrag 11): Zugang, Webseite, Rechte, Sperre, Schnappschuss. */
abstract class BearbeitungController extends Controller
{
    protected array $zugang;
    protected array $webseite;
    protected Arbeitsstand $arbeit;
    protected Dateien $dateien;

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->zugang   = (array) Kontext::$zugang;
        $this->webseite = (array) Kontext::$webseite;
        $this->arbeit   = new Arbeitsstand($this->webseite);
        $this->dateien  = new Dateien($this->arbeit);
    }

    protected function fehler(int $status, string $code, string $meldung, ?array $felder = null): ResponseInterface
    {
        return ApiFehler::antwort($this->response, $status, $code, $meldung, $felder);
    }

    /** @return array<string,mixed>|null null bei ungültigem JSON */
    protected function body(): ?array
    {
        $roh = (string) $this->request->getBody();
        if (trim($roh) === '') {
            return [];
        }
        $d = json_decode($roh, true);

        return is_array($d) ? $d : null;
    }

    protected function darf(string $recht): bool
    {
        return in_array($recht, ApiZugaenge::rechte($this->zugang), true);
    }

    /** Pfad aus Routensegmenten; null, wenn unzulässig */
    protected function pfadAus(array $teile): ?string
    {
        $p = Dateien::normalisieren(rawurldecode(implode('/', $teile)));

        return $p === null || $p === '' ? null : $p;
    }

    /** Schreibender Zugriff: Recht, eigene Sperre, kein KI-Lauf. Antwort = Fehler, null = erlaubt. */
    protected function schreibenPruefen(string $recht = 'bearbeiten'): ?ResponseInterface
    {
        if (! $this->darf($recht)) {
            return $this->fehler(403, 'recht_fehlt', 'Dieser Zugang hat das Recht „' . $recht . '“ nicht.');
        }
        if (! (new Sperre())->haelt((int) $this->webseite['id'], 'api_zugang', (string) $this->zugang['id'])) {
            $s = (new Sperre())->lesen((int) $this->webseite['id']);

            return $this->fehler(409, 'gesperrt', $s['art'] === 'frei' ? 'Der Zugang hält die Bearbeitung nicht mehr; bitte in Skaldwerk erneut aktivieren.' : 'Die Bearbeitung hält gerade ' . $s['inhaber'] . '.');
        }
        if ($this->arbeit->kiLaufAktiv()) {
            return $this->fehler(409, 'ki_lauf_aktiv', 'Ein KI-Lauf läuft; erst abwarten oder abbrechen.');
        }

        return null;
    }

    /** Schnappschuss + Logeintrag nach einer Änderung */
    protected function festhalten(string $aktion, string $bemerkung, array $details = [], array $dateien = []): int
    {
        $id = $this->arbeit->schnappschuss(ApiZugaenge::schnappschussAkteur($this->zugang), $aktion, $bemerkung);
        Protokoll::schreiben((int) $this->webseite['id'], $aktion, ApiZugaenge::akteur($this->zugang), $details + ['api' => true], ['schnappschuss_nachher' => $id, 'dateien' => json_encode(array_values($dateien), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        (new Sperre())->beruehren((int) $this->webseite['id'], 'api_zugang', (string) $this->zugang['id']);

        return $id;
    }

    protected static function iso(?string $t): ?string
    {
        return $t === null ? null : Time::parse($t)->format(DATE_ATOM);
    }
}
