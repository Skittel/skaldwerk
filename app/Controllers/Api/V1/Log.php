<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\Ki\Kosten;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Vertrag 6: Log und Verbrauch. */
class Log extends ApiController
{
    private const SEITE = 200;

    public function log(string $kennung): ResponseInterface
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        $seite = max(1, (int) $this->request->getGet('seite'));
        $q = db_connect()->table('log')->where('webseite_id', $w['id']);
        if (($seit = $this->zeit('seit')) !== null) {
            $q->where('zeit >=', $seit->toDateTimeString());
        }
        if (($bis = $this->zeit('bis')) !== null) {
            $q->where('zeit <=', $bis->toDateTimeString());
        }
        if (($aktion = (string) $this->request->getGet('aktion')) !== '') {
            $q->whereIn('aktion', array_filter(array_map('trim', explode(',', $aktion))));
        }
        $gesamt = (clone $q)->countAllResults(false);
        $zeilen = $q->orderBy('id', 'DESC')->limit(self::SEITE, ($seite - 1) * self::SEITE)->get()->getResultArray();

        return $this->response->setJSON([
            'seite' => $seite, 'je_seite' => self::SEITE, 'gesamt' => $gesamt,
            'eintraege' => array_map([self::class, 'eintrag'], $zeilen),
        ]);
    }

    public function verbrauch(string $kennung): ResponseInterface
    {
        $w = (new WebseiteModel())->fuerVerwaltung((int) $this->verwaltung()['id'], $kennung);
        if ($w === null) {
            return $this->fehler(404, 'nicht_gefunden', 'Webseite unbekannt.');
        }
        [$von, $bis] = $this->zeitraum();
        $db = db_connect();
        $basis = static fn () => $db->table('log')->where('webseite_id', $w['id'])->whereIn('aktion', ['ki_lauf', 'ki_bild'])->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString());
        $jeTag = $basis()->select("DATE(zeit) AS tag, COUNT(*) AS laeufe, SUM(aktion = 'ki_bild') AS bildlaeufe, COALESCE(SUM(token_ein),0) AS token_ein, COALESCE(SUM(token_aus),0) AS token_aus, COALESCE(SUM(token_cache),0) AS token_cache, COALESCE(SUM(kosten_ek_cent),0) AS kosten_ek_cent, COALESCE(SUM(kosten_vk_cent),0) AS kosten_vk_cent")->groupBy('DATE(zeit)')->orderBy('tag')->get()->getResultArray();
        $jeBenutzer = $basis()->select("benutzer_id, benutzer_name, zugang_id, zugang_bemerkung, COUNT(*) AS laeufe, COALESCE(SUM(token_ein),0) AS token_ein, COALESCE(SUM(token_aus),0) AS token_aus, COALESCE(SUM(kosten_ek_cent),0) AS kosten_ek_cent, COALESCE(SUM(kosten_vk_cent),0) AS kosten_vk_cent")->groupBy('benutzer_id, benutzer_name, zugang_id, zugang_bemerkung')->orderBy('kosten_vk_cent', 'DESC')->get()->getResultArray();
        $bilder = $basis()->select("COUNT(*) AS laeufe, COALESCE(SUM(JSON_EXTRACT(details, '$.bilder')),0) AS bilder, COALESCE(SUM(JSON_EXTRACT(details, '$.megapixel')),0) AS megapixel")->get()->getRowArray();
        $stand = Kosten::limitStand($w);

        return $this->response->setJSON([
            'von' => $von->format('Y-m-d'), 'bis' => $bis->subDays(1)->format('Y-m-d'),
            'je_tag' => array_map([self::class, 'summe'], $jeTag),
            'je_benutzer' => array_map(static fn (array $z) => ['benutzer' => $z['benutzer_id'] === null && $z['zugang_id'] === null ? null : ['id' => $z['benutzer_id'], 'name' => $z['benutzer_name']], 'zugang' => $z['zugang_id'] === null ? null : ['id' => (int) $z['zugang_id'], 'bemerkung' => $z['zugang_bemerkung']]] + self::summe($z), $jeBenutzer),
            'bilder' => ['anzahl' => (int) ($bilder['bilder'] ?? 0), 'megapixel' => round((float) ($bilder['megapixel'] ?? 0), 3)],
            'monat' => ['kosten_vk_cent' => $stand['verbraucht'], 'limit_monat_cent' => $stand['limit'], 'frei_cent' => $stand['frei'], 'erschoepft' => $stand['erschoepft'], 'reset' => $stand['reset']],
            'faktor' => (float) $w['faktor'],
        ]);
    }

    /** Über alle Webseiten der Verwaltung, je Webseite eine Zeile */
    public function verbrauchAlle(): ResponseInterface
    {
        [$von, $bis] = $this->zeitraum();
        $db = db_connect();
        $zeilen = $db->table('log l')->select("w.kennung, w.name, w.faktor, w.limit_monat_cent, COUNT(l.id) AS laeufe, SUM(l.aktion = 'ki_bild') AS bildlaeufe, COALESCE(SUM(l.token_ein),0) AS token_ein, COALESCE(SUM(l.token_aus),0) AS token_aus, COALESCE(SUM(l.token_cache),0) AS token_cache, COALESCE(SUM(l.kosten_ek_cent),0) AS kosten_ek_cent, COALESCE(SUM(l.kosten_vk_cent),0) AS kosten_vk_cent")
            ->join('webseiten w', 'w.id = l.webseite_id')->where('w.verwaltung_id', $this->verwaltung()['id'])->whereIn('l.aktion', ['ki_lauf', 'ki_bild'])
            ->where('l.zeit >=', $von->toDateTimeString())->where('l.zeit <', $bis->toDateTimeString())->groupBy('w.id')->orderBy('kosten_vk_cent', 'DESC')->get()->getResultArray();
        $summe = ['laeufe' => 0, 'token_ein' => 0, 'token_aus' => 0, 'token_cache' => 0, 'kosten_ek_cent' => 0.0, 'kosten_vk_cent' => 0.0];
        foreach ($zeilen as $z) {
            foreach ($summe as $k => $v) {
                $summe[$k] += is_float($v) ? (float) $z[$k] : (int) $z[$k];
            }
        }
        $summe['kosten_ek_cent'] = round($summe['kosten_ek_cent'], 4);
        $summe['kosten_vk_cent'] = round($summe['kosten_vk_cent'], 4);

        return $this->response->setJSON([
            'von' => $von->format('Y-m-d'), 'bis' => $bis->subDays(1)->format('Y-m-d'),
            'webseiten' => array_map(static fn (array $z) => ['kennung' => $z['kennung'], 'name' => $z['name'], 'faktor' => (float) $z['faktor'], 'limit_monat_cent' => $z['limit_monat_cent'] === null ? null : (int) $z['limit_monat_cent']] + self::summe($z), $zeilen),
            'summe' => $summe,
        ]);
    }

    private static function summe(array $z): array
    {
        $s = ['laeufe' => (int) $z['laeufe'], 'token_ein' => (int) $z['token_ein'], 'token_aus' => (int) $z['token_aus'], 'kosten_ek_cent' => round((float) $z['kosten_ek_cent'], 4), 'kosten_vk_cent' => round((float) $z['kosten_vk_cent'], 4)];
        if (isset($z['tag'])) {
            $s = ['tag' => $z['tag']] + $s;
        }
        if (isset($z['token_cache'])) {
            $s['token_cache'] = (int) $z['token_cache'];
        }
        if (isset($z['bildlaeufe'])) {
            $s['bildlaeufe'] = (int) $z['bildlaeufe'];
        }

        return $s;
    }

    public static function eintrag(array $z): array
    {
        $e = [
            'id' => (int) $z['id'], 'zeit' => Time::parse($z['zeit'])->format(DATE_ATOM),
            'benutzer' => $z['benutzer_id'] === null && $z['benutzer_name'] === null ? null : ['id' => $z['benutzer_id'], 'name' => $z['benutzer_name']],
            'zugang' => $z['zugang_id'] === null ? null : ['id' => (int) $z['zugang_id'], 'bemerkung' => $z['zugang_bemerkung']],
            'aktion' => $z['aktion'], 'details' => $z['details'] === null ? null : json_decode((string) $z['details'], true),
            'dateien' => $z['dateien'] === null ? null : json_decode((string) $z['dateien'], true),
            'schnappschuss_vorher' => $z['schnappschuss_vorher'] === null ? null : (int) $z['schnappschuss_vorher'],
            'schnappschuss_nachher' => $z['schnappschuss_nachher'] === null ? null : (int) $z['schnappschuss_nachher'],
        ];
        if ($z['lauf_id'] !== null) {
            $e['ki'] = [
                'lauf_id' => $z['lauf_id'], 'modell_stufe' => $z['modell_stufe'], 'modell' => $z['modell'],
                'token_ein' => $z['token_ein'] === null ? null : (int) $z['token_ein'], 'token_aus' => $z['token_aus'] === null ? null : (int) $z['token_aus'], 'token_cache' => $z['token_cache'] === null ? null : (int) $z['token_cache'],
                'kosten_ek_cent' => $z['kosten_ek_cent'] === null ? null : (float) $z['kosten_ek_cent'], 'kosten_vk_cent' => $z['kosten_vk_cent'] === null ? null : (float) $z['kosten_vk_cent'], 'faktor' => $z['faktor'] === null ? null : (float) $z['faktor'],
                'dauer_s' => $z['dauer_s'] === null ? null : (int) $z['dauer_s'], 'ergebnis' => $z['ergebnis'], 'prompt' => $z['prompt'],
            ];
        }

        return $e;
    }

    private function zeit(string $feld): ?Time
    {
        $v = (string) $this->request->getGet($feld);
        if ($v === '') {
            return null;
        }
        try {
            return Time::parse($v);
        } catch (\Throwable) {
            return null;
        }
    }

    /** von/bis als Kalendertage (bis einschließlich); Standard: laufender Monat */
    private function zeitraum(): array
    {
        $von = $this->zeit('von') ?? Time::today()->setDay(1);
        $bis = ($this->zeit('bis') ?? Time::today())->setTime(0, 0, 0)->addDays(1);
        if ($bis->isBefore($von)) {
            $bis = $von->addDays(1);
        }

        return [$von->setTime(0, 0, 0), $bis];
    }
}
