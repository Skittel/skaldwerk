<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Ki\Kosten;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** KI-Läufe aus dem Editor: starten, Fortschritt abfragen, abbrechen. */
class Ki extends Editor
{
    public function index(): string
    {
        $db = db_connect();
        $aktiv = $db->table('ki_laeufe')->where('webseite_id', $this->webseite['id'])->whereIn('status', ['wartet', 'laeuft'])->orderBy('created_at', 'DESC')->get()->getRowArray();
        // Verlaufskennung des Schnappschusses, den der Lauf hinterlassen hat (Stefan, 20.12.2026)
        $laeufe = $db->table('ki_laeufe l')->select('l.*, s.kennung AS schnappschuss_kennung')->join('schnappschuesse s', 's.id = l.schnappschuss_nachher', 'left')
            ->where('l.webseite_id', $this->webseite['id'])->whereIn('l.status', ['fertig', 'fehler', 'abgebrochen'])->orderBy('l.created_at', 'DESC')->limit(20)->get()->getResultArray();
        $gewaehlt = (string) $this->request->getGet('lauf');
        $zeige = null;
        if ($gewaehlt !== '' && $aktiv === null) {
            $zeige = $db->table('ki_laeufe l')->select('l.*, s.kennung AS schnappschuss_kennung')->join('schnappschuesse s', 's.id = l.schnappschuss_nachher', 'left')
                ->where('l.id', $gewaehlt)->where('l.webseite_id', $this->webseite['id'])->get()->getRowArray();
        }

        return view('editor/ki', $this->ansicht() + [
            'aktiv'   => $aktiv,
            'laeufe'  => $laeufe,
            'zeige'   => $zeige,
            'stufen'  => array_values(array_intersect(SitzungModel::STUFEN, (array) json_decode((string) $this->sitzung['ki_modelle'], true) ?: ['standard'])),
            'limit'   => Kosten::limitStand($this->webseite),
            'vorgabe' => mb_substr(trim((string) $this->request->getGet('prompt')), 0, 20000), // aus der Tipps-Seite (20.12.2026)
        ]);
    }

    public function starten(): ResponseInterface
    {
        if (! $this->darf('ki')) {
            return $this->weiter('Dafür fehlt das Recht „ki“.', 'fehler');
        }
        if (! $this->haeltSperre()) {
            return $this->weiter('Du hältst die Bearbeitung nicht. Erst „Bearbeitung übernehmen“.', 'fehler');
        }
        if ($this->arbeit->kiLaufAktiv()) {
            return $this->weiter('Es läuft schon ein KI-Lauf.', 'fehler');
        }
        $prompt = trim(str_replace("\r\n", "\n", (string) $this->request->getPost('prompt')));
        if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 20000) {
            return $this->weiter('Bitte einen Auftrag mit 3 bis 20.000 Zeichen eingeben.', 'fehler');
        }
        $erlaubt = (array) json_decode((string) $this->sitzung['ki_modelle'], true) ?: ['standard'];
        $stufe = (string) $this->request->getPost('stufe');
        if (! in_array($stufe, $erlaubt, true) || ! in_array($stufe, SitzungModel::STUFEN, true)) {
            $stufe = $erlaubt[0];
        }
        $stand = Kosten::limitStand($this->webseite);
        if ($stand['erschoepft']) {
            return $this->weiter('Monatslimit erschöpft: ' . Kosten::euro($stand['verbraucht']) . ' von ' . Kosten::euro((float) $stand['limit']) . ' verbraucht. Es wird am Monatsersten zurückgesetzt.', 'fehler');
        }
        $id = 'k_' . bin2hex(random_bytes(10));
        db_connect()->table('ki_laeufe')->insert([
            'id' => $id, 'webseite_id' => $this->webseite['id'], 'art' => 'text', 'status' => 'wartet', 'stufe' => $stufe, 'prompt' => $prompt,
            'parameter' => json_encode(['sitzung_id' => $this->sitzung['id']]), 'akteur_typ' => 'sitzung', 'akteur_id' => $this->sitzung['benutzer_id'], 'akteur_name' => $this->sitzung['benutzer_name'],
            'created_at' => Time::now()->toDateTimeString(),
        ]);

