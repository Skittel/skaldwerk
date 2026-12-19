<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Ki\Kosten;
use CodeIgniter\I18n\Time;

/** Verbrauch der Webseite in Euro (VK): dieser und der letzte Monat, je Person (Stefan, 19.12.2026). */
class Verbrauch extends EditorBasis
{
    private const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public function index(): string
    {
        $jetzt  = Time::now();
        $erster = Time::create((int) $jetzt->getYear(), (int) $jetzt->getMonth(), 1);
        $monate = [];
        foreach ([$erster, $erster->subMonths(1)] as $von) {
            $monate[] = self::monat((int) $this->webseite['id'], $von, $von->addMonths(1));
        }

        return view('editor/verbrauch', $this->ansicht() + ['monate' => $monate, 'limit' => Kosten::limitStand($this->webseite)]);
    }

    /** @return array{name: string, laeufe: int, bilder: int, token_ein: int, token_aus: int, vk_cent: float, personen: list<array<string, mixed>>} */
    public static function monat(int $webseiteId, Time $von, Time $bis): array
    {
        $db    = db_connect();
        $basis = static fn () => $db->table('log')->where('webseite_id', $webseiteId)->whereIn('aktion', ['ki_lauf', 'ki_bild'])->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString());
        $s     = $basis()->select("COUNT(*) AS laeufe, SUM(aktion = 'ki_bild') AS bilder, COALESCE(SUM(token_ein),0) AS token_ein, COALESCE(SUM(token_aus),0) AS token_aus, COALESCE(SUM(kosten_vk_cent),0) AS vk")->get()->getRowArray() ?? [];
        $je    = $basis()->select("benutzer_name, zugang_bemerkung, COUNT(*) AS laeufe, COALESCE(SUM(kosten_vk_cent),0) AS vk")->groupBy('benutzer_name, zugang_bemerkung')->orderBy('vk', 'DESC')->limit(12)->get()->getResultArray();

        return [
            'name'      => self::MONATE[$von->getMonth() - 1] . ' ' . $von->getYear(),
            'laeufe'    => (int) ($s['laeufe'] ?? 0),
            'bilder'    => (int) ($s['bilder'] ?? 0),
            'token_ein' => (int) ($s['token_ein'] ?? 0),
            'token_aus' => (int) ($s['token_aus'] ?? 0),
            'vk_cent'   => round((float) ($s['vk'] ?? 0), 4),
            'personen'  => array_map(static fn (array $z): array => ['name' => $z['zugang_bemerkung'] !== null ? 'Zugang „' . $z['zugang_bemerkung'] . '“' : (string) ($z['benutzer_name'] ?? '–'), 'laeufe' => (int) $z['laeufe'], 'vk_cent' => round((float) $z['vk'], 4)], $je),
        ];
    }
}
