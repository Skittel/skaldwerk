<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\Arbeitsstand;
use App\Libraries\Sperre;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Vertrag 3: Webseiten anlegen, lesen, ändern, löschen. */
class Webseiten extends ApiController
{
    private WebseiteModel $webseiten;

    public function __construct()
    {
        $this->webseiten = new WebseiteModel();
    }

    public function liste(): ResponseInterface
    {
        $zeilen = $this->webseiten->where('verwaltung_id', $this->verwaltung()['id'])->where('geloescht_am', null)->orderBy('kennung')->findAll();

        return $this->response->setJSON(['webseiten' => array_map(fn (array $w) => $this->kurz($w), $zeilen)]);
    }

    public function anlegen(): ResponseInterface
    {
        return $this->idempotent(fn () => $this->anlegenAusfuehren());
    }

    private function anlegenAusfuehren(): ResponseInterface
    {
        $b = $this->body();
        if (isset($b['__ungueltig'])) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $felder = [];
        $kennung = strtolower(trim((string) ($b['kennung'] ?? '')));
        if (! WebseiteModel::kennungGueltig($kennung)) {
            $felder['kennung'] = 'Erlaubt: [a-z][a-z0-9]{2,11}';
        }
        $name = trim((string) ($b['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 191) {
            $felder['name'] = 'Pflicht, höchstens 191 Zeichen';
        }
        $startstand = (string) ($b['startstand'] ?? 'coming-soon');
        if (! in_array($startstand, ['coming-soon', 'leer', 'paket'], true)) {
            $felder['startstand'] = 'coming-soon | leer | paket';
        }
        $pruef = $this->pruefeOptionen($b, $felder);
        if ($felder !== []) {
            return $this->fehler(422, 'ungueltig', 'Feldfehler.', $felder);
        }
        $vorhanden = $this->webseiten->where('kennung', $kennung)->first();
        if ($vorhanden !== null) {
            // Eigene Webseite in der Löschfrist: wiederherstellen statt 409 (19.12.2026) – die Verwaltung
            // hat die Betriebsart zurückgewechselt; Arbeitsstand und Verlauf sind noch da.
            if ((int) $vorhanden['verwaltung_id'] === (int) $this->verwaltung()['id'] && $vorhanden['geloescht_am'] !== null) {
                $this->webseiten->update($vorhanden['id'], array_merge(['geloescht_am' => null, 'name' => $name, 'sprache' => (string) ($b['sprache'] ?? $vorhanden['sprache'])], $pruef));

                return $this->response->setJSON(['wiederhergestellt' => true] + $this->voll($this->webseiten->find($vorhanden['id'])));
            }

            return $this->fehler(409, 'kennung_vergeben', 'Die Kennung ist bereits vergeben.');
        }

        $id = (int) $this->webseiten->insert(array_merge([
            'verwaltung_id' => $this->verwaltung()['id'],
            'kennung'       => $kennung,
            'name'          => $name,
            'sprache'       => (string) ($b['sprache'] ?? 'de'),
            'startstand'    => $startstand,
        ], $pruef));
        $webseite = $this->webseiten->find($id);

        (new Arbeitsstand($webseite))->anlegenStartstand($startstand, ['typ' => 'verwaltung', 'id' => (string) $this->verwaltung()['kid'], 'name' => $this->verwaltung()['name']]);

        return $this->response->setStatusCode(201)->setJSON($this->voll($webseite));
    }

    public function lesen(string $kennung): ResponseInterface
    {
        $w = $this->webseiten->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }

        return $this->response->setJSON($this->voll($w));
    }

    public function aendern(string $kennung): ResponseInterface
    {
        $w = $this->webseiten->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        if ($w['geloescht_am'] !== null) {
            return $this->fehler(409, 'geloescht', 'Webseite ist gelöscht (Frist läuft).');
        }
        $b = $this->body();
        if (isset($b['__ungueltig'])) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $felder = [];
        $daten  = $this->pruefeOptionen($b, $felder);
        if (array_key_exists('name', $b)) {
            $name = trim((string) $b['name']);
            if ($name === '' || mb_strlen($name) > 191) {
                $felder['name'] = 'Pflicht, höchstens 191 Zeichen';
            }
            $daten['name'] = $name;
        }
        if (array_key_exists('sprache', $b)) {
            $daten['sprache'] = (string) $b['sprache'];
        }
        if (array_key_exists('stilprofil', $b)) {
            $daten['stilprofil'] = $b['stilprofil'] === null ? null : (string) $b['stilprofil'];
        }
        if ($felder !== []) {
            return $this->fehler(422, 'ungueltig', 'Feldfehler.', $felder);
        }
        if ($daten !== []) {
            $this->webseiten->update($w['id'], $daten);
        }

        return $this->response->setJSON($this->voll($this->webseiten->find($w['id'])));
    }

    public function loeschen(string $kennung): ResponseInterface
    {
        $w = $this->webseiten->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        $sofort = (string) $this->request->getGet('sofort') === '1';
        (new Sperre())->loesen((int) $w['id']);
        db_connect()->table('sitzungen')->where('webseite_id', $w['id'])->where('beendet_am', null)->update(['beendet_am' => Time::now()->toDateTimeString()]);
        if ($sofort) {
            (new Arbeitsstand($w))->endgueltigLoeschen();
            $this->webseiten->delete($w['id']);

            return $this->response->setStatusCode(204);
        }
        if ($w['geloescht_am'] === null) {
            $this->webseiten->update($w['id'], ['geloescht_am' => Time::now()->toDateTimeString()]);
        }

        return $this->response->setJSON(['kennung' => $kennung, 'geloescht_am' => self::iso($w['geloescht_am'] ?? Time::now()->toDateTimeString()), 'endgueltig_am' => Time::parse($w['geloescht_am'] ?? 'now')->addDays(config('Skaldwerk')->loeschfristTage)->format(DATE_ATOM)]);
    }

    /** limit_monat_cent, faktor, verlauf_tage prüfen; liefert die zu speichernden Felder */
    private function pruefeOptionen(array $b, array &$felder): array
    {
        $daten = [];
        if (array_key_exists('limit_monat_cent', $b)) {
            if ($b['limit_monat_cent'] !== null && (! is_int($b['limit_monat_cent']) || $b['limit_monat_cent'] < 0)) {
                $felder['limit_monat_cent'] = 'ganze Zahl ≥ 0 oder null';
            }
            $daten['limit_monat_cent'] = $b['limit_monat_cent'];
        }
        if (array_key_exists('faktor', $b)) {
            if (! is_numeric($b['faktor']) || (float) $b['faktor'] <= 0 || (float) $b['faktor'] > 99999) {
                $felder['faktor'] = 'Dezimalzahl > 0';
            }
            $daten['faktor'] = number_format((float) $b['faktor'], 3, '.', '');
        }
        if (array_key_exists('verlauf_tage', $b)) {
            if ($b['verlauf_tage'] !== null && (! is_int($b['verlauf_tage']) || $b['verlauf_tage'] < 1)) {
                $felder['verlauf_tage'] = 'ganze Zahl ≥ 1 oder null';
            }
            $daten['verlauf_tage'] = $b['verlauf_tage'];
        }
        // Hosting-Felder (Entscheidung 19.12.2026): angenommen und gespeichert, Auslieferung folgt später
        if (array_key_exists('oeffentlich', $b)) {
            if (! is_bool($b['oeffentlich'])) {
                $felder['oeffentlich'] = 'true | false';
            }
            $daten['oeffentlich'] = $b['oeffentlich'] ? 1 : 0;
        }
        if (array_key_exists('oeffentlich_stand', $b)) {
            if ($b['oeffentlich_stand'] !== null && (! is_int($b['oeffentlich_stand']) || $b['oeffentlich_stand'] < 1)) {
                $felder['oeffentlich_stand'] = 'Standnummer ≥ 1 oder null (= neuester)';
            }
            $daten['oeffentlich_stand'] = $b['oeffentlich_stand'];
        }
        if (array_key_exists('zugriffslog_stunden', $b)) {
            if (! is_int($b['zugriffslog_stunden']) || $b['zugriffslog_stunden'] < 0 || $b['zugriffslog_stunden'] > 2160) {
                $felder['zugriffslog_stunden'] = 'ganze Zahl 0 bis 2160 (90 Tage)';
            }
            $daten['zugriffslog_stunden'] = $b['zugriffslog_stunden'];
        }
        if (array_key_exists('nicht_oeffentlich_url', $b)) {
            if ($b['nicht_oeffentlich_url'] !== null && (! str_starts_with((string) $b['nicht_oeffentlich_url'], 'https://') || strlen((string) $b['nicht_oeffentlich_url']) > 1000)) {
                $felder['nicht_oeffentlich_url'] = 'nur https, höchstens 1000 Zeichen, oder null';
            }
            $daten['nicht_oeffentlich_url'] = $b['nicht_oeffentlich_url'];
        }

        return $daten;
    }

    private function kurz(array $w): array
    {
        $stand = (new Arbeitsstand($w))->kennzahlen();

        return [
            'kennung'      => $w['kennung'],
            'name'         => $w['name'],
            'angelegt_am'  => self::iso($w['created_at']),
            'geaendert_am' => $stand['geaendert_am'],
            'letzter_stand'=> $stand['letzter_stand'],
        ];
    }

    private function voll(array $w): array
    {
        $arbeit = new Arbeitsstand($w);
        $stand  = $arbeit->kennzahlen();
        $sperre = (new Sperre())->lesen((int) $w['id']);

        return [
            'kennung'        => $w['kennung'],
            'name'           => $w['name'],
            'sprache'        => $w['sprache'],
            'startstand'     => $w['startstand'],
            'limit_monat_cent' => $w['limit_monat_cent'] === null ? null : (int) $w['limit_monat_cent'],
            'faktor'         => (float) $w['faktor'],
            'verlauf_tage'   => $w['verlauf_tage'] === null ? null : (int) $w['verlauf_tage'],
            'stilprofil'     => $w['stilprofil'],
            'hosting'        => [
                'oeffentlich'           => (bool) ($w['oeffentlich'] ?? 0),
                'oeffentlich_stand'     => isset($w['oeffentlich_stand']) ? (int) $w['oeffentlich_stand'] : null,
                'zugriffslog_stunden'   => (int) ($w['zugriffslog_stunden'] ?? 72),
                'nicht_oeffentlich_url' => $w['nicht_oeffentlich_url'] ?? null,
                'aktiv'                 => false,
            ],
            'editor_url'     => 'https://' . $w['kennung'] . '.' . config('Skaldwerk')->domain . '/',
            'angelegt_am'    => self::iso($w['created_at']),
            'geloescht_am'   => self::iso($w['geloescht_am']),
            'arbeitsstand'   => $stand,
            'bearbeitung'    => $sperre,
        ];
    }
}
