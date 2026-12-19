<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Hostweiche;
use App\Libraries\Kontext;
use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use App\Models\SitzungModel;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/** Editor-Oberfläche (erste Schale: Kopf, externe Knöpfe, Sperre, Vorschau). */
class Editor extends Controller
{
    public function index(): string
    {
        $s = Kontext::$sitzung;
        $w = Kontext::$webseite;
        $sperre   = (new Sperre())->lesen((int) $w['id']);
        $vorschau = db_connect()->table('vorschauen')->where('sitzung_id', $s['id'])->where('art', 'arbeit')->where('widerrufen_am', null)->get()->getRowArray();

        return view('editor/schale', [
            'sitzung'     => $s,
            'webseite'    => $w,
            'rechte'      => SitzungModel::rechte($s),
            'knoepfe'     => (array) json_decode((string) $s['knoepfe'], true),
            'sperre'      => $sperre,
            'haelt'       => $sperre['art'] === 'sitzung' && $sperre['inhaber_id'] === $s['id'],
            'vorschauUrl' => $vorschau === null ? null : 'https://' . $vorschau['zufall'] . '-' . $w['kennung'] . '.' . config('Skaldwerk')->domain . '/',
        ]);
    }

    /** Vertrag 10: Bearbeitung übernehmen */
    public function uebernehmen(): ResponseInterface
    {
        $s = Kontext::$sitzung;
        $w = Kontext::$webseite;
        if (! SitzungModel::darf($s, 'bearbeiten')) {
            return redirect()->to(Hostweiche::url('/'));
        }
        $erg = (new Sperre())->uebernehmen((int) $w['id'], $s['id'], $s['benutzer_name']);
        Protokoll::schreiben((int) $w['id'], 'uebernahme', ['id' => $s['benutzer_id'], 'name' => $s['benutzer_name']], $erg);

        return redirect()->to(Hostweiche::url('/'))->with('meldung', $erg['ok'] ? 'Du bearbeitest jetzt.' : ($erg['grund'] === 'api_zugang_aktiv' ? 'Ein API-Zugang ist aktiv; erst deaktivieren.' : 'Ein KI-Lauf läuft noch; bitte abwarten.'));
    }
}
