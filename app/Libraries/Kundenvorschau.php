<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/** Kundenvorschau-Links (Vertrag 4.1, Recht vorschau_kunde): ohne Cookie abrufbar, befristet, widerrufbar. */
final class Kundenvorschau
{
    public const DAUERN = [1 => '1 Tag', 7 => '7 Tage', 30 => '30 Tage'];

    public static function url(array $v, array $webseite): string
    {
        return 'https://' . $v['zufall'] . '-' . $webseite['kennung'] . '.' . config('Skaldwerk')->domain . '/';
    }

    public static function anlegen(array $webseite, int $tage, string $kommentar, string $ausgegebenVon, ?string $sitzungId, array $logAkteur): array
    {
        $tage = isset(self::DAUERN[$tage]) ? $tage : 7;
        $jetzt = Time::now();
        $zeile = [
            'webseite_id' => $webseite['id'], 'zufall' => Hostweiche::zufall(), 'art' => 'kunde', 'sitzung_id' => $sitzungId,
            'kommentar' => mb_substr($kommentar, 0, 191) ?: null, 'ausgegeben_von' => mb_substr($ausgegebenVon, 0, 191),
            'gueltig_bis' => $jetzt->addDays($tage)->toDateTimeString(), 'created_at' => $jetzt->toDateTimeString(),
        ];
        $db = db_connect();
        $db->table('vorschauen')->insert($zeile);
        $zeile['id'] = (int) $db->insertID();
        Protokoll::schreiben((int) $webseite['id'], 'vorschau_kunde', $logAkteur, ['vorschau_id' => $zeile['id'], 'tage' => $tage, 'kommentar' => $zeile['kommentar'], 'url' => self::url($zeile, $webseite)]);

        return $zeile;
    }

    public static function widerrufen(array $v, array $webseite, array $logAkteur, string $durch): void
    {
        db_connect()->table('vorschauen')->where('id', $v['id'])->update(['widerrufen_am' => Time::now()->toDateTimeString()]);
        Protokoll::schreiben((int) $webseite['id'], 'vorschau_kunde_widerrufen', $logAkteur, ['vorschau_id' => (int) $v['id'], 'kommentar' => $v['kommentar'], 'durch' => $durch]);
    }

    /** @return list<array> Kundenvorschauen der Webseite, neueste zuerst */
    public static function liste(int $webseiteId, bool $nurGueltige = false): array
    {
        $q = db_connect()->table('vorschauen')->where('webseite_id', $webseiteId)->where('art', 'kunde')->orderBy('id', 'DESC');
        if ($nurGueltige) {
            $q->where('widerrufen_am', null)->where('gueltig_bis >', Time::now()->toDateTimeString());
        }

        return $q->limit(200)->get()->getResultArray();
    }

    public static function darstellen(array $v, array $webseite): array
    {
        $gueltig = $v['widerrufen_am'] === null && Time::parse($v['gueltig_bis'])->isAfter(Time::now());

        return [
            'id' => (int) $v['id'], 'url' => $gueltig ? self::url($v, $webseite) : null, 'kommentar' => $v['kommentar'], 'ausgegeben_von' => $v['ausgegeben_von'],
            'angelegt_am' => Time::parse($v['created_at'])->format(DATE_ATOM), 'gueltig_bis' => Time::parse($v['gueltig_bis'])->format(DATE_ATOM),
            'widerrufen_am' => $v['widerrufen_am'] === null ? null : Time::parse($v['widerrufen_am'])->format(DATE_ATOM), 'gueltig' => $gueltig,
        ];
    }
}
