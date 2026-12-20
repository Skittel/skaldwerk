<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Verbrauchsdaten;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark verbrauch:abschluss
 *
 * Schreibt abgeschlossene Monate in verbrauch_monate fest (K4 §11.6). Läuft auch im täglichen Aufräumlauf;
 * dieses Kommando dient dem manuellen Anstoß und der Erstbefüllung. Löscht nichts.
 */
class VerbrauchAbschluss extends BaseCommand
{
    protected $group       = 'Skaldwerk';
    protected $name        = 'verbrauch:abschluss';
    protected $description = 'Abgeschlossene Verbrauchsmonate festschreiben (wiederholbar, löscht nichts)';
    protected $usage       = 'verbrauch:abschluss';

    public function run(array $params): int
    {
        $n = Verbrauchsdaten::monateAbschliessen();
        CLI::write('Festgeschrieben: ' . $n . ' Monat(e)', 'green');

        return EXIT_SUCCESS;
    }
}
