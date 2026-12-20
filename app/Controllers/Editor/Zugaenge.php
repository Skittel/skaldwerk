<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Filters\VerwaltungsApi;
use App\Libraries\ApiZugaenge;
use App\Libraries\Hostweiche;
use App\Libraries\Protokoll;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** API-Zugänge im Editor (Vertrag 11.1): anlegen, für heute aktivieren, deaktivieren, löschen. */
class Zugaenge extends Editor
{
    /** Die Zugänge stehen seit 20.12.2026 ausklappbar unter der Kundenvorschau (Stefan); alte Links landen dort. */
    public function index(): string
    {
        // eigene Seite (UI-Auftrag Phase 5, §44); Neugestaltung in Phase 6
        return view('editor/zugaenge', $this->ansicht() + ['zugaenge' => self::datenFuer($this->webseite, $this->sitzung, $this->darf('api_zugang'))]);
    }

    /** Daten für das Partial editor/_zugaenge – auch von Vorschauen::index genutzt */
    public static function datenFuer(array $webseite, array $sitzung, bool $darf): array
    {
        ApiZugaenge::aufraeumen();
        $zeilen = db_connect()->table('api_zugaenge')->where('webseite_id', $webseite['id'])->where('geloescht_am', null)->orderBy('id', 'DESC')->get()->getResultArray();

        return [
            'liste'      => array_map([ApiZugaenge::class, 'darstellen'], $zeilen),
            'darf'       => $darf,
            'waehlbar'   => array_values(array_diff(SitzungModel::rechte($sitzung), ApiZugaenge::NIE)),
            'neuesToken' => session()->getFlashdata('neues_token'),
            'anleitung'  => Hostweiche::url('/api/bearbeitung/v1/anleitung'),
        ];
    }

    public function anlegen(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $bemerkung = trim((string) $this->request->getPost('bemerkung'));
        if (mb_strlen($bemerkung) < 2 || mb_strlen($bemerkung) > 191) {
            return $this->zu('Bitte eine Bemerkung mit 2 bis 191 Zeichen angeben (z. B. „Claude auf projekt-de03“).', 'fehler');
        }
        $ips = [];
        foreach (preg_split('/[\s,;]+/', (string) $this->request->getPost('ip_liste')) ?: [] as $ip) {
            if ($ip === '') {
                continue;
            }
            if (! VerwaltungsApi::ipErlaubt(explode('/', $ip)[0], [$ip])) {
                return $this->zu('Ungültige Adresse in der IP-Liste: ' . $ip, 'fehler');
            }
            $ips[] = $ip;
        }
        $waehlbar = array_diff(SitzungModel::rechte($this->sitzung), ApiZugaenge::NIE);
        $rechte = array_values(array_intersect((array) $this->request->getPost('rechte'), $waehlbar));
        if ($rechte === []) {
            return $this->zu('Mindestens ein Recht wählen.', 'fehler');
        }
        [$token, $hash] = ApiZugaenge::tokenErzeugen();
        $db = db_connect();
        $db->table('api_zugaenge')->insert([
            'webseite_id' => $this->webseite['id'], 'bemerkung' => $bemerkung, 'token_hash' => $hash, 'ip_liste' => json_encode($ips), 'rechte' => json_encode($rechte),
            'angelegt_von_id' => $this->sitzung['benutzer_id'], 'angelegt_von_name' => $this->sitzung['benutzer_name'], 'created_at' => Time::now()->toDateTimeString(),
        ]);
        $id = (int) $db->insertID();
        Protokoll::schreiben((int) $this->webseite['id'], 'api_zugang_angelegt', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name'], 'zugang_id' => $id, 'zugang_bemerkung' => $bemerkung], ['rechte' => $rechte, 'ip_liste' => $ips]);

        return redirect()->to(Hostweiche::url('/zugaenge'))->with('neues_token', ['token' => $token, 'bemerkung' => $bemerkung, 'id' => $id]);
    }

    public function aktivieren(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler');
        }
        $grund = ApiZugaenge::aktivieren($z, $this->webseite, $this->sitzung['id']);
        if ($grund !== null) {
            return $this->zu($grund, 'fehler');
        }
        Protokoll::schreiben((int) $this->webseite['id'], 'api_zugang_aktiviert', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name'], 'zugang_id' => (int) $z['id'], 'zugang_bemerkung' => $z['bemerkung']], ['bis' => Time::today()->addDays(1)->subSeconds(1)->format(DATE_ATOM)]);

        return $this->zu('„' . $z['bemerkung'] . '“ ist bis Mitternacht aktiv und hält die Bearbeitung. Du kannst solange nur lesen.', 'ok');
    }

    public function deaktivieren(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler');
        }
        ApiZugaenge::deaktivieren($z, $this->webseite);
        Protokoll::schreiben((int) $this->webseite['id'], 'api_zugang_deaktiviert', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name'], 'zugang_id' => (int) $z['id'], 'zugang_bemerkung' => $z['bemerkung']]);

        return $this->zu('„' . $z['bemerkung'] . '“ ist deaktiviert; die Bearbeitung ist frei.', 'ok');
    }

    public function loeschen(): ResponseInterface
    {
        if (! $this->darf('api_zugang')) {
            return $this->zu('Dafür fehlt das Recht „api_zugang“.', 'fehler');
        }
        $z = $this->zugang();
        if ($z === null) {
            return $this->zu('Zugang unbekannt.', 'fehler');
        }
        ApiZugaenge::loeschen($z, $this->webseite, ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], 'editor');

        return $this->zu('„' . $z['bemerkung'] . '“ gelöscht.', 'ok');
    }

    private function zugang(): ?array
    {
        return db_connect()->table('api_zugaenge')->where('id', (int) $this->request->getPost('id'))->where('webseite_id', $this->webseite['id'])->where('geloescht_am', null)->get()->getRowArray();
    }

    private function zu(string $meldung, string $art): ResponseInterface
    {
        return redirect()->to(Hostweiche::url('/zugaenge'))->with('meldung', $meldung)->with('meldung_art', $art);
    }
}
