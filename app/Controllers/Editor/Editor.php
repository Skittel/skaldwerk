<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Hostweiche;
use App\Libraries\Ki\Kosten;
use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Editor-Oberfläche: Dateibaum, Datei ansehen, Verlauf. */
class Editor extends EditorBasis
{
    public function index(): string
    {
        // Editor-Modernisierung (20.12.2026): die Seite bekommt Baum und Startdatei als JSON; alles Weitere lädt der Editor per fetch.
        $datei = Dateien::normalisieren((string) $this->request->getGet('datei'));
        if ($datei === null || $datei === '' || ! is_file($this->dateien->voll($datei))) {
            $datei = $this->request->getGet('datei') === null && is_file($this->dateien->voll('index.html')) ? 'index.html' : '';
        }
        $start = $datei !== '' ? DateiAktionen::dateiDaten($this->dateien, $datei) : null;

        return view('editor/editor', $this->ansicht() + $this->assistentDaten() + [
            'baum'  => $this->dateien->baum(),
            'datei' => $datei,
            'start' => $start,
        ]);
    }

    /** Verlauf der Schnappschüsse (Rückgängig) */
    public function verlauf(): string
    {
        $zeilen = db_connect()->table('schnappschuesse')->where('webseite_id', $this->webseite['id'])->orderBy('id', 'DESC')->limit(201)->get()->getResultArray();
        // Unterschied zum jeweils vorigen Schnappschuss (die Liste ist absteigend)
        for ($i = 0; $i < count($zeilen); $i++) {
            $vorher = isset($zeilen[$i + 1]) ? (array) json_decode((string) $zeilen[$i + 1]['manifest'], true) : [];
            $zeilen[$i]['diff'] = Arbeitsstand::unterschied($vorher, (array) json_decode((string) $zeilen[$i]['manifest'], true));
            $zeilen[$i]['vorher_id'] = isset($zeilen[$i + 1]) ? (int) $zeilen[$i + 1]['id'] : null; // Phase 4: Vergleich mit dem vorigen Stand
            unset($zeilen[$i]['manifest']);
        }
        $zeilen = array_slice($zeilen, 0, 200);
        $staende = array_column(db_connect()->table('staende')->select('schnappschuss_id, nummer')->where('webseite_id', $this->webseite['id'])->get()->getResultArray(), 'nummer', 'schnappschuss_id');

        return view('editor/verlauf', $this->ansicht() + ['zeilen' => $zeilen, 'staende' => $staende]);
    }

    /** Vertrag 10: Bearbeitung übernehmen */
    public function uebernehmen(): ResponseInterface
    {
        if (! $this->darf('bearbeiten')) {
            return $this->zurueck('Dafür fehlt das Recht „bearbeiten“.', 'fehler');
        }
        $erg = (new Sperre())->uebernehmen((int) $this->webseite['id'], $this->sitzung['id'], $this->sitzung['benutzer_name']);
        Protokoll::schreiben((int) $this->webseite['id'], 'uebernahme', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], $erg);

