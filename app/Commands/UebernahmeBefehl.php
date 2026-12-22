<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Uebernahme;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark uebernahme:testen <kennung> <url> [--umfang=seite|website] [--max-seiten=N] [--behalten] [--ohne-browser]
 *
 * Website-Übernahme ohne KI-Lauf – zum Prüfen des Verfahrens und für Betreiber. Schreibt in den Arbeitsstand
 * der Webseite (vorher Schnappschuss, danach Schnappschuss „uebernahme“). Als www-data aufrufen.
 */
class UebernahmeBefehl extends BaseCommand
{
    protected $group       = 'Skaldwerk';
    protected $name        = 'uebernahme:testen';
    protected $description = 'Kopiert eine bestehende Website in den Arbeitsstand einer Webseite (ohne KI)';
    protected $usage       = 'uebernahme:testen <kennung> <url> [--umfang=seite|website] [--max-seiten=N] [--behalten] [--ohne-browser]';
    protected $arguments   = ['kennung' => 'Kennung der Skaldwerk-Webseite', 'url' => 'Adresse der Startseite'];
    protected $options     = ['--umfang' => 'seite (Standard) oder website', '--max-seiten' => 'Höchstzahl Seiten bei website', '--behalten' => 'Arbeitsstand nicht leeren, Dateien hinzufügen', '--ohne-browser' => 'Kein Browser-Mitschnitt (nur HTML/CSS-Verweise)'];

    public function run(array $params): int
    {
        $kennung = (string) ($params[0] ?? '');
        $url     = (string) ($params[1] ?? '');
        if ($kennung === '' || $url === '') {
            CLI::error('Aufruf: uebernahme:testen <kennung> <url>');

            return EXIT_USER_INPUT;
        }
        $webseite = db_connect()->table('webseiten')->where('kennung', $kennung)->where('geloescht_am', null)->get()->getRowArray();
        if ($webseite === null) {
            CLI::error('Webseite ' . $kennung . ' nicht gefunden.');

            return EXIT_USER_INPUT;
        }
        $arbeit  = new Arbeitsstand($webseite);
        $dateien = new Dateien($arbeit);
        $akteur  = ['typ' => 'system', 'id' => '', 'name' => 'Übernahme (Kommandozeile)'];
        $umfang  = CLI::getOption('umfang') === 'website' ? Uebernahme::UMFANG_WEBSITE : Uebernahme::UMFANG_SEITE;
        $max     = CLI::getOption('max-seiten') !== null ? (int) CLI::getOption('max-seiten') : null;

        if (! CLI::getOption('behalten')) {
            $id = Uebernahme::leeren($arbeit, $dateien, $akteur, 'Vor Übernahme von ' . (string) parse_url(preg_match('#^[a-z]+://#i', $url) ? $url : 'https://' . $url, PHP_URL_HOST));
            CLI::write($id !== null ? 'Vorheriger Stand gesichert als Schnappschuss ' . $id . ', Arbeitsstand geleert.' : 'Arbeitsstand war leer.');
        }

        $u = new Uebernahme($dateien, (array) config('Ki')->uebernahme, static function (string $m): void {
            CLI::write(date('H:i:s') . ' ' . $m);
        });
        $u->sonde = (array) config('Ki')->sonde;
        $t = microtime(true);

        try {
            $bericht = $u->ausfuehren($url, $umfang, $max, ! CLI::getOption('ohne-browser'));
        } catch (\Throwable $e) {
            CLI::error('Fehler: ' . $e->getMessage());

            return EXIT_ERROR;
        }
        CLI::newLine();
        CLI::write(Uebernahme::berichtText($bericht));
        if ($u->geschrieben !== []) {
            $id = $arbeit->schnappschuss($akteur, 'uebernahme', 'Übernahme von ' . $bericht['url'] . ' (' . $umfang . ')');
            CLI::write('Schnappschuss ' . $id . ' angelegt, ' . round(microtime(true) - $t, 1) . ' s.');
        }

        return EXIT_SUCCESS;
    }
}
