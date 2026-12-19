<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use CodeIgniter\I18n\Time;

/** EK aus Token-Preisen, VK über den Faktor der Webseite, Tagesverbrauch gegen das Limit (Vertrag 6, 12). */
final class Kosten
{
    /** EK in Cent (Dezimal) für einen API-Aufruf */
    public static function ekCent(string $modell, int $ein, int $aus, int $cacheLesen, int $cacheSchreiben, int $suchen = 0): float
    {
        $cfg = config('Ki');
        $p   = $cfg->preise[$modell] ?? $cfg->preise[$cfg->anthropic['modellGruendlich']];
        $usd = ($ein * $p['ein'] + $aus * $p['aus'] + $cacheLesen * $p['cache_lesen'] + $cacheSchreiben * $p['cache_schreiben']) / 1_000_000
            + $suchen * $cfg->suchePreisUsdJe1000 / 1000;

        return round($usd * (float) $cfg->kurs['usd'] * 100, 4);
    }

    public static function vkCent(float $ekCent, float $faktor): float
    {
        return round($ekCent * $faktor, 4);
    }

    /** Heutiger VK-Verbrauch der Webseite in Cent (Kalendertag Europe/Berlin), fertige Läufe aus dem Log plus laufende */
    public static function heuteVkCent(int $webseiteId): float
    {
        $db    = db_connect();
        $start = Time::today()->toDateTimeString();
        $log   = (float) ($db->table('log')->selectSum('kosten_vk_cent')->where('webseite_id', $webseiteId)->where('zeit >=', $start)->get()->getRow()->kosten_vk_cent ?? 0);
        $lauf  = (float) ($db->table('ki_laeufe')->selectSum('kosten_vk_cent')->where('webseite_id', $webseiteId)->whereIn('status', ['wartet', 'laeuft'])->get()->getRow()->kosten_vk_cent ?? 0);

        return round($log + $lauf, 4);
    }

    /** @return array{limit: ?int, verbraucht: float, frei: ?float, erschoepft: bool, reset: string} */
    public static function limitStand(array $webseite): array
    {
        $limit = $webseite['limit_tag_cent'] === null ? null : (int) $webseite['limit_tag_cent'];
        $verbraucht = self::heuteVkCent((int) $webseite['id']);

        return [
            'limit'      => $limit,
            'verbraucht' => $verbraucht,
            'frei'       => $limit === null ? null : max(0, $limit - $verbraucht),
            'erschoepft' => $limit !== null && $verbraucht >= $limit,
            'reset'      => Time::tomorrow()->format(DATE_ATOM),
        ];
    }

    public static function euro(float $cent): string
    {
        return number_format($cent / 100, 2, ',', '.') . ' €';
    }
}
