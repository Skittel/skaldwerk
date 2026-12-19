<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Signatur;
use App\Models\VerwaltungModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark verwaltung:anlegen "Name" kid <publicKeyHex> [ip1,ip2,...]
 * php spark verwaltung:anlegen --schluessel      (erzeugt nur ein Testschlüsselpaar, nichts wird gespeichert)
 *
 * Der geheime Schlüssel gehört zur Verwaltung und wird nie auf diesem Server abgelegt (Vertrag 2.2).
 */
class VerwaltungAnlegen extends BaseCommand
{
    protected $group       = 'Skaldwerk';
    protected $name        = 'verwaltung:anlegen';
    protected $description = 'Verwaltung mit Schlüsselkennung, öffentlichem Ed25519-Schlüssel und IP-Liste eintragen';
    protected $usage       = 'verwaltung:anlegen "Name" kid publicKeyHex [ip,ip] | verwaltung:anlegen --schluessel';
    protected $options     = ['--schluessel' => 'Nur ein Schlüsselpaar erzeugen und ausgeben (für Tests)'];

    public function run(array $params): int
    {
        if (CLI::getOption('schluessel')) {
            $kp = Signatur::schluesselpaar();
            CLI::write('public: ' . $kp['public']);
            CLI::write('secret: ' . $kp['secret'] . '   (nur beim Aufrufer aufbewahren, nicht auf diesem Server!)');

            return EXIT_SUCCESS;
        }
        [$name, $kid, $pk] = array_pad($params, 3, null);
        $ips = isset($params[3]) ? array_values(array_filter(array_map('trim', explode(',', $params[3])))) : [];
        if ($name === null || $kid === null || $pk === null || ! preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/i', $kid) || ! preg_match('/^[0-9a-f]{64}$/i', $pk)) {
            CLI::error('Aufruf: verwaltung:anlegen "Name" kid publicKeyHex(64) [ip,ip]');

            return EXIT_USER_INPUT;
        }
        $m = new VerwaltungModel();
        $vorhanden = $m->where('kid', $kid)->first();
        $daten = ['name' => $name, 'kid' => $kid, 'public_key' => strtolower($pk), 'ip_liste' => json_encode($ips), 'aktiv' => 1];
        if ($vorhanden !== null) {
            $m->update($vorhanden['id'], $daten);
            CLI::write("Verwaltung {$kid} aktualisiert (id {$vorhanden['id']}).");
        } else {
            $id = $m->insert($daten);
            CLI::write("Verwaltung {$kid} angelegt (id {$id}). IPs: " . ($ips === [] ? 'keine Einschränkung' : implode(', ', $ips)));
        }

        return EXIT_SUCCESS;
    }
}
