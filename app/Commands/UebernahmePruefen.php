<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Ki\Werkzeuge;
use App\Libraries\Sonde;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark uebernahme:pruefen <kennung> <original-url> [--seite index.html] [--ansicht desktop|mobil] [--scroll N] [--bild /pfad.jpg]
 *
 * Vergleicht eine Seite des Arbeitsstands mit ihrem Original im Browser (wie das KI-Werkzeug vorschau_vergleichen), ohne KI-Kosten.
 * Als www-data aufrufen; --bild schreibt das Vergleichsbild (links Original, rechts Kopie, Abweichungen rot).
 */
class UebernahmePruefen extends BaseCommand
{
    protected $group       = 'Skaldwerk';
    protected $name        = 'uebernahme:pruefen';
    protected $description = 'Vergleicht eine Seite des Arbeitsstands mit dem Original im Browser (ohne KI)';
    protected $usage       = 'uebernahme:pruefen <kennung> <original-url> [--seite index.html] [--ansicht desktop|mobil] [--scroll N] [--bild /pfad.jpg]';
    protected $arguments   = ['kennung' => 'Kennung der Skaldwerk-Webseite', 'original-url' => 'Adresse der Originalseite'];
    protected $options     = ['--seite' => 'Seite der Kopie (Standard index.html)', '--ansicht' => 'desktop (Standard) oder mobil', '--scroll' => 'Scrollposition in px', '--bild' => 'Vergleichsbild hierhin schreiben (JPEG)'];

    public function run(array $params): int
    {
        $kennung  = (string) ($params[0] ?? '');
        $original = (string) ($params[1] ?? '');
        if ($kennung === '' || ! preg_match('#^https?://#i', $original)) {
            CLI::error('Aufruf: uebernahme:pruefen <kennung> <original-url>');

            return EXIT_USER_INPUT;
        }
        $webseite = db_connect()->table('webseiten')->where('kennung', $kennung)->where('geloescht_am', null)->get()->getRowArray();
        if ($webseite === null) {
            CLI::error('Webseite ' . $kennung . ' nicht gefunden.');

            return EXIT_USER_INPUT;
        }
        [$seite, $ansicht, $scroll] = Werkzeuge::vorschauParameter(['seite' => CLI::getOption('seite'), 'ansicht' => CLI::getOption('ansicht'), 'scroll' => CLI::getOption('scroll')]);
        $cfg     = Sonde::konfig();
        [$b, $h] = (array) ($cfg[$ansicht] ?? [1366, 900]);
        $ablage  = Sonde::ablage('aufnahmen');
        if ($ablage === null) {
            CLI::error('Ablageordner der Sonde nicht beschreibbar.');

            return EXIT_ERROR;
        }
        $ausgabe  = $ablage . '/' . bin2hex(random_bytes(8)) . '.jpg';
        $vorschau = Sonde::kiVorschauAnlegen($webseite, null, 300);
        CLI::write('Vergleiche ' . $original . ' mit /' . $seite . ' (' . $ansicht . ') …');

        try {
            $erg = Sonde::laufen('vergleich', ['original' => $original, 'kopie' => Sonde::vorschauUrl($vorschau, $webseite, $seite), 'breite' => (int) $b, 'hoehe' => (int) $h, 'scroll' => $scroll, 'ausgabe' => $ausgabe, 'sekunden' => 2 * (int) $cfg['sekunden']], 2 * (int) $cfg['sekunden'], $fehler);
        } finally {
            Sonde::kiVorschauWiderrufen($vorschau);
        }
        if ($erg === null) {
            @unlink($ausgabe);
            CLI::error('Vergleich fehlgeschlagen: ' . $fehler);

            return EXIT_ERROR;
        }
        CLI::write(Werkzeuge::vergleichText($erg, $original, $seite, $ansicht, $scroll));
        $bild = (string) CLI::getOption('bild');
        if ($bild !== '' && is_file($ausgabe)) {
            CLI::write(@rename($ausgabe, $bild) || @copy($ausgabe, $bild) ? 'Vergleichsbild: ' . $bild : 'Vergleichsbild konnte nicht nach ' . $bild . ' geschrieben werden.');
        }
        @unlink($ausgabe);

        return EXIT_SUCCESS;
    }
}
