<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/** Log je Webseite (Vertrag 6). */
final class Protokoll
{
    /**
     * @param array{id?: ?string, name?: ?string, zugang_id?: ?int, zugang_bemerkung?: ?string} $akteur
     * @param array<string,mixed> $weitere zusätzliche Spalten (lauf_id, modell, token_*, kosten_*, …)
     */
    public static function schreiben(int $webseiteId, string $aktion, array $akteur, ?array $details = null, array $weitere = []): int
    {
        $db = db_connect();
        $db->table('log')->insert(array_merge([
            'webseite_id'      => $webseiteId,
            'zeit'             => Time::now()->toDateTimeString(),
            'benutzer_id'      => $akteur['id'] ?? null,
            'benutzer_name'    => $akteur['name'] ?? null,
            'zugang_id'        => $akteur['zugang_id'] ?? null,
            'zugang_bemerkung' => $akteur['zugang_bemerkung'] ?? null,
            'aktion'           => $aktion,
            'details'          => $details === null ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], $weitere));

        return (int) $db->insertID();
    }
}
