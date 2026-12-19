<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\I18n\Time;
use CodeIgniter\Model;

class SitzungModel extends Model
{
    protected $table         = 'sitzungen';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useAutoIncrement = false;
    protected $allowedFields = ['id', 'webseite_id', 'benutzer_id', 'benutzer_name', 'rechte', 'ki_modelle', 'knoepfe', 'rueckkehr_url', 'dauer_min', 'anmelde_hash', 'anmelde_gueltig_bis', 'cookie_hash', 'angemeldet_am', 'zuletzt_aktiv', 'laeuft_ab', 'beendet_am', 'ip', 'client'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    public const RECHTE = ['bearbeiten', 'hochladen', 'ki', 'stand_einfrieren', 'vorschau_kunde', 'api_zugang'];
    public const STUFEN = ['standard', 'gruendlich'];

    public static function neueId(): string
    {
        return 's_' . bin2hex(random_bytes(10));
    }

    /** Angemeldete, laufende Sitzung zum Cookie-Wert */
    public function zuCookie(string $cookieWert): ?array
    {
        $s = $this->where('cookie_hash', hash('sha256', $cookieWert))->where('beendet_am', null)->first();
        if ($s === null || $s['laeuft_ab'] === null || Time::parse($s['laeuft_ab'])->isBefore(Time::now())) {
            return null;
        }

        return $s;
    }

    /** @return list<string> */
    public static function rechte(array $sitzung): array
    {
        return array_values((array) json_decode((string) $sitzung['rechte'], true));
    }

    public static function darf(array $sitzung, string $recht): bool
    {
        return in_array($recht, self::rechte($sitzung), true);
    }
}
