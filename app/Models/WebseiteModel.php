<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class WebseiteModel extends Model
{
    protected $table         = 'webseiten';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['verwaltung_id', 'kennung', 'name', 'sprache', 'startstand', 'limit_monat_cent', 'faktor', 'verlauf_tage', 'stilprofil', 'oeffentlich', 'oeffentlich_stand', 'zugriffslog_stunden', 'nicht_oeffentlich_url', 'geloescht_am'];
    protected $useTimestamps = true;

    /** Kennung laut Vertrag 3: [a-z][a-z0-9]{2,11} */
    public static function kennungGueltig(string $kennung): bool
    {
        return preg_match('/^[a-z][a-z0-9]{2,11}$/', $kennung) === 1;
    }

    /** Webseite einer Verwaltung über die Kennung, gelöschte eingeschlossen (Frist läuft) */
    public function fuerVerwaltung(int $verwaltungId, string $kennung): ?array
    {
        return $this->where('verwaltung_id', $verwaltungId)->where('kennung', $kennung)->first();
    }
}
