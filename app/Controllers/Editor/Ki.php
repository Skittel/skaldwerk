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
    /** Alias für ältere Verweise (Grenze liegt jetzt in Editor::KI_MAX_BILDER) */
    public const MAX_BILDER = self::KI_MAX_BILDER;

    public function index(): string
    {
        return view('editor/ki', $this->ansicht() + $this->assistentDaten() + [
            'gewaehlt'  => (string) $this->request->getGet('lauf'),
            'ansichten' => Vorschauseite::ANSICHTEN,
        ]);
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

    /** Aufbewahrte Aufnahme eines Laufs (vorschau_ansehen/vorschau_vergleichen) – nur für Läufe dieser Webseite (22.12.2026) */
    public function aufnahme(string $id, int $nummer): ResponseInterface
    {
        $l = $this->laufZeile($id);
        $ordner = $l === null ? null : \App\Libraries\Ki\Werkzeuge::aufnahmenOrdner($this->webseite, (string) $l['id']);
        $datei = $ordner === null || $nummer < 1 || $nummer > 99 ? null : $ordner . '/' . $nummer . '.jpg';
        if ($datei === null || ! is_file($datei)) {
            return $this->response->setStatusCode(404)->setBody('nicht gefunden');
        }

        return $this->response->setHeader('Content-Type', 'image/jpeg')->setHeader('Cache-Control', 'private, max-age=3600')->setHeader('X-Robots-Tag', 'noindex')
            ->setHeader('Content-Disposition', 'inline; filename="aufnahme-' . $nummer . '.jpg"')->setBody((string) file_get_contents($datei));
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
        // Betriebsart (Auftrag 20.12.2026, §19): Fragen ändern nichts und brauchen die Sperre nicht
        $modus = (string) $this->request->getPost('modus') === 'fragen' ? 'fragen' : 'bearbeiten';
        if ($modus === 'bearbeiten' && ! $this->haeltSperre()) {
            return $this->weiter('Du hältst die Bearbeitung nicht. Erst „Bearbeitung übernehmen“.', 'fehler');
        }
        if ($this->arbeit->kiLaufAktiv()) {
            return $this->weiter('Es läuft schon ein KI-Auftrag.', 'fehler');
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
        $quelle = in_array((string) $this->request->getPost('quelle'), ['editor', 'inspektor'], true) ? (string) $this->request->getPost('quelle') : 'assistent';
        // Bildreferenzen getrennt vom Text: geprüfte Pfade der Webseite, nummeriert in Auswahlreihenfolge
        $roh = (array) ($this->request->getPost('bilder') ?? []);
        if (count($roh) > self::MAX_BILDER) {
            return $this->weiter('Höchstens ' . self::MAX_BILDER . ' Bilder je Auftrag.', 'fehler');
        }
        $referenzen = $this->referenzen($roh);
        if (count($referenzen) < count(array_unique(array_map('strval', $roh)))) {
            return $this->weiter('Mindestens ein ausgewähltes Bild gibt es nicht mehr. Bitte die Bildauswahl prüfen.', 'fehler');
        }
        // Kontext (§20): getrennt vom Auftragstext, serverseitig geprüft
        [$kontext, $kontextFehler] = $this->kontextPruefen((string) $this->request->getPost('kontext'));
        if ($kontextFehler !== null) {
            return $this->weiter($kontextFehler, 'fehler');
        }
        $parameter = ['sitzung_id' => $this->sitzung['id'], 'quelle' => $quelle, 'modus' => $modus];
        if ($kontext !== null) {
            $parameter['kontext'] = $kontext;
        }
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

    /**
     * KI-Inspektor (UI-Auftrag Phase 3, §21–§22): Fundstellen zum gewählten Element – Quelldatei und Zeile (nur eindeutig),
     * CSS-Regeln, Verbreitung der Klassen, Durchschnittskosten der letzten Aufträge. Liest nur; keine KI-Aufrufe.
     */
    public function inspektorAnalyse(): ResponseInterface
    {
        $csrf = ['csrf' => [csrf_token() => csrf_hash()]];
        if (! $this->darf('ki')) {
            return $this->response->setStatusCode(403)->setJSON(['fehler' => 'Dafür fehlt das Recht „ki“.'] + $csrf);
        }
        [$kontext, $fehler] = $this->kontextPruefen((string) $this->request->getPost('kontext'));
        if ($fehler !== null || ($kontext['art'] ?? '') !== 'inspektor') {
            return $this->response->setStatusCode(422)->setJSON(['fehler' => $fehler ?? 'Kein Inspektor-Kontext.'] + $csrf);
        }
        $analyse = $kontext['analyse'];
        $zeilen  = db_connect()->table('ki_laeufe')->select('kosten_vk_cent')->where('webseite_id', $this->webseite['id'])->where('art', 'text')->where('status', 'fertig')->orderBy('created_at', 'DESC')->limit(10)->get()->getResultArray();
        $analyse['kosten_schnitt'] = $zeilen === [] ? null : Kosten::euro(array_sum(array_map(static fn ($z) => (float) $z['kosten_vk_cent'], $zeilen)) / count($zeilen));

        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['analyse' => $analyse] + $csrf);
    }

    public function abbrechen(): ResponseInterface
    {
        $id = (string) $this->request->getPost('lauf');
        $db = db_connect();
        $z = $db->table('ki_laeufe')->where('id', $id)->where('webseite_id', $this->webseite['id'])->whereIn('status', ['wartet', 'laeuft'])->get()->getRowArray();
        if ($z === null) {
            return $this->weiter('Kein laufender KI-Auftrag.', 'fehler');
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

    /**
     * Kontext aus dem Formular prüfen (§20). Liefert [kontext|null, fehler|null].
     * art datei|offene|dateien: vorhandene Textdateien (max. 50); art auswahl: Datei, Zeilen von–bis,
     * optional sha256 der Fassung, auf der die Markierung beruht – weicht der Server ab, wird abgelehnt.
     * Der markierte Text wird serverseitig aus der Datei gelesen, nicht vom Client übernommen.
     */
    private function kontextPruefen(string $json): array
    {
        $k = $json === '' ? [] : (array) json_decode($json, true);
        $art = (string) ($k['art'] ?? 'projekt');
        if ($art === 'projekt' || $art === '') {
            return [null, null];
        }
        $pruefeDatei = function (string $roh, ?string $sha) : array {
            $p = \App\Libraries\Dateien::normalisieren($roh);
            if ($p === null || $p === '' || ! is_file($this->dateien->voll($p))) {
                return [null, 'Die Kontextdatei /' . $roh . ' gibt es nicht (mehr). Bitte den Kontext erneuern.'];
            }
            if ($sha !== null && $sha !== '' && $sha !== $this->dateien->sha256($p)) {
                return [null, '/' . $p . ' wurde inzwischen geändert. Bitte den Kontext erneuern und den Auftrag erneut senden.'];
            }

            return [$p, null];
        };
        if ($art === 'datei' || $art === 'offene' || $art === 'dateien') {
            $roh = array_values(array_unique(array_map('strval', (array) ($k['dateien'] ?? []))));
            if ($roh === [] || count($roh) > 50) {
                return [null, $roh === [] ? 'Der Kontext enthält keine Datei.' : 'Höchstens 50 Dateien je Kontext.'];
            }
            $shas = (array) ($k['sha256'] ?? []);
            $dateien = [];
            foreach ($roh as $r) {
                [$p, $f] = $pruefeDatei($r, isset($shas[$r]) ? (string) $shas[$r] : null);
                if ($f !== null) {
                    return [null, $f];
                }
                $dateien[] = $p;
            }

            return [['art' => $art, 'dateien' => $dateien], null];
        }
        if ($art === 'auswahl') {
            [$p, $f] = $pruefeDatei((string) ($k['datei'] ?? ''), isset($k['sha256']) ? (string) $k['sha256'] : null);
            if ($f !== null) {
                return [null, $f];
            }
            if (! \App\Libraries\Dateien::istTextEndung($p)) {
                return [null, 'Markierter Quellcode geht nur in Textdateien.'];
            }
            $zeilen = explode("\n", str_replace("\r\n", "\n", $this->dateien->lesen($p)));
            $von = (int) ($k['von'] ?? 0);
            $bis = (int) ($k['bis'] ?? 0);
            if ($von < 1 || $bis < $von || $bis > count($zeilen)) {
                return [null, 'Die Markierung (Zeilen ' . $von . '–' . $bis . ') passt nicht zur Datei. Bitte neu markieren.'];
            }
            $text = implode("\n", array_slice($zeilen, $von - 1, $bis - $von + 1));
            if (mb_strlen($text) > 20000) {
                return [null, 'Die Markierung ist zu groß (' . number_format(mb_strlen($text), 0, ',', '.') . ' Zeichen, höchstens 20.000). Bitte einen kleineren Bereich markieren oder die ganze Datei als Kontext wählen.'];
            }

            return [['art' => 'auswahl', 'datei' => $p, 'von' => $von, 'bis' => $bis, 'sha256' => $this->dateien->sha256($p), 'dateien' => [$p], 'text' => $text], null];
        }

        if ($art === 'inspektor') {
            return $this->inspektorKontext($k);
        }

        return [null, 'Unbekannte Kontextart.'];
    }

    /**
     * Kontext des KI-Inspektors (UI-Auftrag Phase 3, §21–§23) prüfen: alle Angaben aus der Vorschau sind ungeprüfte
     * Eingaben – Tag, Klassen, id, Selektor, Text, HTML-Ausschnitt und CSS-Werte werden begrenzt und auf harmlose
     * Zeichen geprüft; Dateipfade kommen nie vom Client, sondern aus der serverseitigen Analyse (Libraries/Inspektor).
     */
    private function inspektorKontext(array $k): array
    {
        $seite = \App\Libraries\Dateien::normalisieren((string) ($k['seite'] ?? ''));
        if ($seite === null) {
            return [null, 'Ungültiger Seitenpfad.'];
        }
        $seite = ltrim($seite, '/');
        if ($seite === '' || str_ends_with($seite, '/')) {
            $seite .= 'index.html';
        }
        if (! \App\Libraries\Einbinden::istHtml($seite) || ! is_file($this->dateien->voll($seite))) {
            return [null, 'Die Seite /' . $seite . ' gibt es im Arbeitsstand nicht (mehr).'];
        }
        $e   = (array) ($k['element'] ?? []);
        $tag = strtolower((string) ($e['tag'] ?? ''));
        if (! preg_match('/^[a-z][a-z0-9-]{0,30}$/', $tag)) {
            return [null, 'Ungültiges Element.'];
        }
        $sauber = static fn ($s, int $max): string => mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $s)), 0, $max);
        $klassen = array_values(array_filter(array_map('strval', array_slice((array) ($e['classes'] ?? []), 0, 20)), static fn ($c) => preg_match('/^[\w-]{1,80}$/u', $c) === 1));
        $id      = (string) ($e['id'] ?? '');
        $element = [
            'tag'      => $tag,
            'label'    => $sauber($e['label'] ?? '', 40),
            'id'       => preg_match('/^[\w-]{1,80}$/u', $id) ? $id : '',
            'classes'  => $klassen,
            'text'     => $sauber($e['text'] ?? '', 300),
            'selector' => $sauber($e['selector'] ?? '', 300),
            'href'     => $sauber($e['href'] ?? '', 500),
            'src'      => $sauber($e['src'] ?? '', 500),
        ];
        $vp     = (array) ($k['viewport'] ?? []);
        $css    = [];
        foreach (array_slice((array) ($k['css'] ?? []), 0, 20, true) as $name => $wert) {
            if (preg_match('/^[a-z-]{1,40}$/', (string) $name)) {
                $css[(string) $name] = $sauber($wert, 120);
            }
        }
        $kette = array_values(array_filter(array_map(static fn ($t) => strtolower((string) $t), array_slice((array) ($k['kette'] ?? []), 0, 12)), static fn ($t) => preg_match('/^[a-z][a-z0-9-]{0,30}$/', $t) === 1));
        $analyse = (new \App\Libraries\Inspektor($this->dateien, $this->dateien->voll('')))->analyse($seite, $element);
        $kontext = [
            'art'         => 'inspektor',
            'seite'       => $seite,
            'element'     => $element,
            'kette'       => $kette,
            'viewport'    => ['width' => max(0, min(8000, (int) ($vp['width'] ?? 0))), 'height' => max(0, min(8000, (int) ($vp['height'] ?? 0)))],
            'device'      => in_array($k['device'] ?? '', ['flexibel', 'desktop', 'tablet', 'mobil', 'vergleich'], true) ? $k['device'] : 'flexibel',
            'umfang'      => in_array($k['umfang'] ?? '', ['element', 'seite', 'website'], true) ? $k['umfang'] : 'element',
            'geraet'      => in_array($k['geraet'] ?? '', ['alle', 'desktop', 'tablet', 'mobil'], true) ? $k['geraet'] : 'alle',
            'gleichartige' => max(1, min(10000, (int) ($k['gleichartige'] ?? 1))),
            'titel'       => $sauber($k['titel'] ?? '', 200),
            'html'        => $sauber($k['html'] ?? '', 4000),
            'css'         => $css,
            'analyse'     => $analyse,
            // Dateien, die der Auftrag ändern darf (TextLauf::umfang): Seite, eingebundene Datei, alle Stylesheets
            'dateien'     => array_values(array_unique(array_filter(array_merge([$seite], $analyse['quelle'] ? [$analyse['quelle']['datei']] : [], array_map(static fn ($c) => $c['datei'], $analyse['css']), $this->stylesheets())))),
        ];

        return [$kontext, null];
    }

    /** Alle .css-Dateien des Arbeitsstands (für den Schreibumfang des Inspektors) */
    private function stylesheets(): array
    {
        $erg = [];
        $wurzel = rtrim($this->dateien->voll(''), '/');
        if (! is_dir($wurzel)) {
            return $erg;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($wurzel, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'css') {
                $erg[] = ltrim(substr($f->getPathname(), strlen($wurzel)), '/');
            }
            if (count($erg) >= 50) {
                break;
            }
        }

        return $erg;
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
