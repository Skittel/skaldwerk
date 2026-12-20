<?php

declare(strict_types=1);

namespace App\Controllers\Api\Bearbeitung;

use App\Libraries\Bild\Bilder;
use App\Libraries\Dateien;
use App\Libraries\Ki\Kosten;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use RuntimeException;

/** KI-Läufe und Bilder über die Bearbeitungs-API (Vertrag 11.2, 13.4) */
class KiLaeufeApi extends BearbeitungController
{
    public function starten(): ResponseInterface
    {
        $b = $this->body();
        if ($b === null) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $prompt = trim(str_replace("\r\n", "\n", (string) ($b['prompt'] ?? '')));
        if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 20000) {
            return $this->fehler(422, 'ungueltig', 'prompt: 3 bis 20.000 Zeichen.', ['prompt' => '3 bis 20000 Zeichen']);
        }
        if ($r = $this->kiErlaubt()) {
            return $r;
        }
        $id = $this->laufAnlegen('k_', 'text', $prompt, $this->stufe($b), []);

        return $this->response->setStatusCode(202)->setJSON(['lauf_id' => $id, 'status_url' => '/api/bearbeitung/v1/ki-laeufe/' . $id, 'hinweis' => 'Alle 2–5 s abfragen, bis status fertig, fehler oder abgebrochen ist.']);
    }

    public function bildErzeugen(): ResponseInterface
    {
        $b = $this->body();
        if ($b === null) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $prompt = trim((string) ($b['prompt'] ?? ''));
        $felder = [];
        if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 4000) {
            $felder['prompt'] = '3 bis 4000 Zeichen';
        }
        $format = (string) ($b['format'] ?? 'quer');
        if (! isset(Bilder::FORMATE[$format])) {
            $felder['format'] = implode(' | ', array_keys(Bilder::FORMATE));
        }
        $anzahl = (int) ($b['anzahl'] ?? 1);
        if ($anzahl < 1 || $anzahl > 4) {
            $felder['anzahl'] = '1 bis 4';
        }
        if ($felder !== []) {
            return $this->fehler(422, 'ungueltig', 'Feldfehler.', $felder);
        }
        if ($r = $this->kiErlaubt()) {
            return $r;
        }
        $name = Bilder::name((string) ($b['dateiname'] ?? '') ?: mb_substr($prompt, 0, 40));
        $id = $this->laufAnlegen('b_', 'bild', $prompt, $this->stufe($b), ['aktion' => 'erzeugen', 'format' => $format, 'anzahl' => $anzahl, 'dateiname' => $name]);

        return $this->response->setStatusCode(202)->setJSON(['lauf_id' => $id, 'status_url' => '/api/bearbeitung/v1/ki-laeufe/' . $id, 'ziel' => $anzahl === 1 ? 'bilder/' . $name . '.webp' : 'bilder/entwuerfe/' . $name . '-1…' . $anzahl . '.webp']);
    }

    public function bildBearbeiten(string ...$teile): ResponseInterface
    {
        $pfad = $this->pfadAus($teile);
        if ($pfad === null || ! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad) || Dateien::endung($pfad) === 'svg') {
            return $this->fehler(404, 'nicht_gefunden', 'Kein bearbeitbares Bild unter diesem Pfad.');
        }
        $b = $this->body();
        if ($b === null) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $anweisung = trim((string) ($b['anweisung'] ?? ''));
        if (mb_strlen($anweisung) < 3 || mb_strlen($anweisung) > 4000) {
            return $this->fehler(422, 'ungueltig', 'anweisung: 3 bis 4000 Zeichen.', ['anweisung' => '3 bis 4000 Zeichen']);
        }
        $maske = isset($b['maske']) && is_string($b['maske']) && $b['maske'] !== '' ? preg_replace('#^data:image/png;base64,#', '', $b['maske']) : null;
        if ($r = $this->kiErlaubt()) {
            return $r;
        }
        $id = $this->laufAnlegen('b_', 'bild', $anweisung, $this->stufe($b), ['aktion' => 'bearbeiten', 'pfad' => $pfad, 'ersetzen' => ! empty($b['ersetzen']), 'maske' => $maske]);

        return $this->response->setStatusCode(202)->setJSON(['lauf_id' => $id, 'status_url' => '/api/bearbeitung/v1/ki-laeufe/' . $id]);
    }

    /** Ohne KI, sofort */
    public function bildAbleiten(string ...$teile): ResponseInterface
    {
        if ($r = $this->schreibenPruefen()) {
            return $r;
        }
        $pfad = $this->pfadAus($teile);
        if ($pfad === null || ! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad) || Dateien::endung($pfad) === 'svg') {
            return $this->fehler(404, 'nicht_gefunden', 'Kein Bild unter diesem Pfad.');
        }
        $b = $this->body() ?? [];
        $breite = max(0, min(4096, (int) ($b['breite'] ?? 0)));
        $hoehe  = max(0, min(4096, (int) ($b['hoehe'] ?? 0)));
        $endung = in_array((string) ($b['format'] ?? ''), ['webp', 'jpg', 'png'], true) ? (string) $b['format'] : 'webp';
        $ausschnitt = isset($b['ausschnitt']) && is_array($b['ausschnitt']) ? array_map('intval', $b['ausschnitt']) : null;
        $ziel = isset($b['ziel']) ? Dateien::normalisieren((string) $b['ziel']) : preg_replace('/\.[a-z0-9]+$/i', '', $pfad) . ($breite > 0 ? '-' . $breite : '') . '.' . $endung;
        if ($ziel === null || $ziel === '' || $ziel === $pfad || ! Dateien::istBild($ziel)) {
            return $this->fehler(422, 'ungueltig', 'Ziel fehlt, ist die Quelle selbst oder kein Bildpfad.');
        }
        try {
            $erg = (new Bilder($this->arbeit, $this->webseite))->ableiten($pfad, $ziel, $breite, $hoehe, $ausschnitt);
        } catch (RuntimeException | \ImagickException $e) {
            return $this->fehler(422, 'ungueltig', 'Ableitung fehlgeschlagen: ' . $e->getMessage());
        }
        $sid = $this->festhalten('bild_abgeleitet', $ziel . ' aus ' . $pfad, ['pfad' => $ziel, 'quelle' => $pfad, 'breite' => $erg['breite'], 'hoehe' => $erg['hoehe']], [$ziel]);

        return $this->response->setJSON(['pfad' => $ziel, 'breite' => $erg['breite'], 'hoehe' => $erg['hoehe'], 'schnappschuss' => $sid]);
    }

    public function status(string $id): ResponseInterface
    {
        $z = db_connect()->table('ki_laeufe')->where('id', $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($z === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Lauf unbekannt.');
        }
        $zaehler = (array) json_decode((string) ($z['zaehler'] ?? '{}'), true);
        $start = $z['gestartet_am'] ? Time::parse($z['gestartet_am']) : null;
        $ende  = $z['beendet_am'] ? Time::parse($z['beendet_am']) : Time::now();
        $fertig = in_array($z['status'], ['fertig', 'fehler', 'abgebrochen', 'abgelehnt'], true);

        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON([
            'lauf_id' => $z['id'], 'art' => $z['art'], 'status' => $z['status'], 'stufe' => $z['stufe'], 'modell' => $z['modell'],
            'zaehler' => ['schritte' => (int) ($zaehler['schritte'] ?? 0), 'werkzeugaufrufe' => (int) ($zaehler['werkzeuge'] ?? 0), 'dateien_geaendert' => count($zaehler['dateien'] ?? []), 'sekunden' => $start === null ? 0 : max(0, $ende->getTimestamp() - $start->getTimestamp()), 'letzte_aktion' => $zaehler['letzte_aktion'] ?? null],
            'quellen' => (array) ($zaehler['quellen'] ?? []),
            'hinweis' => ($zaehler['quellen'] ?? []) !== [] ? 'Externe Medien wurden übernommen. Bitte prüfen Sie eigenverantwortlich, ob alle erforderlichen Nutzungsrechte vorliegen und die geltenden gesetzlichen Bestimmungen eingehalten werden.' : null,
            'ergebnis' => $fertig ? $z['ergebnis'] : null, 'dateien' => $fertig ? (array) json_decode((string) ($z['dateien'] ?? '[]'), true) : ($zaehler['dateien'] ?? []),
            'token_ein' => (int) $z['token_ein'], 'token_aus' => (int) $z['token_aus'], 'kosten_vk_cent' => (float) $z['kosten_vk_cent'],
            'schnappschuss_vorher' => $z['schnappschuss_vorher'] === null ? null : (int) $z['schnappschuss_vorher'], 'schnappschuss_nachher' => $z['schnappschuss_nachher'] === null ? null : (int) $z['schnappschuss_nachher'],
            'gestartet_am' => self::iso($z['gestartet_am']), 'beendet_am' => self::iso($z['beendet_am']),
        ]);
    }

    public function abbrechen(string $id): ResponseInterface
    {
        $db = db_connect();
        $z = $db->table('ki_laeufe')->where('id', $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($z === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Lauf unbekannt.');
        }
        if (! in_array($z['status'], ['wartet', 'laeuft'], true)) {
            return $this->response->setJSON(['lauf_id' => $id, 'status' => $z['status'], 'hinweis' => 'Lauf war schon beendet.']);
        }
        if ($z['status'] === 'wartet') {
            $db->table('ki_laeufe')->where('id', $id)->update(['status' => 'abgebrochen', 'ergebnis' => 'Abgebrochen, bevor der Lauf begann.', 'beendet_am' => Time::now()->toDateTimeString()]);

            return $this->response->setJSON(['lauf_id' => $id, 'status' => 'abgebrochen']);
        }
        $p = (array) json_decode((string) $z['parameter'], true);
        $p['abbruch'] = true;
        $db->table('ki_laeufe')->where('id', $id)->update(['parameter' => json_encode($p)]);

        return $this->response->setStatusCode(202)->setJSON(['lauf_id' => $id, 'status' => 'laeuft', 'hinweis' => 'Abbruch angefordert; der laufende Schritt wird noch beendet.']);
    }

    private function kiErlaubt(): ?ResponseInterface
    {
        if ($r = $this->schreibenPruefen('ki')) {
            return $r;
        }
        $stand = Kosten::limitStand($this->webseite);
        if ($stand['erschoepft']) {
            return $this->fehler(429, 'limit_monat', 'Monatslimit der Webseite erschöpft: ' . Kosten::euro($stand['verbraucht']) . ' von ' . Kosten::euro((float) $stand['limit']) . '. Rücksetzung ' . $stand['reset'] . '.');
        }

        return null;
    }

    private function stufe(array $b): string
    {
        $s = (string) ($b['stufe'] ?? 'standard');

        return in_array($s, SitzungModel::STUFEN, true) ? $s : 'standard';
    }

    private function laufAnlegen(string $prefix, string $art, string $prompt, string $stufe, array $parameter): string
    {
        $id = $prefix . bin2hex(random_bytes(10));
        db_connect()->table('ki_laeufe')->insert([
            'id' => $id, 'webseite_id' => $this->webseite['id'], 'art' => $art, 'status' => 'wartet', 'stufe' => $stufe, 'prompt' => $prompt,
            'parameter' => json_encode($parameter + ['zugang_id' => (int) $this->zugang['id']], JSON_UNESCAPED_UNICODE),
            'akteur_typ' => 'api_zugang', 'akteur_id' => $this->zugang['angelegt_von_id'], 'akteur_name' => $this->zugang['angelegt_von_name'], 'zugang_id' => (int) $this->zugang['id'],
            'created_at' => Time::now()->toDateTimeString(),
        ]);
        (new \App\Libraries\Sperre())->beruehren((int) $this->webseite['id'], 'api_zugang', (string) $this->zugang['id']);

        return $id;
    }
}
