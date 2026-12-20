<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/** Bearbeitungssperre (Vertrag 10): genau eine Hand je Webseite. */
final class Sperre
{
    /** Eine Sitzungssperre verfällt nach so vielen Minuten ohne Aktion */
    public const LEERLAUF_MIN = 30;

    /** @return array{art: string, inhaber: ?string, inhaber_id: ?string, seit: ?string, zuletzt_aktiv: ?string, bis: ?string} */
    public function lesen(int $webseiteId): array
    {
        $z = $this->zeile($webseiteId);
        if ($z === null) {
            return ['art' => 'frei', 'inhaber' => null, 'inhaber_id' => null, 'seit' => null, 'zuletzt_aktiv' => null, 'bis' => null];
        }

        return [
            'art'           => $z['art'],
            'inhaber'       => $z['inhaber_name'],
            'inhaber_id'    => $z['inhaber_id'],
            'seit'          => Time::parse($z['seit'])->format(DATE_ATOM),
            'zuletzt_aktiv' => Time::parse($z['zuletzt_aktiv'])->format(DATE_ATOM),
            'bis'           => $z['bis'] === null ? null : Time::parse($z['bis'])->format(DATE_ATOM),
        ];
    }

    /** Gültige Sperrzeile oder null (abgelaufene werden dabei entfernt). */
    private function zeile(int $webseiteId): ?array
    {
        $db = db_connect();
        $z  = $db->table('sperren')->where('webseite_id', $webseiteId)->get()->getRowArray();
        if ($z === null) {
            return null;
        }
        $abgelaufen = ($z['bis'] !== null && Time::parse($z['bis'])->isBefore(Time::now()))
            || ($z['art'] === 'sitzung' && Time::parse($z['zuletzt_aktiv'])->addMinutes(self::LEERLAUF_MIN)->isBefore(Time::now()));
        if ($abgelaufen) {
            $db->table('sperren')->where('webseite_id', $webseiteId)->delete();

            return null;
        }

        return $z;
    }

    public function haelt(int $webseiteId, string $art, string $inhaberId): bool
    {
        $z = $this->zeile($webseiteId);

        return $z !== null && $z['art'] === $art && $z['inhaber_id'] === $inhaberId;
    }

    /** Erwerben, wenn frei oder schon eigene; liefert true bei Erfolg. */
    public function erwerben(int $webseiteId, string $art, string $inhaberId, string $inhaberName, ?string $bis = null): bool
    {
        $z = $this->zeile($webseiteId);
        if ($z !== null && ! ($z['art'] === $art && $z['inhaber_id'] === $inhaberId)) {
            return false;
        }
        $this->setzen($webseiteId, $art, $inhaberId, $inhaberName, $bis, $z === null ? null : $z['seit']);

        return true;
    }

    /** Übernahme durch eine Person (Vertrag 10): nicht bei aktivem API-Zugang und nicht bei laufendem KI-Auftrag. */
    public function uebernehmen(int $webseiteId, string $inhaberId, string $inhaberName): array
    {
        $z = $this->zeile($webseiteId);
        if ($z !== null && $z['art'] === 'api_zugang') {
            return ['ok' => false, 'grund' => 'api_zugang_aktiv'];
        }
        if (db_connect()->table('ki_laeufe')->where('webseite_id', $webseiteId)->whereIn('status', ['wartet', 'laeuft'])->countAllResults() > 0) {
            return ['ok' => false, 'grund' => 'ki_lauf_aktiv'];
        }
        $this->setzen($webseiteId, 'sitzung', $inhaberId, $inhaberName, null, null);

        return ['ok' => true, 'vorher' => $z === null ? null : $z['inhaber_name']];
    }

    public function beruehren(int $webseiteId, string $art, string $inhaberId): void
    {
        db_connect()->table('sperren')->where('webseite_id', $webseiteId)->where('art', $art)->where('inhaber_id', $inhaberId)->update(['zuletzt_aktiv' => Time::now()->toDateTimeString()]);
    }

    /** Eigene Sperre abgeben (Abmelden, Sitzungsende). */
    public function freigeben(int $webseiteId, string $art, string $inhaberId): void
    {
        db_connect()->table('sperren')->where('webseite_id', $webseiteId)->where('art', $art)->where('inhaber_id', $inhaberId)->delete();
    }

    /** Sperre im Notfall oder beim Löschen lösen; ein aktiver API-Zugang wird dabei deaktiviert. */
    public function loesen(int $webseiteId): void
    {
        $db = db_connect();
        $z  = $db->table('sperren')->where('webseite_id', $webseiteId)->get()->getRowArray();
        if ($z !== null && $z['art'] === 'api_zugang') {
            $db->table('api_zugaenge')->where('id', (int) $z['inhaber_id'])->update(['aktiv_bis' => null]);
        }
        $db->table('sperren')->where('webseite_id', $webseiteId)->delete();
    }

    private function setzen(int $webseiteId, string $art, string $inhaberId, string $inhaberName, ?string $bis, ?string $seit): void
    {
        $db  = db_connect();
        $now = Time::now()->toDateTimeString();
        $db->table('sperren')->where('webseite_id', $webseiteId)->delete();
        $db->table('sperren')->insert(['webseite_id' => $webseiteId, 'art' => $art, 'inhaber_id' => $inhaberId, 'inhaber_name' => $inhaberName, 'seit' => $seit ?? $now, 'zuletzt_aktiv' => $now, 'bis' => $bis]);
    }
}
