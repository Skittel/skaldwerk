<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Hostweiche;
use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Editor-Oberfläche: Dateibaum, Datei ansehen, Verlauf. */
class Editor extends EditorBasis
{
    public function index(): string
    {
        $datei = Dateien::normalisieren((string) $this->request->getGet('datei'));
        $inhalt = null;
        $art    = 'keine';
        $bytes  = 0;
        if ($datei !== null && $datei !== '' && is_file($this->dateien->voll($datei))) {
            $bytes = filesize($this->dateien->voll($datei));
            if (Dateien::istBild($datei) && Dateien::endung($datei) !== 'svg') {
                $art = 'bild';
            } elseif (Dateien::istTextEndung($datei) && $bytes <= Dateien::MAX_TEXT_BYTES) {
                $art    = 'text';
                $inhalt = $this->dateien->lesen($datei);
                if (! mb_check_encoding($inhalt, 'UTF-8')) {
                    $art = 'binaer';
                    $inhalt = null;
                }
            } else {
                $art = 'binaer';
            }
        } elseif ($datei !== '' && $datei !== null) {
            $datei = null;
        }
        if (($datei === null || $datei === '') && $this->request->getGet('datei') === null && is_file($this->dateien->voll('index.html'))) {
            $datei  = 'index.html';
            $inhalt = $this->dateien->lesen($datei);
            $art    = mb_check_encoding($inhalt, 'UTF-8') ? 'text' : 'binaer';
            $bytes  = strlen($inhalt);
        }
        $datei ??= '';

        return view('editor/editor', $this->ansicht() + [
            'baum'   => $this->dateien->baum(),
            'datei'  => $datei,
            'art'    => $art,
            'inhalt' => $inhalt,
            'bytes'  => $bytes,
            'masse'  => $art === 'bild' ? \App\Libraries\Bild\Galerie::masse($this->dateien->voll($datei), $datei) : null,
            'begleit' => $art === 'bild' && is_file($this->dateien->voll(preg_replace('/\.[a-z0-9]+$/i', '', $datei) . '.json')) ? json_decode($this->dateien->lesen(preg_replace('/\.[a-z0-9]+$/i', '', $datei) . '.json'), true) : null,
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
    protected function ansicht(): array
    {
        $sperre   = (new Sperre())->lesen((int) $this->webseite['id']);
        $vorschau = db_connect()->table('vorschauen')->where('sitzung_id', $this->sitzung['id'])->where('art', 'arbeit')->where('widerrufen_am', null)->get()->getRowArray();
        $letzter  = db_connect()->table('schnappschuesse')->select('id, zeit, aktion, akteur_name')->where('webseite_id', $this->webseite['id'])->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();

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
        ];
    }
}
