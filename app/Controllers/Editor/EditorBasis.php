<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Hostweiche;
use App\Libraries\Kontext;
use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use App\Models\SitzungModel;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/** Gemeinsames für den Editor: Sitzung, Webseite, Rechte, Sperre, Schnappschuss nach Änderungen. */
abstract class EditorBasis extends Controller
{
    protected array $sitzung;
    protected array $webseite;
    protected Arbeitsstand $arbeit;
    protected Dateien $dateien;

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->sitzung  = (array) Kontext::$sitzung;
        $this->webseite = (array) Kontext::$webseite;
        $this->arbeit   = new Arbeitsstand($this->webseite);
        $this->dateien  = new Dateien($this->arbeit);
    }

    protected function darf(string $recht): bool
    {
        return SitzungModel::darf($this->sitzung, $recht);
    }

    protected function haeltSperre(): bool
    {
        return (new Sperre())->haelt((int) $this->webseite['id'], 'sitzung', $this->sitzung['id']);
    }

    /** Schreibender Zugriff erlaubt? Sonst Weiterleitung (oder JSON-Fehler) mit Meldung. */
    protected function schreibenErlaubt(string $recht = 'bearbeiten'): ?ResponseInterface
    {
        if (! $this->darf($recht)) {
            return $this->zurueck('Dafür fehlt das Recht „' . $recht . '“.', 'fehler');
        }
        if (! $this->haeltSperre()) {
            return $this->zurueck('Du hältst die Bearbeitung nicht. Erst „Bearbeitung übernehmen“.', 'fehler');
        }
        if ($this->arbeit->kiLaufAktiv()) {
            return $this->zurueck('Ein KI-Auftrag läuft gerade; bitte abwarten.', 'fehler');
        }

        return null;
    }

    /**
     * Antwort nach einer Aktion: Weiterleitung zum Editor mit Meldung – oder, wenn die Anfrage per fetch kam
     * (X-Requested-With), JSON {ok, meldung, datei, csrf, …} (Editor-Modernisierung, 20.12.2026).
     */
    protected function zurueck(string $meldung, string $art = 'ok', ?string $datei = null, array $extra = [], int $status = 0): ResponseInterface
    {
        if ($this->ajax()) {
            return $this->json($art === 'ok', $extra + ['meldung' => $meldung, 'datei' => $datei], $status ?: ($art === 'ok' ? 200 : 400));
        }
        $ziel = Hostweiche::url('/dateien') . ($datei !== null && $datei !== '' ? '?datei=' . rawurlencode($datei) : '');

        return redirect()->to($ziel)->with('meldung', $meldung)->with('meldung_art', $art);
    }

    /** Kam die Anfrage per fetch aus dem Editor? */
    protected function ajax(): bool
    {
        return strtolower((string) $this->request->getHeaderLine('X-Requested-With')) === 'xmlhttprequest';
    }

    /** JSON-Antwort mit frischem CSRF-Token (das Token wechselt nach jedem POST) */
    protected function json(bool $ok, array $daten = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setHeader('Cache-Control', 'no-store')
            ->setJSON(['ok' => $ok, 'csrf' => [csrf_token() => csrf_hash()]] + $daten);
    }

    protected function akteur(): array
    {
        return ['typ' => 'sitzung', 'id' => (string) $this->sitzung['benutzer_id'], 'name' => (string) $this->sitzung['benutzer_name']];
    }

    /** Nach einer Änderung: Schnappschuss + Logeintrag */
    protected function festhalten(string $aktion, string $bemerkung, array $details = []): int
    {
        $id = $this->arbeit->schnappschuss($this->akteur(), $aktion, $bemerkung);
        Protokoll::schreiben((int) $this->webseite['id'], $aktion, ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], $details + ['sitzung_id' => $this->sitzung['id']], ['schnappschuss_nachher' => $id, 'dateien' => json_encode(array_values(array_filter([$details['pfad'] ?? null, $details['nach'] ?? null])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        (new Sperre())->beruehren((int) $this->webseite['id'], 'sitzung', $this->sitzung['id']);

        return $id;
    }

    /** Pfad aus der Anfrage prüfen; null bei Fehler */
    protected function pfad(string $feld, bool $post = true): ?string
    {
        $roh = $post ? $this->request->getPost($feld) : $this->request->getGet($feld);

        return Dateien::normalisieren((string) $roh);
    }
}