        return $this->zurueck($erg['ok'] ? 'Du bearbeitest jetzt.' : ($erg['grund'] === 'api_zugang_aktiv' ? 'Ein API-Zugang ist aktiv; erst deaktivieren.' : 'Ein KI-Lauf läuft noch; bitte abwarten.'), $erg['ok'] ? 'ok' : 'fehler');
    }

    /** Gemeinsame Daten für Kopf und Schale */
    /** Einträge je Seite im KI-Auftragsverlauf */
    protected const KI_SEITE = 20;
    /** Höchstzahl an Bildern, die einem Auftrag beigegeben werden können (Stefan, 20.12.2026) */
    public const KI_MAX_BILDER = 12;

    /**
     * Daten für die wiederverwendbare Komponente editor/_ki_assistent (Auftrag 20.12.2026, §18):
     * dieselben für den eigenständigen Assistenten (/ki) und den Werkzeugbereich des Editors.
     */
    protected function assistentDaten(): array
    {
        $laeufe = $this->laeufeAb(null);

        return [
            'arbeitsordner' => $this->dateien->voll(''),
            'laeufe'     => $laeufe['zeilen'],
            'weitere'    => $laeufe['weitere'],
            'stufen'     => $this->stufen(),
            'limit'      => Kosten::limitStand($this->webseite),
            'vorgabe'    => mb_substr(trim((string) $this->request->getGet('prompt')), 0, 20000), // aus der Tipps-Seite (20.12.2026)
            // aus der Bilderverwaltung übergebene Bilder (?bilder=a,b) – nur geprüfte Dateien der Webseite
            'referenzen' => $this->referenzen(array_filter(explode(',', (string) $this->request->getGet('bilder')))),
            'maxBilder'  => self::KI_MAX_BILDER,
            'kiStand'    => Ki::standDaten($this->webseite),
        ];
    }

    /** @return string[] erlaubte Modellstufen dieser Sitzung in der Reihenfolge von SitzungModel::STUFEN */
    protected function stufen(): array
    {
        return array_values(array_intersect(SitzungModel::STUFEN, (array) json_decode((string) $this->sitzung['ki_modelle'], true) ?: ['standard']));
    }

    /**
     * Bildreferenzen prüfen: normalisierter Pfad, vorhandene Bilddatei dieser Webseite, keine Doppelten,
     * höchstens KI_MAX_BILDER. Liefert [nummer, pfad, name, breite, hoehe] in der übergebenen Reihenfolge.
     */
    protected function referenzen(array $roh): array
    {
        $erg = [];
        foreach ($roh as $r) {
            $p = Dateien::normalisieren((string) $r);
            if ($p === null || $p === '' || ! Dateien::istBild($p) || ! is_file($this->dateien->voll($p)) || isset($erg[$p])) {
                continue;
            }
            [$b, $h] = \App\Libraries\Bild\Galerie::masse($this->dateien->voll($p), $p);
            $erg[$p] = ['nummer' => count($erg) + 1, 'pfad' => $p, 'name' => basename($p), 'breite' => $b, 'hoehe' => $h];
            if (count($erg) >= self::KI_MAX_BILDER) {
                break;
            }
        }

        return array_values($erg);
    }

    /** Neueste Läufe (alle Zustände), ältere zuerst; mit Schnappschuss-Kennung und Zusammenfassung */
    protected function laeufeAb(?string $vor): array
    {
        $q = db_connect()->table('ki_laeufe l')->select('l.*, s.kennung AS schnappschuss_kennung, s.zusammenfassung AS zusammenfassung')
            ->join('schnappschuesse s', 's.id = l.schnappschuss_nachher', 'left')->where('l.webseite_id', $this->webseite['id']);
        if ($vor !== null) {
            $q->where('l.created_at <', $vor);
        }
        $zeilen = $q->orderBy('l.created_at', 'DESC')->orderBy('l.id', 'DESC')->limit(self::KI_SEITE + 1)->get()->getResultArray();
        $weitere = count($zeilen) > self::KI_SEITE;
        $zeilen = array_slice($zeilen, 0, self::KI_SEITE);

        return ['zeilen' => array_reverse($zeilen), 'weitere' => $weitere];
    }

    protected function laufZeile(string $id): ?array
    {
        return db_connect()->table('ki_laeufe l')->select('l.*, s.kennung AS schnappschuss_kennung, s.zusammenfassung AS zusammenfassung')
            ->join('schnappschuesse s', 's.id = l.schnappschuss_nachher', 'left')->where('l.id', $id)->where('l.webseite_id', $this->webseite['id'])->get()->getRowArray();
    }

    protected function ansicht(): array
    {
        $sperre   = (new Sperre())->lesen((int) $this->webseite['id']);
        $vorschau = db_connect()->table('vorschauen')->where('sitzung_id', $this->sitzung['id'])->where('art', 'arbeit')->where('widerrufen_am', null)->get()->getRowArray();
        $letzter  = db_connect()->table('schnappschuesse')->select('id, zeit, aktion, akteur_name')->where('webseite_id', $this->webseite['id'])->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
        // Bezeichnung des angebundenen Verwaltungssystems (UI-Auftrag Phase 1, §2.2): aus verwaltungen, kein fester Name in der Oberfläche
        $verwaltung = db_connect()->table('verwaltungen')->select('name, anzeigename')->where('id', $this->webseite['verwaltung_id'])->get()->getRowArray();

        return [
            'sitzung'     => $this->sitzung,
            'webseite'    => $this->webseite,
            'rechte'      => SitzungModel::rechte($this->sitzung),
            'knoepfe'     => (array) json_decode((string) $this->sitzung['knoepfe'], true),
            'sperre'      => $sperre,
            'haelt'       => $sperre['art'] === 'sitzung' && $sperre['inhaber_id'] === $this->sitzung['id'],
            'vorschauUrl' => $vorschau === null ? null : 'https://' . $vorschau['zufall'] . '-' . $this->webseite['kennung'] . '.' . config('Skaldwerk')->domain . '/',
            'letzter'     => $letzter,
            'kiAktiv'     => $this->arbeit->kiLaufAktiv(),
            'verwaltungName' => trim((string) ($verwaltung['anzeigename'] ?? '')) !== '' ? (string) $verwaltung['anzeigename'] : (string) ($verwaltung['name'] ?? 'Verwaltung'),
        ];
    }
}
