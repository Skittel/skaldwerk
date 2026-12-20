<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Ki\BildLauf;
use App\Libraries\Ki\TextLauf;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\I18n\Time;

/**
 * php spark ki:worker            – Endlosschleife, nimmt wartende Läufe (Dienst skaldwerk-ki)
 * php spark ki:worker --einmal   – nur einen Durchgang (Tests)
 */
class KiWorker extends BaseCommand
{
    protected $group       = 'Skaldwerk';
    protected $name        = 'ki:worker';
    protected $description = 'Arbeitet wartende KI-Läufe ab';
    protected $options     = ['--einmal' => 'Nur einen Durchgang'];

    public function run(array $params): int
    {
        $einmal = (bool) CLI::getOption('einmal');
        $db = db_connect();
        // Liegengebliebene Läufe nach Neustart des Dienstes als Fehler abschließen
        $db->table('ki_laeufe')->where('status', 'laeuft')->update(['status' => 'fehler', 'ergebnis' => 'Lauf wurde durch einen Neustart des Dienstes unterbrochen.', 'beendet_am' => Time::now()->toDateTimeString()]);

        $aufgeraeumt = 0;
        do {
            // Nebenbei einmal je Stunde: unbenutzte API-Zugänge entfernen (Vertrag 11.1)
            if (time() - $aufgeraeumt > 3600) {
                \App\Libraries\ApiZugaenge::aufraeumen();
                $aufgeraeumt = time();
            }
            $z = $db->table('ki_laeufe')->where('status', 'wartet')->orderBy('created_at', 'ASC')->limit(1)->get()->getRowArray();
            if ($z === null) {
                // Leerlauf: Verlaufs-Zusammenfassungen nachziehen (Stefan, 20.12.2026)
                if (\App\Libraries\Zusammenfassung::eineAbarbeiten()) {
                    continue;
                }
                if ($einmal) {
                    break;
                }
                sleep(2);
                continue;
            }
            $db->table('ki_laeufe')->where('id', $z['id'])->where('status', 'wartet')->update(['status' => 'laeuft', 'gestartet_am' => Time::now()->toDateTimeString()]);
            if ($db->affectedRows() !== 1) {
                continue;
            }
            CLI::write(date('H:i:s') . ' Lauf ' . $z['id'] . ' (' . $z['art'] . ', ' . $z['stufe'] . ') beginnt');
            $t = microtime(true);
            $z['art'] === 'bild' ? (new BildLauf($z['id']))->ausfuehren() : (new TextLauf($z['id']))->ausfuehren();
            $e = $db->table('ki_laeufe')->select('status, token_ein, token_aus, kosten_vk_cent')->where('id', $z['id'])->get()->getRowArray();
            CLI::write(date('H:i:s') . ' Lauf ' . $z['id'] . ' ' . $e['status'] . ' nach ' . round(microtime(true) - $t) . ' s, Token ' . $e['token_ein'] . '/' . $e['token_aus'] . ', VK ' . $e['kosten_vk_cent'] . ' ct');
            $db->close();
            $db->initialize();
        } while (! $einmal);

        return EXIT_SUCCESS;
    }
}
