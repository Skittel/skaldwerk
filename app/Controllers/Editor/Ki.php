<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Ki\Kosten;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * KI-Assistent (Stefan, 20.12.2026, Auftrag „Neugestaltung des KI-Assistenten“): chronologischer
 * Auftragsverlauf statt Tabelle, Eingabe unten, Vorschau rechts. Läufe starten, Fortschritt abfragen,
 * abbrechen, ältere Läufe nachladen. Keine zusätzlichen KI-Aufrufe – gezeigt wird, was in ki_laeufe
 * und am zugehörigen Schnappschuss (Zusammenfassung) schon steht.
 */
class Ki extends Editor
{
    private const SEITE = 20;
    /** Höchstzahl an Bildern, die einem Auftrag beigegeben werden können (Stefan, 20.12.2026) */
    public const MAX_BILDER = 12;

    public function index(): string
    {
        $laeufe = $this->laeufeAb(null);

        return view('editor/ki', $this->ansicht() + [
            'arbeitsordner' => $this->dateien->voll(''),
            'laeufe'   => $laeufe['zeilen'],
            'weitere'  => $laeufe['weitere'],
            'gewaehlt' => (string) $this->request->getGet('lauf'),
            'stufen'   => $this->stufen(),
            'limit'    => Kosten::limitStand($this->webseite),
            'vorgabe'  => mb_substr(trim((string) $this->request->getGet('prompt')), 0, 20000), // aus der Tipps-Seite (20.12.2026)
            'ansichten' => Vorschauseite::ANSICHTEN,
            // aus der Bilderverwaltung übergebene Bilder (?bilder=a,b) – nur geprüfte Dateien der Webseite
            'referenzen' => $this->referenzen(array_filter(explode(',', (string) $this->request->getGet('bilder')))),
            'maxBilder'  => self::MAX_BILDER,
        ]);
    }

    /**
     * Bildreferenzen prüfen: normalisierter Pfad, vorhandene Bilddatei dieser Webseite, keine Doppelten,
     * höchstens MAX_BILDER. Liefert [nummer, pfad, name, breite, hoehe] in der übergebenen Reihenfolge.
     */
    private function referenzen(array $roh): array
    {
        $erg = [];
        foreach ($roh as $r) {
            $p = \App\Libraries\Dateien::normalisieren((string) $r);
            if ($p === null || $p === '' || ! \App\Libraries\Dateien::istBild($p) || ! is_file($this->dateien->voll($p)) || isset($erg[$p])) {
                continue;
            }
            [$b, $h] = \App\Libraries\Bild\Galerie::masse($this->dateien->voll($p), $p);
            $erg[$p] = ['nummer' => count($erg) + 1, 'pfad' => $p, 'name' => basename($p), 'breite' => $b, 'hoehe' => $h];
            if (count($erg) >= self::MAX_BILDER) {
                break;
            }
        }

        return array_values($erg);
    }

    /** Ältere Läufe als HTML-Stück (vor = created_at des bisher ältesten Eintrags) */
    public function laeufe(): ResponseInterface
    {
        $vor = (string) $this->request->getGet('vor');
        $erg = $this->laeufeAb($vor !== '' ? $vor : null);
        $html = '';
        foreach ($erg['zeilen'] as $l) {
            $html .= view('editor/_ki_lauf', ['l' => $l, 'webseite' => $this->webseite, 'rechte' => SitzungModel::rechte($this->sitzung), 'arbeitsordner' => $this->dateien->voll('')]);
        }

        return $this->response->setHeader('Cache-Control', 'no-store')->setHeader('X-Weitere', $erg['weitere'] ? '1' : '0')->setBody($html);
    }

    /** Ein Lauf als HTML-Stück (ersetzt den laufenden Eintrag nach dem Ende) */
    public function lauf(string $id): ResponseInterface
    {
        $l = $this->laufZeile($id);
        if ($l === null) {
            return $this->response->setStatusCode(404)->setBody('');
        }

        return $this->response->setHeader('Cache-Control', 'no-store')->setBody(view('editor/_ki_lauf', ['l' => $l, 'webseite' => $this->webseite, 'rechte' => SitzungModel::rechte($this->sitzung), 'arbeitsordner' => $this->dateien->voll('')]));
    }

    /** Verbrauchsstand für die Kopfzeile des Assistenten */
    public function stand(): ResponseInterface
    {
        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(self::standDaten($this->webseite));
    }

