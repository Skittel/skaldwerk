<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/** Bearbeitungssperre (Vertrag 10): genau eine Hand je Webseite. */
final class Sperre
{
    /** @return array{art: string, inhaber: ?string, seit: ?string, zuletzt_aktiv: ?string, bis: ?string} */
    public function lesen(int $webseiteId): array
    {
        $z = db_connect()->table('sperren')->where('webseite_id', $webseiteId)->get()->getRowArray();
        if ($z === null || ($z['bis'] !== null && Time::parse($z['bis'])->isBefore(Time::now()))) {
            return ['art' => 'frei', 'inhaber' => null, 'seit' => null, 'zuletzt_aktiv' => null, 'bis' => null];
        }

        return [
            'art'           => $z['art'],
            'inhaber'       => $z['inhaber_name'],
            'seit'          => Time::parse($z['seit'])->format(DATE_ATOM),
            'zuletzt_aktiv' => Time::parse($z['zuletzt_aktiv'])->format(DATE_ATOM),
            'bis'           => $z['bis'] === null ? null : Time::parse($z['bis'])->format(DATE_ATOM),
        ];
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
}