        return $this->weiter(null, 'ok', $id);
    }

    /** Fortschritt als JSON für den Poller */
    public function status(string $id): ResponseInterface
    {
        $z = db_connect()->table('ki_laeufe')->where('id', $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($z === null) {
            return $this->response->setStatusCode(404)->setJSON(['fehler' => 'unbekannt']);
        }
        $zaehler = (array) json_decode((string) ($z['zaehler'] ?? '{}'), true);
        $start = $z['gestartet_am'] ? Time::parse($z['gestartet_am']) : null;
        $ende  = $z['beendet_am'] ? Time::parse($z['beendet_am']) : Time::now();

        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON([
            'id' => $z['id'], 'status' => $z['status'], 'stufe' => $z['stufe'],
            'schritte' => (int) ($zaehler['schritte'] ?? 0), 'werkzeuge' => (int) ($zaehler['werkzeuge'] ?? 0),
            'token_ein' => (int) $z['token_ein'], 'token_aus' => (int) $z['token_aus'], 'token_cache' => (int) $z['token_cache'],
            'kosten_vk' => Kosten::euro((float) $z['kosten_vk_cent']),
            'dateien' => $zaehler['dateien'] ?? [], 'quellen' => (array) ($zaehler['quellen'] ?? []), 'letzte_aktion' => $zaehler['letzte_aktion'] ?? ($z['status'] === 'wartet' ? 'Wartet auf den Worker …' : ''),
            'dauer_s' => $start === null ? 0 : max(0, $ende->getTimestamp() - $start->getTimestamp()),
            'ergebnis' => in_array($z['status'], ['fertig', 'fehler', 'abgebrochen'], true) ? $z['ergebnis'] : null,
        ]);
    }

    public function abbrechen(): ResponseInterface
    {
        $id = (string) $this->request->getPost('lauf');
        $db = db_connect();
        $z = $db->table('ki_laeufe')->where('id', $id)->where('webseite_id', $this->webseite['id'])->whereIn('status', ['wartet', 'laeuft'])->get()->getRowArray();
        if ($z === null) {
            return $this->weiter('Kein laufender Lauf.', 'fehler');
        }
        if ($z['status'] === 'wartet') {
            $db->table('ki_laeufe')->where('id', $id)->update(['status' => 'abgebrochen', 'ergebnis' => 'Abgebrochen, bevor der Lauf begann.', 'beendet_am' => Time::now()->toDateTimeString()]);

            return $this->weiter('Lauf abgebrochen.', 'ok', $id);
        }
        $p = (array) json_decode((string) $z['parameter'], true);
        $p['abbruch'] = true;
        $db->table('ki_laeufe')->where('id', $id)->update(['parameter' => json_encode($p)]);

        return $this->weiter('Abbruch angefordert; der laufende Schritt wird noch beendet.', 'ok', $id);
    }

    private function weiter(?string $meldung, string $art, ?string $lauf = null): ResponseInterface
    {
        if ($this->request->isAJAX()) { // Start aus der Editor-Seitenspalte (Stefan, 20.12.2026): Antwort als JSON, die Seite bleibt
            return $this->response->setStatusCode($art === 'ok' ? 200 : 422)->setJSON(['lauf' => $lauf, 'meldung' => $meldung, 'csrf' => [csrf_token() => csrf_hash()]]); // Token wechselt je Anfrage
        }
        $r = redirect()->to(\App\Libraries\Hostweiche::url('/ki') . ($lauf ? '?lauf=' . $lauf : ''));

        return $meldung === null ? $r : $r->with('meldung', $meldung)->with('meldung_art', $art);
    }
}
