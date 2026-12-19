<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
// Startseite des Apex (skaldwerk.site) – Editor- und Vorschauhosts folgen in eigenen Gruppen.
$routes->get('/', 'Start::index');

// Verwaltungs-API v1 (docs/api-vertrag.md), jeder Aufruf signiert und IP-gefiltert.
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1', 'filter' => 'verwaltungsApi'], static function (RouteCollection $r): void {
    $r->get('ping', 'Ping::index');
    $r->get('webseiten', 'Webseiten::liste');
    $r->post('webseiten', 'Webseiten::anlegen');
    $r->get('webseiten/(:segment)', 'Webseiten::lesen/$1');
    $r->patch('webseiten/(:segment)', 'Webseiten::aendern/$1');
    $r->delete('webseiten/(:segment)', 'Webseiten::loeschen/$1');
    $r->delete('webseiten/(:segment)/bearbeitung', 'Bearbeitung::loesen/$1');
});
