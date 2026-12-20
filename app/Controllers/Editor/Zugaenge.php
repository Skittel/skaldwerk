<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\ApiZugaenge;
use App\Libraries\Hostweiche;
use App\Libraries\Protokoll;
use App\Filters\VerwaltungsApi;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * API-Zugänge für KI-Agenten und Entwicklungssysteme (Recht api_zugang; UI-Auftrag Phase 6, §45–§51).
 * Eigene Seite mit Karten; Token nur einmal nach Erstellen oder Erneuern sichtbar; Tagesaktivierung bleibt wie bisher.
 */
class Zugaenge extends Editor
{
    public function index(): string
    {
        return view('editor/zugaenge', $this->ansicht() + self::datenFuer($this->webseite, $this->sitzung, $this->darf('api_zugang')));
    }

    /** Daten für die Seite (auch für die Startseiten-Karte nutzbar) */
    public static function datenFuer(array $webseite, array $sitzung, bool $darf): array
    {
        ApiZugaenge::aufraeumen();
        $zeilen = db_connect()->table('api_zugaenge')->where('webseite_id', $webseite['id'])->where('geloescht_am', null)->orderBy('id', 'DESC')->get()->getResultArray();
        $liste = [];
        foreach ($zeilen as $z) {
            $d = ApiZugaenge::darstellen($z);
            $d['anweisung'] = ApiZugaenge::anweisung($z, $webseite);
            $d['ip_text']   = $d['ip_liste'] === [] ? '' : implode(', ', $d['ip_liste']);
            $liste[] = $d;
        }

        return [
            'liste'      => $liste,
            'aktive'     => array_values(array_filter($liste, static fn ($z) => $z['aktiv'])),
            'inaktive'   => array_values(array_filter($liste, static fn ($z) => ! $z['aktiv'])),
            'darf'       => $darf,
            'waehlbar'   => array_values(array_intersect(array_keys(ApiZugaenge::RECHTE_TEXT), array_diff(SitzungModel::rechte($sitzung), ApiZugaenge::NIE))),
            'rechteText' => ApiZugaenge::RECHTE_TEXT,
            'neuesToken' => session()->getFlashdata('neues_token'),
            'anleitung'  => ApiZugaenge::anleitungUrl(),
        ];
    }

    public function anlegen(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $f = $this->felder();
        if (isset($f['fehler'])) {
            return $this->zu($f['fehler'], 'fehler');
        }
        [$token, $hash] = ApiZugaenge::tokenErzeugen();
        $db = db_connect();
        $db->table('api_zugaenge')->insert([
            'webseite_id' => $this->webseite['id'], 'bemerkung' => $f['bemerkung'], 'token_hash' => $hash, 'ip_liste' => json_encode($f['ips']), 'rechte' => json_encode($f['rechte']),
            'angelegt_von_id' => $this->sitzung['benutzer_id'], 'angelegt_von_name' => $this->sitzung['benutzer_name'], 'created_at' => Time::now()->toDateTimeString(),
        ]);
        $id = (int) $db->insertID();
        Protokoll::schreiben((int) $this->webseite['id'], 'api_zugang_angelegt', $this->logAkteur() + ['zugang_id' => $id, 'zugang_bemerkung' => $f['bemerkung']], ['rechte' => $f['rechte'], 'ip_liste' => $f['ips']]);

        return redirect()->to(Hostweiche::url('/zugaenge'))->with('neues_token', ['token' => $token, 'bemerkung' => $f['bemerkung'], 'id' => $id, 'neu' => true]);
    }

    /** Bezeichnung, Berechtigungen und IP-Beschränkung ändern (§49) */
    public function aendern(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler', 404);
        }
        $f = $this->felder();
        if (isset($f['fehler'])) {
            return $this->zu($f['fehler'], 'fehler');
        }
        ApiZugaenge::aendern($z, $this->webseite, $f, $this->logAkteur());

