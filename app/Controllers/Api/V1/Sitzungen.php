<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\Protokoll;
use App\Libraries\Sperre;
use App\Models\SitzungModel;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Vertrag 4: Sitzungen anlegen, ändern, einsehen, beenden. */
class Sitzungen extends ApiController
{
    private const OPTIKEN = ['primaer', 'sekundaer', 'neutral', 'warnung'];
    private const STELLEN = ['kopf', 'menue'];

    public function anlegen(string $kennung): ResponseInterface
    {
        return $this->idempotent(fn () => $this->anlegenAusfuehren($kennung));
    }

    private function anlegenAusfuehren(string $kennung): ResponseInterface
    {
        $w = $this->webseite($kennung);
        if (! is_array($w)) {
            return $w;
        }
        if ($w['geloescht_am'] !== null) {
            return $this->fehler(409, 'geloescht', 'Webseite ist gelöscht (Frist läuft).');
        }
        $b = $this->body();
        if (isset($b['__ungueltig'])) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $felder = [];
        $benutzerId   = trim((string) ($b['benutzer']['id'] ?? ''));
        $benutzerName = trim((string) ($b['benutzer']['name'] ?? ''));
        if ($benutzerId === '' || strlen($benutzerId) > 64) {
            $felder['benutzer.id'] = 'Pflicht, höchstens 64 Zeichen';
        }
        if ($benutzerName === '' || mb_strlen($benutzerName) > 191) {
            $felder['benutzer.name'] = 'Pflicht, höchstens 191 Zeichen';
        }
        $rechte = $this->pruefeRechte($b['rechte'] ?? [], $felder);
        $stufen = array_values(array_unique((array) ($b['ki']['modelle'] ?? ['standard'])));
        foreach ($stufen as $s) {
            if (! in_array($s, SitzungModel::STUFEN, true)) {
                $felder['ki.modelle'] = 'Erlaubt: ' . implode(', ', SitzungModel::STUFEN);
            }
        }
        $cfg   = config('Skaldwerk');
        $dauer = (int) ($b['dauer_min'] ?? $cfg->sitzungStandardMin);
        if ($dauer < 5 || $dauer > $cfg->sitzungMaxMin) {
            $felder['dauer_min'] = '5 bis ' . $cfg->sitzungMaxMin;
        }
        $knoepfe = $this->pruefeKnoepfe($b['knoepfe'] ?? [], $felder);
        $rueckkehr = isset($b['rueckkehr_url']) ? (string) $b['rueckkehr_url'] : null;
        if ($rueckkehr !== null && (! str_starts_with($rueckkehr, 'https://') || strlen($rueckkehr) > 1000)) {
            $felder['rueckkehr_url'] = 'nur https, höchstens 1000 Zeichen';
        }
        if (array_key_exists('limit_monat_cent', $b) && $b['limit_monat_cent'] !== null && (! is_int($b['limit_monat_cent']) || $b['limit_monat_cent'] < 0)) {
            $felder['limit_monat_cent'] = 'ganze Zahl ≥ 0 oder null';
        }
        if ($felder !== []) {
            return $this->fehler(422, 'ungueltig', 'Feldfehler.', $felder);
        }
        if (array_key_exists('limit_monat_cent', $b)) {
            (new WebseiteModel())->update($w['id'], ['limit_monat_cent' => $b['limit_monat_cent']]);
        }

        $schluessel = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $id = SitzungModel::neueId();
        $gueltigBis = Time::now()->addSeconds($cfg->anmeldeUrlS);
        (new SitzungModel())->insert([
            'id'                  => $id,
            'webseite_id'         => $w['id'],
            'benutzer_id'         => $benutzerId,
            'benutzer_name'       => $benutzerName,
            'rechte'              => json_encode($rechte),
            'ki_modelle'          => json_encode($stufen),
            'knoepfe'             => json_encode($knoepfe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rueckkehr_url'       => $rueckkehr,
            'dauer_min'           => $dauer,
            'anmelde_hash'        => hash('sha256', $schluessel),
            'anmelde_gueltig_bis' => $gueltigBis->toDateTimeString(),
        ]);

        return $this->response->setStatusCode(201)->setJSON([
            'sitzung_id'  => $id,
            'anmelde_url' => 'https://' . $w['kennung'] . '.' . $cfg->domain . '/anmelden/' . $schluessel,
            'gueltig_bis' => $gueltigBis->format(DATE_ATOM),
        ]);
    }

    public function liste(string $kennung): ResponseInterface
    {
        $w = $this->webseite($kennung);
        if (! is_array($w)) {
            return $w;
        }
        $zeilen = (new SitzungModel())->where('webseite_id', $w['id'])->where('beendet_am', null)->where('angemeldet_am IS NOT NULL')->where('laeuft_ab >', Time::now()->toDateTimeString())->orderBy('angemeldet_am', 'DESC')->findAll();

        return $this->response->setJSON(['sitzungen' => array_map(static fn (array $s) => [
            'sitzung_id'    => $s['id'],
            'benutzer'      => ['id' => $s['benutzer_id'], 'name' => $s['benutzer_name']],
            'rechte'        => SitzungModel::rechte($s),
            'angemeldet_am' => self::iso($s['angemeldet_am']),
            'zuletzt_aktiv' => self::iso($s['zuletzt_aktiv']),
            'laeuft_ab'     => self::iso($s['laeuft_ab']),
            'ip'            => $s['ip'],
            'client'        => $s['client'],
        ], $zeilen)]);
    }

    public function aendern(string $id): ResponseInterface
    {
        $s = $this->sitzung($id);
        if (! is_array($s)) {
            return $s;
        }
        $b = $this->body();
        if (isset($b['__ungueltig'])) {
            return $this->fehler(422, 'ungueltig', 'Body ist kein gültiges JSON.');
        }
        $felder = [];
        $daten  = [];
        if (array_key_exists('knoepfe', $b)) {
            $daten['knoepfe'] = json_encode($this->pruefeKnoepfe($b['knoepfe'], $felder), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (array_key_exists('rechte', $b)) {
            $daten['rechte'] = json_encode($this->pruefeRechte($b['rechte'], $felder));
        }
        if ($felder !== []) {
            return $this->fehler(422, 'ungueltig', 'Feldfehler.', $felder);
        }
        if ($daten !== []) {
            (new SitzungModel())->update($id, $daten);
        }

        return $this->response->setJSON(['sitzung_id' => $id, 'geaendert' => array_keys($daten)]);
    }

    public function beenden(string $id): ResponseInterface
    {
        $s = $this->sitzung($id);
        if (! is_array($s)) {
            return $s;
        }
        $this->sitzungBeenden($s, 'verwaltung');

        return $this->response->setStatusCode(204);
    }

    public function alleBeenden(string $kennung): ResponseInterface
    {
        $w = $this->webseite($kennung);
        if (! is_array($w)) {
            return $w;
        }
        $n = 0;
        foreach ((new SitzungModel())->where('webseite_id', $w['id'])->where('beendet_am', null)->findAll() as $s) {
            $this->sitzungBeenden($s, 'verwaltung');
            $n++;
        }

        return $this->response->setJSON(['beendet' => $n]);
    }

    public static function sitzungBeenden(array $s, string $durch): void
    {
        (new SitzungModel())->update($s['id'], ['beendet_am' => Time::now()->toDateTimeString()]);
        (new Sperre())->freigeben((int) $s['webseite_id'], 'sitzung', $s['id']);
        db_connect()->table('vorschauen')->where('sitzung_id', $s['id'])->where('widerrufen_am', null)->update(['widerrufen_am' => Time::now()->toDateTimeString()]);
        if ($s['angemeldet_am'] !== null) {
            Protokoll::schreiben((int) $s['webseite_id'], 'abmeldung', ['id' => $s['benutzer_id'], 'name' => $s['benutzer_name']], ['durch' => $durch, 'sitzung_id' => $s['id']]);
        }
    }

    /** @return array|ResponseInterface */
    private function webseite(string $kennung)
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);

        return $w ?? $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
    }

    /** @return array|ResponseInterface */
    private function sitzung(string $id)
    {
        $s = (new SitzungModel())->find($id);
        if ($s === null || (new WebseiteModel())->where('id', $s['webseite_id'])->where('verwaltung_id', $this->verwaltung()['id'])->first() === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Sitzung unbekannt.');
        }

        return $s;
    }

    private function pruefeRechte($rechte, array &$felder): array
    {
        $rechte = array_values(array_unique(array_map('strval', (array) $rechte)));
        foreach ($rechte as $r) {
            if (! in_array($r, SitzungModel::RECHTE, true)) {
                $felder['rechte'] = 'Unbekanntes Recht: ' . $r . '. Erlaubt: ' . implode(', ', SitzungModel::RECHTE);
            }
        }

        return $rechte;
    }

    private function pruefeKnoepfe($knoepfe, array &$felder): array
    {
        if (! is_array($knoepfe)) {
            $felder['knoepfe'] = 'Liste erwartet';

            return [];
        }
        if (count($knoepfe) > 8) {
            $felder['knoepfe'] = 'Höchstens 8 Knöpfe';
        }
        $sauber = [];
        foreach (array_values($knoepfe) as $i => $k) {
            $text = trim((string) ($k['text'] ?? ''));
            $url  = (string) ($k['url'] ?? '');
            if ($text === '' || mb_strlen($text) > 60) {
                $felder["knoepfe.$i.text"] = 'Pflicht, höchstens 60 Zeichen';
            }
            if (! str_starts_with($url, 'https://') || strlen($url) > 1000) {
                $felder["knoepfe.$i.url"] = 'nur https';
            }
            $optik  = (string) ($k['optik'] ?? 'neutral');
            $stelle = (string) ($k['stelle'] ?? 'kopf');
            $ziel   = (string) ($k['ziel'] ?? '_self');
            if (! in_array($optik, self::OPTIKEN, true)) {
                $felder["knoepfe.$i.optik"] = implode(' | ', self::OPTIKEN);
            }
            if (! in_array($stelle, self::STELLEN, true)) {
                $felder["knoepfe.$i.stelle"] = implode(' | ', self::STELLEN);
            }
            if (! in_array($ziel, ['_self', '_blank'], true)) {
                $felder["knoepfe.$i.ziel"] = '_self | _blank';
            }
            $sauber[] = [
                'text'         => $text,
                'optik'        => $optik,
                'symbol'       => isset($k['symbol']) ? preg_replace('/[^a-z0-9-]/', '', strtolower((string) $k['symbol'])) : null,
                'stelle'       => $stelle,
                'url'          => $url,
                'parameter'    => is_array($k['parameter'] ?? null) ? array_map('strval', $k['parameter']) : [],
                'ziel'         => $ziel,
                'bestaetigung' => isset($k['bestaetigung']) ? mb_substr((string) $k['bestaetigung'], 0, 300) : null,
            ];
        }

        return $sauber;
    }
}
