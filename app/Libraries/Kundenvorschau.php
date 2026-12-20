<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/**
 * Kundenvorschau-Links (Vertrag 4.1, Recht vorschau_kunde): ohne Cookie abrufbar, befristet, deaktivierbar und
 * dauerhaft widerrufbar (UI-Auftrag Phase 5, §37–§43). Zustände: aktiv, bald (läuft in unter 24 h ab), abgelaufen,
 * deaktiviert (vorübergehend, dieselbe Adresse kann wieder aktiviert werden), widerrufen (endgültig).
 */
final class Kundenvorschau
{
    public const DAUERN = [1 => '1 Tag', 7 => '7 Tage', 30 => '30 Tage'];

    public const STATUS = [
        'aktiv'       => ['Aktiv', 'gruen'],
        'bald'        => ['Läuft bald ab', 'orange'],
        'abgelaufen'  => ['Abgelaufen', ''],
        'deaktiviert' => ['Deaktiviert', ''],
        'widerrufen'  => ['Widerrufen', 'rot'],
    ];

    public static function url(array $v, array $webseite): string
    {
        return 'https://' . $v['zufall'] . '-' . $webseite['kennung'] . '.' . config('Skaldwerk')->domain . '/';
    }

    public static function status(array $v, ?Time $jetzt = null): string
    {
        $jetzt ??= Time::now();
        if (($v['widerrufen_am'] ?? null) !== null) {
            return 'widerrufen';
        }
        if (($v['deaktiviert_am'] ?? null) !== null) {
            return 'deaktiviert';
        }
        $bis = Time::parse($v['gueltig_bis']);
        if (! $bis->isAfter($jetzt)) {
            return 'abgelaufen';
        }

        return $bis->getTimestamp() - $jetzt->getTimestamp() < 86400 ? 'bald' : 'aktiv';
    }

    /** Abrufbar für Besucher? */
    public static function gueltig(array $v): bool
    {
        return in_array(self::status($v), ['aktiv', 'bald'], true);
    }

    public static function anlegen(array $webseite, int $tage, string $bezeichnung, string $ausgegebenVon, ?string $sitzungId, array $logAkteur): array
    {
        $tage  = isset(self::DAUERN[$tage]) ? $tage : 7;
        $jetzt = Time::now();
        $zeile = [
            'webseite_id' => $webseite['id'], 'zufall' => Hostweiche::zufall(), 'art' => 'kunde', 'sitzung_id' => $sitzungId,
            'kommentar' => mb_substr($bezeichnung, 0, 191) ?: null, 'ausgegeben_von' => mb_substr($ausgegebenVon, 0, 191),
            'gueltig_bis' => $jetzt->addDays($tage)->toDateTimeString(), 'created_at' => $jetzt->toDateTimeString(),
        ];
        $db = db_connect();
        $db->table('vorschauen')->insert($zeile);
        $zeile['id'] = (int) $db->insertID();
        Protokoll::schreiben((int) $webseite['id'], 'vorschau_kunde', $logAkteur, ['vorschau_id' => $zeile['id'], 'tage' => $tage, 'kommentar' => $zeile['kommentar'], 'url' => self::url($zeile, $webseite)]);

        return $zeile;
    }

    /** Dauerhaft widerrufen – die Adresse wird nie wieder gültig */
    public static function widerrufen(array $v, array $webseite, array $logAkteur, string $durch): void
    {
        db_connect()->table('vorschauen')->where('id', $v['id'])->update(['widerrufen_am' => Time::now()->toDateTimeString()]);
        Protokoll::schreiben((int) $webseite['id'], 'vorschau_kunde_widerrufen', $logAkteur, ['vorschau_id' => (int) $v['id'], 'kommentar' => $v['kommentar'], 'durch' => $durch]);
    }

