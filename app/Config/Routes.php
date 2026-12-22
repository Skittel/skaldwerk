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

// Bearbeitungs-API für KI-Agenten (Vertrag 11): Bearer-Token statt Cookie, kein CSRF – auf dem Editorhost und auf dem API-Host
$bearbeitungsApi = static function (RouteCollection $routes): void {
        $routes->get('api/bearbeitung/v1/anleitung', 'Api\Bearbeitung\Anleitung::index');
    $routes->group('api/bearbeitung/v1', ['namespace' => 'App\Controllers\Api\Bearbeitung', 'filter' => 'bearbeitungsApi'], static function (RouteCollection $r): void {
        $r->get('webseite', 'WebseiteApi::lesen');
        $r->get('vorschau', 'WebseiteApi::vorschau');
        $r->get('log', 'WebseiteApi::log');
        $r->get('dateien', 'DateienApi::liste');
        $r->post('dateien', 'DateienApi::zip');
        $r->post('dateien/(.+)/ersetzen', 'DateienApi::ersetzen/$1');
        $r->post('dateien/(.+)/umbenennen', 'DateienApi::umbenennen/$1');
        $r->get('dateien/(.+)', 'DateienApi::lesen/$1');
        $r->put('dateien/(.+)', 'DateienApi::schreiben/$1');
        $r->delete('dateien/(.+)', 'DateienApi::loeschen/$1');
        $r->get('schnappschuesse', 'SchnappschuesseApi::liste');
        $r->post('schnappschuesse', 'SchnappschuesseApi::anlegen');
        $r->post('schnappschuesse/(:num)/zurueck', 'SchnappschuesseApi::zurueck/$1');
        $r->post('ki-laeufe', 'KiLaeufeApi::starten');
        $r->get('ki-laeufe/(:segment)', 'KiLaeufeApi::status/$1');
        $r->delete('ki-laeufe/(:segment)', 'KiLaeufeApi::abbrechen/$1');
        $r->post('bilder/erzeugen', 'KiLaeufeApi::bildErzeugen');
        $r->post('bilder/(.+)/bearbeiten', 'KiLaeufeApi::bildBearbeiten/$1');
        $r->post('bilder/(.+)/ableiten', 'KiLaeufeApi::bildAbleiten/$1');
    });
};
// Verwaltungs-API (Vertrag 1–7) – auf dem Apex und auf dem API-Host
$verwaltungsApi = static function (RouteCollection $routes): void {
    $routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1', 'filter' => 'verwaltungsApi'], static function (RouteCollection $r): void {
        $r->get('ping', 'Ping::index');
        $r->get('status', 'Status::index');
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
        $r->get('webseiten/(:segment)/api-zugaenge', 'Zugaenge::liste/$1');
        $r->delete('api-zugaenge/(:num)', 'Zugaenge::loeschen/$1');
        $r->get('webseiten/(:segment)/vorschauen', 'Vorschauen::liste/$1');
        $r->delete('vorschauen/(:num)', 'Vorschauen::widerrufen/$1');
    });
};