    /** @return array{verbraucht: string, limit: ?string, frei: ?string, prozent: ?int, monat: string, erschoepft: bool} */
    public static function standDaten(array $webseite): array
    {
        $s = Kosten::limitStand($webseite);
        $monate = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        $jetzt = Time::now();

        return [
            'verbraucht' => Kosten::euro($s['verbraucht']),
            'limit'      => $s['limit'] === null ? null : Kosten::euro((float) $s['limit']),
            'frei'       => $s['frei'] === null ? null : Kosten::euro((float) $s['frei']),
            'prozent'    => $s['limit'] === null || $s['limit'] <= 0 ? null : (int) min(100, round($s['verbraucht'] / $s['limit'] * 100)),
            'monat'      => $monate[(int) $jetzt->getMonth() - 1] . ' ' . $jetzt->getYear(),
            'erschoepft' => $s['erschoepft'],
        ];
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
        // Herkunft nur zur Anzeige im Auftragsverlauf (Editor-Seitenspalte oder Assistent)
        $quelle = (string) $this->request->getPost('quelle') === 'editor' ? 'editor' : 'assistent';
        // Bildreferenzen getrennt vom Text: geprüfte Pfade der Webseite, nummeriert in Auswahlreihenfolge
        $roh = (array) ($this->request->getPost('bilder') ?? []);
        if (count($roh) > self::MAX_BILDER) {
            return $this->weiter('Höchstens ' . self::MAX_BILDER . ' Bilder je Auftrag.', 'fehler');
        }
        $referenzen = $this->referenzen($roh);
        if (count($referenzen) < count(array_unique(array_map('strval', $roh)))) {
            return $this->weiter('Mindestens ein ausgewähltes Bild gibt es nicht mehr. Bitte die Bildauswahl prüfen.', 'fehler');
        }
        $parameter = ['sitzung_id' => $this->sitzung['id'], 'quelle' => $quelle];
        if ($referenzen !== []) {
            $parameter['bild_referenzen'] = $referenzen;
        }
        $id = 'k_' . bin2hex(random_bytes(10));
        db_connect()->table('ki_laeufe')->insert([
            'id' => $id, 'webseite_id' => $this->webseite['id'], 'art' => 'text', 'status' => 'wartet', 'stufe' => $stufe, 'prompt' => $prompt,
            'parameter' => json_encode($parameter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'akteur_typ' => 'sitzung', 'akteur_id' => $this->sitzung['benutzer_id'], 'akteur_name' => $this->sitzung['benutzer_name'],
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
            'gestartet' => $start !== null,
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

    /** @return string[] erlaubte Modellstufen dieser Sitzung in der Reihenfolge von SitzungModel::STUFEN */
    private function stufen(): array
    {
        return array_values(array_intersect(SitzungModel::STUFEN, (array) json_decode((string) $this->sitzung['ki_modelle'], true) ?: ['standard']));
    }

    /** Neueste Läufe (alle Zustände), ältere zuerst; mit Schnappschuss-Kennung und Zusammenfassung */
    private function laeufeAb(?string $vor): array
    {
        $q = db_connect()->table('ki_laeufe l')->select('l.*, s.kennung AS schnappschuss_kennung, s.zusammenfassung AS zusammenfassung')
            ->join('schnappschuesse s', 's.id = l.schnappschuss_nachher', 'left')->where('l.webseite_id', $this->webseite['id']);
        if ($vor !== null) {
            $q->where('l.created_at <', $vor);
        }
        $zeilen = $q->orderBy('l.created_at', 'DESC')->orderBy('l.id', 'DESC')->limit(self::SEITE + 1)->get()->getResultArray();
        $weitere = count($zeilen) > self::SEITE;
        $zeilen = array_slice($zeilen, 0, self::SEITE);

        return ['zeilen' => array_reverse($zeilen), 'weitere' => $weitere];
    }

    private function laufZeile(string $id): ?array
    {
        return db_connect()->table('ki_laeufe l')->select('l.*, s.kennung AS schnappschuss_kennung, s.zusammenfassung AS zusammenfassung')
            ->join('schnappschuesse s', 's.id = l.schnappschuss_nachher', 'left')->where('l.id', $id)->where('l.webseite_id', $this->webseite['id'])->get()->getRowArray();
    }

    private function weiter(?string $meldung, string $art, ?string $lauf = null): ResponseInterface
    {
        if ($this->request->isAJAX()) { // Start aus der Editor-Seitenspalte oder dem Assistenten: Antwort als JSON, die Seite bleibt
            return $this->response->setStatusCode($art === 'ok' ? 200 : 422)->setJSON(['lauf' => $lauf, 'meldung' => $meldung, 'csrf' => [csrf_token() => csrf_hash()]]); // Token wechselt je Anfrage
        }
        $r = redirect()->to(\App\Libraries\Hostweiche::url('/ki') . ($lauf ? '?lauf=' . $lauf : ''));

        return $meldung === null ? $r : $r->with('meldung', $meldung)->with('meldung_art', $art);
    }
}
