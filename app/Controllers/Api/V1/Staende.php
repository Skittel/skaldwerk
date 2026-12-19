<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\Arbeitsstand;
use App\Libraries\Protokoll;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Vertrag 5: Stände einfrieren, listen, Paket abholen. */
class Staende extends ApiController
{
    public function anlegen(string $kennung): ResponseInterface
    {
        return $this->idempotent(fn () => $this->anlegenAusfuehren($kennung));
    }

    private function anlegenAusfuehren(string $kennung): ResponseInterface
    {
        $w = $this->webseite($kennung);
        if (! is_array($w)) {
            return $w;
        }
        if ($w['geloescht_am'] !== null) {
            return $this->fehler(409, 'geloescht', 'Webseite ist gelöscht (Frist läuft).');
        }
        $b = $this->body();
        if (isset($b['__ungueltig'])) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $benutzerId   = mb_substr(trim((string) ($b['benutzer']['id'] ?? '')), 0, 64);
        $benutzerName = mb_substr(trim((string) ($b['benutzer']['name'] ?? '')), 0, 191);
        $bemerkung    = isset($b['bemerkung']) ? mb_substr((string) $b['bemerkung'], 0, 500) : null;

        $arbeit = new Arbeitsstand($w);
        $bis = microtime(true) + 30;
        while ($arbeit->kiLaufAktiv()) {
            if (microtime(true) > $bis) {
                return $this->fehler(409, 'ki_lauf_aktiv', 'Ein KI-Lauf läuft noch; bitte später erneut.');
            }
            sleep(1);
        }

        $akteur = ['typ' => 'verwaltung', 'id' => (string) $this->verwaltung()['kid'], 'name' => $benutzerName !== '' ? $benutzerName : $this->verwaltung()['name']];
        $db = db_connect();
        $db->transStart();
        $nummer = (int) $db->table('staende')->selectMax('nummer')->where('webseite_id', $w['id'])->get()->getRow()->nummer + 1;
        $schnappschussId = $arbeit->schnappschuss($akteur, 'stand', 'Stand ' . $nummer . ($bemerkung !== null ? ': ' . $bemerkung : ''));
        $schnappschussKennung = (string) ($db->table('schnappschuesse')->select('kennung')->where('id', $schnappschussId)->get()->getRow()->kennung ?? '');
        $paket = $arbeit->zipAusSchnappschuss($schnappschussId, $arbeit->paketPfad($nummer));
        $manifest = $arbeit->manifest($schnappschussId);
        $warnungen = $arbeit->warnungen($manifest);
        $jetzt = Time::now();
        $gueltigBis = $jetzt->addDays(config('Skaldwerk')->staendeTage);
        $db->table('staende')->insert([
            'webseite_id' => $w['id'], 'nummer' => $nummer, 'schnappschuss_id' => $schnappschussId,
            'benutzer_id' => $benutzerId ?: null, 'benutzer_name' => $benutzerName ?: null, 'bemerkung' => $bemerkung,
            'paket_sha256' => $paket['sha256'], 'paket_bytes' => $paket['bytes'], 'dateien' => $paket['dateien'],
            'warnungen' => json_encode($warnungen, JSON_UNESCAPED_UNICODE), 'erstellt_am' => $jetzt->toDateTimeString(), 'gueltig_bis' => $gueltigBis->toDateTimeString(),
        ]);
        $db->transComplete();
        Protokoll::schreiben((int) $w['id'], 'stand', ['id' => $benutzerId ?: null, 'name' => $benutzerName ?: null], [
            'nummer' => $nummer, 'text' => 'Stand ' . $nummer . ' eingefroren und übergeben an ' . $this->verwaltung()['name'], 'bemerkung' => $bemerkung, 'sha256' => $paket['sha256'], 'dateien' => $paket['dateien'], 'bytes' => $paket['bytes'],
        ], ['schnappschuss_nachher' => $schnappschussId]);

        return $this->response->setStatusCode(201)->setJSON($this->ausgabe($w, [
            'nummer' => $nummer, 'schnappschuss_kennung' => $schnappschussKennung, 'erstellt_am' => $jetzt->toDateTimeString(), 'dateien' => $paket['dateien'], 'paket_bytes' => $paket['bytes'], 'paket_sha256' => $paket['sha256'],
            'warnungen' => json_encode($warnungen), 'gueltig_bis' => $gueltigBis->toDateTimeString(), 'benutzer_id' => $benutzerId ?: null, 'benutzer_name' => $benutzerName ?: null, 'bemerkung' => $bemerkung,
        ]));
    }

    public function liste(string $kennung): ResponseInterface
    {
        $w = $this->webseite($kennung);
        if (! is_array($w)) {
            return $w;
        }
        $zeilen = db_connect()->table('staende')->where('webseite_id', $w['id'])->orderBy('nummer', 'DESC')->get()->getResultArray();

        return $this->response->setJSON(['staende' => array_map(fn (array $z) => $this->ausgabe($w, $z), $zeilen)]);
    }

    public function paket(string $kennung, string $nummer): ResponseInterface
    {
        $w = $this->webseite($kennung);
        if (! is_array($w)) {
            return $w;
        }
        $z = db_connect()->table('staende')->where('webseite_id', $w['id'])->where('nummer', (int) $nummer)->get()->getRowArray();
        if ($z === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Stand unbekannt.');
        }
        if (Time::parse($z['gueltig_bis'])->isBefore(Time::now())) {
            return $this->fehler(410, 'abgelaufen', 'Das Paket ist nicht mehr abrufbar (30 Tage).');
        }
        $arbeit = new Arbeitsstand($w);
        $pfad = $arbeit->paketPfad((int) $z['nummer']);
        if (! is_file($pfad)) {
            $arbeit->zipAusSchnappschuss((int) $z['schnappschuss_id'], $pfad);
        }
        if (hash_file('sha256', $pfad) !== $z['paket_sha256']) {
            return $this->fehler(500, 'paket_beschaedigt', 'Prüfsumme des Pakets stimmt nicht.');
        }

        return $this->zipAntwort($pfad, $w['kennung'] . '-stand-' . $z['nummer'] . '.zip', $z['paket_sha256']);
    }

    private function ausgabe(array $w, array $z): array
    {
        return [
            'nummer'      => (int) $z['nummer'],
            'erstellt_am' => self::iso($z['erstellt_am']),
            'benutzer'    => $z['benutzer_id'] === null && $z['benutzer_name'] === null ? null : ['id' => $z['benutzer_id'], 'name' => $z['benutzer_name']],
            'bemerkung'   => $z['bemerkung'],
            'dateien'     => (int) $z['dateien'],
            'bytes'       => (int) $z['paket_bytes'],
            'sha256'      => $z['paket_sha256'],
            'warnungen'   => (array) json_decode((string) ($z['warnungen'] ?? '[]'), true),
            'paket_url'   => '/api/v1/webseiten/' . $w['kennung'] . '/staende/' . (int) $z['nummer'] . '/paket',
            'gueltig_bis' => self::iso($z['gueltig_bis']),
        ];
    }

    /** @return array|ResponseInterface */
    private function webseite(string $kennung)
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);

        return $w ?? $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
    }
}