        return $this->zu('Zugang „' . $f['bemerkung'] . '“ gespeichert.', 'ok');
    }

    /** Token erneuern (§49): altes Token sofort ungültig, neues einmalig anzeigen */
    public function token(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler', 404);
        }
        $token = ApiZugaenge::tokenErneuern($z, $this->webseite, $this->logAkteur());

        return redirect()->to(Hostweiche::url('/zugaenge'))->with('neues_token', ['token' => $token, 'bemerkung' => $z['bemerkung'], 'id' => (int) $z['id'], 'neu' => false]);
    }

    public function aktivieren(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler', 404);
        }
        $grund = ApiZugaenge::aktivieren($z, $this->webseite, $this->sitzung['id']);
        if ($grund !== null) {
            return $this->zu($grund, 'fehler');
        }
        Protokoll::schreiben((int) $this->webseite['id'], 'api_zugang_aktiviert', $this->logAkteur() + ['zugang_id' => (int) $z['id'], 'zugang_bemerkung' => $z['bemerkung']], ['aktiv_bis' => Time::today()->addDays(1)->subSeconds(1)->toDateTimeString()]);

        return $this->zu('„' . $z['bemerkung'] . '“ ist bis Mitternacht aktiv und hält die Bearbeitung. Personen können solange nur lesen.', 'ok');
    }

    public function deaktivieren(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler', 404);
        }
        ApiZugaenge::deaktivieren($z, $this->webseite);
        Protokoll::schreiben((int) $this->webseite['id'], 'api_zugang_deaktiviert', $this->logAkteur() + ['zugang_id' => (int) $z['id'], 'zugang_bemerkung' => $z['bemerkung']]);

        return $this->zu('„' . $z['bemerkung'] . '“ ist deaktiviert; die Bearbeitung ist wieder frei.', 'ok');
    }

    /** Dauerhaft widerrufen (bisher „löschen“): Token unbrauchbar, Zugang verschwindet aus der Liste */
    public function loeschen(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler', 404);
        }
        ApiZugaenge::loeschen($z, $this->webseite, $this->logAkteur(), 'editor');

        return $this->zu('„' . $z['bemerkung'] . '“ ist dauerhaft widerrufen; das Token ist ungültig.', 'ok');
    }

    // ---- Hilfen ----

    /** Formularfelder prüfen: bemerkung, ips, rechte – oder ['fehler' => …] */
    private function felder(): array
    {
        $bemerkung = trim((string) $this->request->getPost('bemerkung'));
        if (mb_strlen($bemerkung) < 2 || mb_strlen($bemerkung) > 191) {
            return ['fehler' => 'Bitte eine Bezeichnung mit 2 bis 191 Zeichen angeben (z. B. „Entwicklungsserver Storanger“).'];
        }
        $ips = [];
        foreach (preg_split('/[\s,;]+/', (string) $this->request->getPost('ip_liste')) ?: [] as $ip) {
            if ($ip === '') {
                continue;
            }
            if (! VerwaltungsApi::ipErlaubt(explode('/', $ip)[0], [$ip])) {
                return ['fehler' => 'Ungültige Adresse in der IP-Beschränkung: ' . $ip];
            }
            $ips[] = $ip;
        }
        $waehlbar = array_intersect(array_keys(ApiZugaenge::RECHTE_TEXT), array_diff(SitzungModel::rechte($this->sitzung), ApiZugaenge::NIE));
        $rechte = array_values(array_intersect((array) $this->request->getPost('rechte'), $waehlbar));
        if ($rechte === []) {
            return ['fehler' => 'Bitte mindestens eine Berechtigung wählen.'];
        }

        return ['bemerkung' => $bemerkung, 'ips' => array_values(array_unique($ips)), 'rechte' => $rechte];
    }

    private function zugang(): ?array
    {
        return db_connect()->table('api_zugaenge')->where('id', (int) $this->request->getPost('id'))->where('webseite_id', $this->webseite['id'])->where('geloescht_am', null)->get()->getRowArray();
    }

    private function logAkteur(): array
    {
        return ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']];
    }

    private function zu(string $meldung, string $art, int $status = 0): ResponseInterface
    {
        if ($this->ajax()) {
            return $this->json($art === 'ok', ['meldung' => $meldung], $status ?: ($art === 'ok' ? 200 : 400));
        }
        $zurueck = (string) $this->request->getPost('zurueck');
        $ziel = preg_match('#^/[a-z][\w/-]*$#', $zurueck) ? $zurueck : '/zugaenge';

        return redirect()->to(Hostweiche::url($ziel))->with('meldung', $meldung)->with('meldung_art', $art);
    }
}
