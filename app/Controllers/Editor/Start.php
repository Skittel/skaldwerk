<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\ApiZugaenge;
use App\Libraries\Dateien;
use App\Libraries\Kundenvorschau;
use App\Libraries\Verbrauchsdaten;
use App\Libraries\Verlauf;
use App\Models\SitzungModel;

/**
 * Startseite (UI-Auftrag Phase 8, §61–§69): Begrüßung, drei Gerätevorschauen, Schnellzugriffe, Arbeitsstand,
 * KI-Verbrauch, Freigaben und Zugänge, letzte Aktivitäten. Kein Bearbeitungsbereich.
 */
class Start extends Editor
{
    public function index(): string
    {
        $db     = db_connect();
        $id     = (int) $this->webseite['id'];
        $rechte = SitzungModel::rechte($this->sitzung);
        $letzte = $db->table('schnappschuesse')->select('id, zeit, akteur_typ, akteur_id, akteur_name, aktion, bemerkung, titel')
            ->where('webseite_id', $id)->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();
        $letzte = Verlauf::anreichern($letzte, $id); // K5 §1: gleiche Aktionsart wie im Verlauf (KI-Bild erstellt/bearbeitet)
        // Platzhalterseite (§62): noch keine Version außer Anlage und Platzhalter – unabhängig von der Dateianzahl
        $bearbeitet = $db->table('schnappschuesse')->where('webseite_id', $id)->whereNotIn('aktion', ['angelegt', 'coming-soon'])->countAllResults() > 0;
        $zugaenge = [];
        if (array_filter($letzte, static fn ($s) => $s['akteur_typ'] === 'api_zugang') !== []) {
            $zugaenge = array_column($db->table('api_zugaenge')->select('id, bemerkung, angelegt_von_name')->where('webseite_id', $id)->get()->getResultArray(), null, 'id');
        }
        $freigaben = null;
        if (in_array('vorschau_kunde', $rechte, true) || in_array('api_zugang', $rechte, true)) {
            $freigaben = [
                'vorschauen' => in_array('vorschau_kunde', $rechte, true) ? count(Kundenvorschau::liste($id, true)) : null,
                'zugaenge'   => in_array('api_zugang', $rechte, true) ? count(array_filter($db->table('api_zugaenge')->where('webseite_id', $id)->where('geloescht_am', null)->get()->getResultArray(), [ApiZugaenge::class, 'aktiv'])) : null,
            ];
        }
        $anfang = Verbrauchsdaten::monatsanfang();

        return view('editor/start', $this->ansicht() + [
            'zahlen'     => $this->arbeit->kennzahlen() + $this->inhalte(),
            'letzte'     => $letzte,
            'zugaenge'   => $zugaenge,
            'bearbeitet' => $bearbeitet,
            'freigaben'  => $freigaben,
            'limit'      => Verbrauchsdaten::limit($this->webseite),
            'monat'      => Verbrauchsdaten::monat($id, $anfang, $anfang->addMonths(1)),
            'ansichten'  => Vorschauseite::ANSICHTEN,
        ]);
    }

    /** HTML-Seiten und Bilder im Arbeitsstand (§66, optional); Seitenteile unter teile/ zählen nicht als Seiten */
    private function inhalte(): array
    {
        $seiten = $bilder = 0;
        $gehe = static function (array $knoten) use (&$gehe, &$seiten, &$bilder): void {
            foreach ($knoten as $k) {
                if ($k['typ'] === 'ordner') {
                    $gehe($k['kinder']);
                    continue;
                }
                $e = Dateien::endung($k['name']);
                if (in_array($e, ['html', 'htm'], true) && ! str_starts_with($k['pfad'], 'teile/')) {
                    $seiten++;
                } elseif (in_array($e, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'avif'], true)) {
                    $bilder++;
                }
            }
        };
        $gehe($this->dateien->baum(''));

        return ['seiten' => $seiten, 'bilder' => $bilder];
    }

    /** Monatssummen für andere Aufrufer (Form wie bisher) */
    public static function monatssumme(int $webseiteId): array
    {
        $anfang = Verbrauchsdaten::monatsanfang();

        return Verbrauchsdaten::monat($webseiteId, $anfang, $anfang->addMonths(1));
    }
}
