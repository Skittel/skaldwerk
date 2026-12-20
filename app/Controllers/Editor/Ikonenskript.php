<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Ikonen;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * /ikonen.js – die Icon-Bibliothek (Libraries/Ikonen) für Skripte: window.swIkon(name, groesse) liefert dasselbe SVG
 * wie Ikonen::svg(). Eine Quelle für PHP und JavaScript (UI-Auftrag Phase 2, 20.12.2026). Ohne Sitzung abrufbar,
 * enthält nur Icon-Pfade; lange zwischenspeicherbar, kopf.php hängt die Änderungszeit der Bibliothek als ?v= an.
 */
class Ikonenskript extends Controller
{
    public function index(): ResponseInterface
    {
        $js = 'window.swIkonPfade=' . json_encode(Ikonen::PFADE, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';'
            . 'window.swIkon=function(n,g,s){var p=window.swIkonPfade[n]||\'<rect x="4" y="4" width="16" height="16" rx="2" stroke-dasharray="3 2"/>\';g=g||16;s=s||2;'
            . 'return \'<svg viewBox="0 0 24 24" width="\'+g+\'" height="\'+g+\'" fill="\'+(n===\'mehr\'?\'currentColor\':\'none\')+\'" stroke="currentColor" stroke-width="\'+s+\'" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">\'+p+\'</svg>\';};';

        return $this->response->setHeader('Content-Type', 'text/javascript; charset=utf-8')
            ->setHeader('Cache-Control', 'public, max-age=86400, immutable')->setBody($js);
    }
}
