<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Verbrauchsdaten;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** KI-Verbrauch der Webseite (UI-Auftrag Phase 7, §52–§60): Informationsseite, tarifneutral; alle Benutzer und API-Zugänge. */
class Verbrauch extends Editor
{
    public function index(): string
    {
        $id     = (int) $this->webseite['id'];
        $monate = Verbrauchsdaten::monate($id);
        $akt    = $monate[0];
        $f      = $this->filter();

        return view('editor/verbrauch', $this->ansicht() + [
            'monate'     => $monate,
            'aktuell'    => $akt,
            'limit'      => Verbrauchsdaten::limit($this->webseite),
            'technik'    => Verbrauchsdaten::technik($id, $akt['von'], $akt['bis']),
            'filterwerte' => Verbrauchsdaten::filterwerte($id, $akt['von'], $akt['bis']),
            'filter'     => $f,
            'auftraege'  => Verbrauchsdaten::auftraege($id, $akt['von'], $akt['bis'], $f, 0, Verbrauchsdaten::SEITE),
        ]);
    }

    /** Einzelne Aufträge als HTML-Stück (Filter, Seite ?seite=n) */
    public function auftraege(): ResponseInterface
    {
        $von = Verbrauchsdaten::monatsanfang();
        $erg = Verbrauchsdaten::auftraege((int) $this->webseite['id'], $von, $von->addMonths(1), $this->filter(), max(0, (int) $this->request->getGet('seite')), Verbrauchsdaten::SEITE);

        return $this->response->setHeader('Cache-Control', 'no-store')->setHeader('X-Weitere', $erg['weitere'] ? '1' : '0')->setHeader('X-Treffer', (string) $erg['gesamt'])
            ->setBody(view('editor/_verbrauch_auftraege', ['zeilen' => $erg['zeilen'], 'seite' => max(0, (int) $this->request->getGet('seite')), 'sprache' => $this->webseite['sprache'] ?? 'de']));
    }

    /** CSV-Export (§59): art=auftraege (Einzelaufträge des Monats mit Filtern) oder art=monate (Monatsübersicht) */
    public function csv(): ResponseInterface
    {
        $id  = (int) $this->webseite['id'];
        $art = (string) $this->request->getGet('art');
        $kennung = (string) $this->webseite['kennung'];
        if ($art === 'monate') {
            $zeilen = [];
            foreach (array_reverse(Verbrauchsdaten::monate($id)) as $m) {
                $zeilen[] = [$kennung, $m['von']->format('Y-m'), $m['name'], $m['laeufe'], $m['bilder'], round($m['vk_cent'] / 100, 2), $m['aktuell'] ? 'laufend' : (! empty($m['festgeschrieben']) ? 'festgeschrieben' : 'abgeschlossen (berechnet)')];
            }
            $csv  = Verbrauchsdaten::csv(['Kennung', 'Monat', 'Monatsname', 'KI-Aufträge', 'Bildaufträge', 'Verbrauch (EUR, netto)', 'Status'], $zeilen);
            $name = 'ki-verbrauch-' . $kennung . '-monate.csv';
        } else {
            $von = Verbrauchsdaten::monatsanfang();
            $f   = $this->filter();
            $erg = Verbrauchsdaten::auftraege($id, $von, $von->addMonths(1), $f);
            $zeilen = [];
            foreach ($erg['zeilen'] as $a) {
                $zeilen[] = [$kennung, Time::parse($a['zeit'])->format('d.m.Y H:i'), $a['benutzer'], $a['api'] ? 'API-Zugang' : 'Benutzer', $a['person'], $a['funktion'], $a['titel'], $a['kostenfrei'] ? 'nein' : 'ja', round($a['vk_cent'] / 100, 4)];
            }
            $csv  = Verbrauchsdaten::csv(['Kennung', 'Zeitpunkt', 'Benutzer', 'Art', 'Person (bei API-Zugang)', 'Funktion', 'Auftrag', 'Kostenpflichtig', 'Verbrauch (EUR, netto)'], $zeilen);
            $name = 'ki-verbrauch-' . $kennung . '-' . $von->format('Y-m') . '.csv';
        }

        return $this->response->setHeader('Content-Type', 'text/csv; charset=utf-8')->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')->setHeader('Cache-Control', 'no-store')->setBody($csv);
    }

    /** Monatssummen für die Startseite (Form wie bisher) */
    public static function monat(int $webseiteId, Time $von, Time $bis): array
    {
        return Verbrauchsdaten::monat($webseiteId, $von, $bis);
    }

    private function filter(): array
    {
        $g = $this->request->getGet();

        return [
            'benutzer'   => trim((string) ($g['benutzer'] ?? '')),
            'zugang'     => trim((string) ($g['zugang'] ?? '')),
            'typ'        => in_array($g['typ'] ?? '', ['text', 'bild'], true) ? $g['typ'] : '',
            'q'          => mb_substr(trim((string) ($g['q'] ?? '')), 0, 100),
            'von'        => trim((string) ($g['von'] ?? '')),
            'bis'        => trim((string) ($g['bis'] ?? '')),
            'kostenfrei' => ($g['kostenfrei'] ?? '') === '1',
        ];
    }
}
