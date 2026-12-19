<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Vertrag 2.3: dieselbe X-Skaldwerk-Idempotenz innerhalb von 24 h liefert die gespeicherte erste Antwort. */
final class Idempotenz
{
    public static function schluessel(): ?string
    {
        $s = trim((string) service('request')->getHeaderLine('X-Skaldwerk-Idempotenz'));

        return $s === '' || strlen($s) > 64 ? null : $s;
    }

    /** Gespeicherte Antwort oder null */
    public static function gespeichert(string $kid, string $schluessel, ResponseInterface $response): ?ResponseInterface
    {
        $db = db_connect();
        $db->table('idempotenz')->where('zeit <', Time::now()->subSeconds(config('Skaldwerk')->idempotenzS)->toDateTimeString())->delete();
        $z = $db->table('idempotenz')->where('kid', $kid)->where('schluessel', $schluessel)->get()->getRowArray();
        if ($z === null) {
            return null;
        }

        return $response->setStatusCode((int) $z['status'])->setHeader('X-Skaldwerk-Idempotenz-Wiederholt', '1')->setContentType('application/json')->setBody((string) $z['antwort']);
    }

    public static function merken(string $kid, string $schluessel, ResponseInterface $response): void
    {
        db_connect()->table('idempotenz')->ignore(true)->insert([
            'kid' => $kid, 'schluessel' => $schluessel, 'status' => $response->getStatusCode(),
            'antwort' => (string) $response->getBody(), 'zeit' => Time::now()->toDateTimeString(),
        ]);
    }
}