switch ($weiche->art) {
    case 'editor':
        $routes->get('anmelden/(:segment)', 'Editor\Anmeldung::anmelden/$1');
        $routes->get('beendet', 'Editor\Anmeldung::beendet');
        $routes->get('ikonen.js', 'Editor\Ikonenskript::index'); // Icon-Bibliothek für Skripte (UI-Auftrag Phase 2)
        $routes->group('', ['filter' => ['sitzung', 'csrf']], static function (RouteCollection $r): void {
            $r->get('/', 'Editor\Start::index'); // Startseite ist Standard (Stefan, 20.12.2026)
            $r->get('start', 'Editor\Start::index');
            $r->get('dateien', 'Editor\Editor::index');
            $r->get('vorschau', 'Editor\Vorschauseite::index');
            $r->get('visueller-editor', 'Editor\Vorschauseite::visuell');
            $r->post('visueller-editor/element', 'Editor\Direkt::element'); // Reiter „Direkt“ (22.12.2026): Ist-Werte des gewählten Elements
            $r->post('visueller-editor/speichern', 'Editor\Direkt::speichern'); // Reiter „Direkt“: Änderung ohne KI schreiben (Recht bearbeiten, Schnappschuss) // Visueller Editor (Stefan, 22.12.2026): Elementauswahl sofort aktiv; /vorschau ist die reine Vorschau ohne Bearbeiten // Vorschau-Komponente: flexibel, Geräte, Vergleich (UI-Auftrag Phase 2)
            $r->get('vorschau/seiten', 'Editor\Vorschauseite::seiten'); // aufrufbare Seiten für die Seitenauswahl (§12)
            $r->get('verlauf', 'Editor\VerlaufSeite::index'); // Versionsverlauf zweispaltig (UI-Auftrag Phase 4, §24–§36)
            $r->get('verlauf/liste', 'Editor\VerlaufSeite::liste'); // Zeitleiste nachladen/filtern
            $r->get('verlauf/eintrag/(:num)', 'Editor\VerlaufSeite::eintrag/$1'); // Details eines Eintrags
            $r->get('verlauf/auswirkung', 'Editor\VerlaufSeite::auswirkung'); // Vorschau der Wiederherstellung (§33)
            $r->get('verlauf/seiten', 'Editor\VerlaufSeite::seiten'); // Seiten eines Schnappschusses für die historische Vorschau
            $r->post('verlauf/historisch', 'Editor\VerlaufSeite::historisch'); // befristete historische Vorschau (§30)
            $r->get('ki', 'Editor\Ki::index');
            $r->get('ki/status/(:segment)', 'Editor\Ki::status/$1');
            $r->get('ki/laeufe', 'Editor\Ki::laeufe'); // ältere Aufträge nachladen (20.12.2026)
            $r->get('ki/lauf/(:segment)', 'Editor\Ki::lauf/$1'); // ein Eintrag als HTML-Stück
            $r->get('ki/aufnahme/(:segment)/(:num)', 'Editor\Ki::aufnahme/$1/$2'); // aufbewahrte Browser-Aufnahme eines Laufs (22.12.2026)
            $r->get('ki/stand', 'Editor\Ki::stand'); // Verbrauch für die Kopfzeile des Assistenten
            $r->post('ki/starten', 'Editor\Ki::starten');
            $r->post('ki/inspektor/analyse', 'Editor\Ki::inspektorAnalyse'); // KI-Inspektor: Fundstellen zum gewählten Element (UI-Auftrag Phase 3)
            $r->post('ki/abbrechen', 'Editor\Ki::abbrechen');
            $r->post('suche/text', 'Editor\Projektsuche::text'); // Projektsuche (Editor-Modernisierung, 20.12.2026) – POST, damit Begriffe nicht im Zugriffsprotokoll stehen
            $r->post('suche/farben', 'Editor\Projektsuche::farben');
            $r->post('farben/ersetzen', 'Editor\Projektsuche::ersetzen'); // gezielte Farbersetzung (Phase 4, §31)
            $r->get('vergleich/uebersicht', 'Editor\VergleichAktionen::uebersicht'); // Versionsvergleich (Phase 4, §28–§30)
            $r->get('vergleich/lauf/(:segment)', 'Editor\VergleichAktionen::lauf/$1');
            $r->get('vergleich/datei', 'Editor\VergleichAktionen::datei');
            $r->get('vergleich/blob', 'Editor\VergleichAktionen::blob');
            $r->get('bilder', 'Editor\BilderSeite::index');
            $r->post('bilder/erzeugen', 'Editor\BilderSeite::erzeugen');
            $r->post('bilder/bearbeiten', 'Editor\BilderSeite::bearbeiten');
            $r->post('bilder/ableiten', 'Editor\BilderSeite::ableiten');
            $r->post('bilder/stilprofil', 'Editor\BilderSeite::stilprofil');
            $r->get('bilder/liste', 'Editor\BilderSeite::liste'); // Bilderverwaltung (20.12.2026)
            $r->get('bilder/info', 'Editor\BilderSeite::info');
            $r->post('bilder/hochladen', 'Editor\BilderSeite::hochladen');
            $r->post('bilder/aktion', 'Editor\BilderSeite::aktion');
            $r->get('datei/laden', 'Editor\DateiAktionen::laden');
            $r->get('datei/inhalt', 'Editor\DateiAktionen::inhalt'); // Editor-Modernisierung (20.12.2026): Inhalt + SHA als JSON
            $r->get('datei/baum', 'Editor\DateiAktionen::baum');
            $r->post('datei/ordner', 'Editor\DateiAktionen::ordner');
            $r->post('datei/duplizieren', 'Editor\DateiAktionen::duplizieren');
            $r->post('abmelden', 'Editor\Anmeldung::abmelden');
            $r->post('uebernehmen', 'Editor\Editor::uebernehmen');
            $r->post('datei/hochladen', 'Editor\DateiAktionen::hochladen');
            $r->post('datei/umbenennen', 'Editor\DateiAktionen::umbenennen'); // Umbenennen/Verschieben ohne Texteditor (Stefan, 20.12.2026)
            $r->post('datei/loeschen', 'Editor\DateiAktionen::loeschen');
            $r->post('datei/anlegen', 'Editor\DateiAktionen::anlegen'); // neue leere Textdatei (Stefan, 20.12.2026)
            $r->post('datei/speichern', 'Editor\DateiAktionen::speichern'); // Editor mit Speichern (Stefan, 20.12.2026)
            // Ganzer Arbeitsstand als ZIP – zum Bearbeiten außerhalb
            $r->get('arbeitsstand.zip', 'Editor\DateiAktionen::herunterladen');
            $r->post('arbeitsstand/ersetzen', 'Editor\DateiAktionen::ersetzen');
            $r->get('verbrauch', 'Editor\Verbrauch::index');
            $r->get('verbrauch/auftraege', 'Editor\Verbrauch::auftraege'); // einzelne Aufträge nachladen (UI-Auftrag Phase 7)
            $r->get('verbrauch/csv', 'Editor\Verbrauch::csv');
            $r->get('tipps', 'Editor\Tipps::index'); // nicht offensichtliche Tipps mit KI-Sätzen (Stefan, 20.12.2026)
            $r->post('verlauf/wiederherstellen', 'Editor\VerlaufSeite::wiederherstellen'); // ganz oder je Datei (§33, §34), Rückgängig (§32)
            $r->get('vorschauen', 'Editor\Vorschauen::index');
            $r->post('vorschauen/anlegen', 'Editor\Vorschauen::anlegen');
            $r->post('vorschauen/widerrufen', 'Editor\Vorschauen::widerrufen');
            $r->post('vorschauen/aktion', 'Editor\Vorschauen::aktion'); // deaktivieren, erneut aktivieren, Gültigkeit, Bezeichnung, Widerruf (UI-Auftrag Phase 5, §42)
            $r->get('vorschauen/qr/(:num)', 'Editor\Vorschauen::qr/$1'); // QR-Code als PNG, lokal erzeugt (§41)
            $r->get('zugaenge', 'Editor\Zugaenge::index');
            $r->post('zugaenge/anlegen', 'Editor\Zugaenge::anlegen');
            $r->post('zugaenge/aktivieren', 'Editor\Zugaenge::aktivieren');
            $r->post('zugaenge/deaktivieren', 'Editor\Zugaenge::deaktivieren');
            $r->post('zugaenge/loeschen', 'Editor\Zugaenge::loeschen'); // „Dauerhaft widerrufen“
            $r->post('zugaenge/aendern', 'Editor\Zugaenge::aendern'); // Bezeichnung, Berechtigungen, IP (UI-Auftrag Phase 6, §49)
            $r->post('zugaenge/token', 'Editor\Zugaenge::token'); // Token erneuern
        });
        $bearbeitungsApi($routes);
        $routes->set404Override('App\Controllers\Editor\Anmeldung::unbekannt');
        break;

    case 'vorschau':
        $routes->get('__skaldwerk/stand', 'Vorschau::stand'); // Poller für das automatische Neuladen
        $routes->get('__skaldwerk/inspektor.js', 'Vorschau::inspektorSkript'); // KI-Inspektor, nur in der Arbeitsvorschau eingebunden (UI-Auftrag Phase 3)
        $routes->get('(:any)', 'Vorschau::ausliefern/$1');
        $routes->get('/', 'Vorschau::ausliefern');
        $routes->set404Override('App\Controllers\Vorschau::unbekannt');
        break;

    case 'fremd':
        $routes->set404Override('App\Controllers\Start::fremd');
        break;

    case 'api': // api.eu01.skaldwerk.online: beide APIs, sonst nichts; Fehler als JSON
        $bearbeitungsApi($routes);
        $verwaltungsApi($routes);
        $routes->set404Override('App\Controllers\Api\Bearbeitung\Anleitung::unbekannt');
        break;

    default: // apex
        $routes->get('/', 'Start::index');
        $verwaltungsApi($routes);
        break;
}
