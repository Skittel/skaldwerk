<?php

use App\Libraries\Hostweiche;
use App\Libraries\Kontext;
use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 *
 * Die Routen hängen vom Host ab (Vertrag: Hostschema). Auf der Kommandozeile gibt es keinen Host,
 * dann gelten die Apex-Routen.
 */
$weiche = Hostweiche::ermitteln($_SERVER['HTTP_HOST'] ?? '');
Kontext::$host = $weiche;

switch ($weiche->art) {
    case 'editor':
        $routes->get('anmelden/(:segment)', 'Editor\Anmeldung::anmelden/$1');
        $routes->get('beendet', 'Editor\Anmeldung::beendet');
        $routes->group('', ['filter' => ['sitzung', 'csrf']], static function (RouteCollection $r): void {
            $r->get('/', 'Editor\Editor::index');
            $r->get('verlauf', 'Editor\Editor::verlauf');
            $r->get('ki', 'Editor\Ki::index');
            $r->get('ki/status/(:segment)', 'Editor\Ki::status/$1');
            $r->post('ki/starten', 'Editor\Ki::starten');
            $r->post('ki/abbrechen', 'Editor\Ki::abbrechen');
            $r->get('bilder', 'Editor\BilderSeite::index');
            $r->post('bilder/erzeugen', 'Editor\BilderSeite::erzeugen');
            $r->post('bilder/bearbeiten', 'Editor\BilderSeite::bearbeiten');
            $r->post('bilder/ableiten', 'Editor\BilderSeite::ableiten');
            $r->post('bilder/stilprofil', 'Editor\BilderSeite::stilprofil');
            $r->get('datei/laden', 'Editor\DateiAktionen::laden');
            $r->post('abmelden', 'Editor\Anmeldung::abmelden');
            $r->post('uebernehmen', 'Editor\Editor::uebernehmen');
            $r->post('datei/speichern', 'Editor\DateiAktionen::speichern');
            $r->post('datei/anlegen', 'Editor\DateiAktionen::anlegen');
            $r->post('datei/umbenennen', 'Editor\DateiAktionen::umbenennen');
            $r->post('datei/loeschen', 'Editor\DateiAktionen::loeschen');
            $r->post('datei/hochladen', 'Editor\DateiAktionen::hochladen');
            $r->post('verlauf/wiederherstellen', 'Editor\DateiAktionen::wiederherstellen');
        });
        $routes->set404Override('App\Controllers\Editor\Anmeldung::unbekannt');
        break;

    case 'vorschau':
        $routes->get('(:any)', 'Vorschau::ausliefern/$1');
        $routes->get('/', 'Vorschau::ausliefern');
        $routes->set404Override('App\Controllers\Vorschau::unbekannt');
        break;

    case 'fremd':
        $routes->set404Override('App\Controllers\Start::fremd');
        break;

    default: // apex
        $routes->get('/', 'Start::index');
        $routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1', 'filter' => 'verwaltungsApi'], static function (RouteCollection $r): void {
            $r->get('ping', 'Ping::index');
            $r->get('webseiten', 'Webseiten::liste');
            $r->post('webseiten', 'Webseiten::anlegen');
            $r->get('webseiten/(:segment)', 'Webseiten::lesen/$1');
            $r->patch('webseiten/(:segment)', 'Webseiten::aendern/$1');
            $r->delete('webseiten/(:segment)', 'Webseiten::loeschen/$1');
            $r->delete('webseiten/(:segment)/bearbeitung', 'Bearbeitung::loesen/$1');
            $r->put('webseiten/(:segment)/arbeitsstand', 'ArbeitsstandApi::setzen/$1');
            $r->get('webseiten/(:segment)/arbeitsstand', 'ArbeitsstandApi::abholen/$1');
            $r->get('webseiten/(:segment)/staende', 'Staende::liste/$1');
            $r->post('webseiten/(:segment)/staende', 'Staende::anlegen/$1');
            $r->get('webseiten/(:segment)/staende/(:num)/paket', 'Staende::paket/$1/$2');
            $r->get('webseiten/(:segment)/log', 'Log::log/$1');
            $r->get('webseiten/(:segment)/verbrauch', 'Log::verbrauch/$1');
            $r->get('verbrauch', 'Log::verbrauchAlle');
            $r->get('webseiten/(:segment)/sitzungen', 'Sitzungen::liste/$1');
            $r->post('webseiten/(:segment)/sitzungen', 'Sitzungen::anlegen/$1');
            $r->delete('webseiten/(:segment)/sitzungen', 'Sitzungen::alleBeenden/$1');
            $r->patch('sitzungen/(:segment)', 'Sitzungen::aendern/$1');
            $r->delete('sitzungen/(:segment)', 'Sitzungen::beenden/$1');
        });
        break;
}