    /** Vorübergehend deaktivieren (§42) – Adresse bleibt, kann erneut aktiviert werden */
    public static function deaktivieren(array $v, array $webseite, array $logAkteur): void
    {
        db_connect()->table('vorschauen')->where('id', $v['id'])->update(['deaktiviert_am' => Time::now()->toDateTimeString()]);
        Protokoll::schreiben((int) $webseite['id'], 'vorschau_kunde_deaktiviert', $logAkteur, ['vorschau_id' => (int) $v['id'], 'kommentar' => $v['kommentar']]);
    }

    /** Erneut aktivieren (nach Deaktivierung oder Ablauf) oder Gültigkeit anpassen: neue Frist ab jetzt, gleiche Adresse */
    public static function aktivieren(array $v, array $webseite, int $tage, array $logAkteur, bool $nurFrist = false): array
    {
        $tage = isset(self::DAUERN[$tage]) ? $tage : 7;
        $neu  = ['gueltig_bis' => Time::now()->addDays($tage)->toDateTimeString()];
        if (! $nurFrist) {
            $neu['deaktiviert_am'] = null;
        }
        db_connect()->table('vorschauen')->where('id', $v['id'])->update($neu);
        Protokoll::schreiben((int) $webseite['id'], $nurFrist ? 'vorschau_kunde_frist' : 'vorschau_kunde_aktiviert', $logAkteur, ['vorschau_id' => (int) $v['id'], 'kommentar' => $v['kommentar'], 'tage' => $tage, 'gueltig_bis' => $neu['gueltig_bis']]);

        return array_merge($v, $neu);
    }

    public static function umbenennen(array $v, array $webseite, string $bezeichnung, array $logAkteur): void
    {
        $bezeichnung = mb_substr(trim($bezeichnung), 0, 191);
        db_connect()->table('vorschauen')->where('id', $v['id'])->update(['kommentar' => $bezeichnung !== '' ? $bezeichnung : null]);
        Protokoll::schreiben((int) $webseite['id'], 'vorschau_kunde_umbenannt', $logAkteur, ['vorschau_id' => (int) $v['id'], 'vorher' => $v['kommentar'], 'nachher' => $bezeichnung !== '' ? $bezeichnung : null]);
    }

    /** @return list<array> Kundenvorschauen der Webseite, neueste zuerst */
    public static function liste(int $webseiteId, bool $nurGueltige = false): array
    {
        $q = db_connect()->table('vorschauen')->where('webseite_id', $webseiteId)->where('art', 'kunde')->orderBy('id', 'DESC');
        if ($nurGueltige) {
            $q->where('widerrufen_am', null)->where('deaktiviert_am', null)->where('gueltig_bis >', Time::now()->toDateTimeString());
        }

        return $q->limit(200)->get()->getResultArray();
    }

    /** Darstellung für Editor und Verwaltungs-API (Felder der API bleiben erhalten, neue kommen hinzu) */
    public static function darstellen(array $v, array $webseite): array
    {
        $status  = self::status($v);
        $gueltig = $status === 'aktiv' || $status === 'bald';

        return [
            'id' => (int) $v['id'], 'url' => $gueltig ? self::url($v, $webseite) : null, 'adresse' => $status === 'widerrufen' ? null : self::url($v, $webseite),
            'kommentar' => $v['kommentar'], 'bezeichnung' => $v['kommentar'], 'ausgegeben_von' => $v['ausgegeben_von'],
            'angelegt_am' => Time::parse($v['created_at'])->format(DATE_ATOM), 'gueltig_bis' => Time::parse($v['gueltig_bis'])->format(DATE_ATOM),
            'widerrufen_am' => $v['widerrufen_am'] === null ? null : Time::parse($v['widerrufen_am'])->format(DATE_ATOM),
            'deaktiviert_am' => ($v['deaktiviert_am'] ?? null) === null ? null : Time::parse($v['deaktiviert_am'])->format(DATE_ATOM),
            'gueltig' => $gueltig, 'status' => $status, 'status_text' => self::STATUS[$status][0], 'status_klasse' => self::STATUS[$status][1],
            'restdauer' => $gueltig ? Format::restdauer($v['gueltig_bis']) : null,
        ];
    }
}
