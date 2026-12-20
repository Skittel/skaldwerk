<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Models\SitzungModel;
use App\Libraries\Ki\Kosten;
use CodeIgniter\I18n\Time;

/**
 * Startseite nach der Anmeldung (Stefan, 20.12.2026): Willkommen, kurze Erklärung, der aktuelle Arbeitsstand
 * als Desktop- und Mobil-Ansicht, Kennzahlen und die letzten Einträge des Verlaufs.
 */
class Start extends Editor
{
    public function index(): string
    {
        $db      = db_connect();
        $jetzt   = Time::now();
        $erster  = Time::create((int) $jetzt->getYear(), (int) $jetzt->getMonth(), 1);
        $verlauf = $db->table('schnappschuesse')->select('kennung, zeit, akteur_name, akteur_typ, aktion, bemerkung, zusammenfassung, dateien')
            ->where('webseite_id', $this->webseite['id'])->orderBy('id', 'DESC')->limit(6)->get()->getResultArray();
        $staende = $db->table('staende')->where('webseite_id', $this->webseite['id'])->countAllResults();
        $kiHeute = $db->table('log')->where('webseite_id', $this->webseite['id'])->whereIn('aktion', ['ki_lauf', 'ki_bild'])->where('zeit >=', $erster->toDateTimeString())->countAllResults();

        $apiZugaenge = null;
        if (in_array('api_zugang', SitzungModel::rechte($this->sitzung), true)) { // Startseiten-Karte (UI-Auftrag Phase 6, §45)
            $z = $db->table('api_zugaenge')->where('webseite_id', $this->webseite['id'])->where('geloescht_am', null)->get()->getResultArray();
            $apiZugaenge = ['gesamt' => count($z), 'aktiv' => count(array_filter($z, [\App\Libraries\ApiZugaenge::class, 'aktiv']))];
        }

        return view('editor/start', $this->ansicht() + [
            'apiZugaenge' => $apiZugaenge,
            'zahlen'   => $this->arbeit->kennzahlen(),
            'verlauf'  => $verlauf,
            'staende'  => $staende,
            'kiMonat'  => $kiHeute,
            'limit'    => Kosten::limitStand($this->webseite),
            'monat'    => Verbrauch::monat((int) $this->webseite['id'], $erster, $erster->addMonths(1)),
            'ansichten' => Vorschauseite::ANSICHTEN,
        ]);
    }
}
