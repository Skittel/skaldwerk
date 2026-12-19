<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Arbeitsstand;
use App\Libraries\Kontext;
use App\Models\WebseiteModel;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/** Vorschauhosts <zufall>-<kennung>: liefern den Arbeitsstand aus, solange der Vorschaueintrag gilt. */
class Vorschau extends Controller
{
    public function ausliefern(string ...$teile): ResponseInterface
    {
        $host = Kontext::$host;
        $w = (new WebseiteModel())->where('kennung', $host->kennung)->first();
        $v = $w === null ? null : db_connect()->table('vorschauen')->where('webseite_id', $w['id'])->where('zufall', $host->zufall)->where('widerrufen_am', null)->where('gueltig_bis >', Time::now()->toDateTimeString())->get()->getRowArray();
        if ($v === null) {
            return $this->unbekannt();
        }
        $pfad = implode('/', $teile);
        $pfad = str_replace('\\', '/', urldecode($pfad));
        if (str_contains($pfad, '..') || str_contains($pfad, "\0")) {
            return $this->unbekannt();
        }
        $wurzel = (new Arbeitsstand($w))->pfad();
        $ziel   = rtrim($wurzel . '/' . $pfad, '/');
        if (is_dir($ziel)) {
            $ziel .= '/index.html';
        }
        if (! is_file($ziel) || ! str_starts_with(realpath($ziel) ?: '', realpath($wurzel) . '/')) {
            return $this->unbekannt();
        }
        $endung = strtolower(pathinfo($ziel, PATHINFO_EXTENSION));
        $typen  = ['html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'json' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon', 'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg'];

        return $this->response
            ->setHeader('Content-Type', $typen[$endung] ?? 'application/octet-stream')
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody((string) file_get_contents($ziel));
    }

    public function unbekannt(): ResponseInterface
    {
        return $this->response->setStatusCode(404)->setHeader('X-Robots-Tag', 'noindex')->setBody(view('editor/hinweis', ['text' => 'Diese Vorschau gibt es nicht oder nicht mehr.', 'rueckkehr' => null, 'kennung' => null]));
    }
}
