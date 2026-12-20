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
        $v = $w === null ? null : db_connect()->table('vorschauen')->where('webseite_id', $w['id'])->where('zufall', $host->zufall)->where('widerrufen_am', null)->where('deaktiviert_am', null)->where('gueltig_bis >', Time::now()->toDateTimeString())->get()->getRowArray();
        if ($v === null) {
            return $this->unbekannt();
        }
        $pfad = implode('/', $teile);
        $pfad = str_replace('\\', '/', urldecode($pfad));
        if (str_contains($pfad, '..') || str_contains($pfad, "\0")) {
            return $this->unbekannt();
        }
        // Historische Vorschau (UI-Auftrag Phase 4, §30): Dateien eines Schnappschusses aus den Blobs, ohne Skripte
        if (($v['art'] ?? '') === 'historisch' && ! empty($v['schnappschuss_id'])) {
            return $this->historisch($w, (int) $v['schnappschuss_id'], $pfad);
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

        $inhalt = (string) file_get_contents($ziel);
        if (in_array($endung, ['html', 'htm'], true)) {
            // Gemeinsame Teile (teile/kopf.html …) per SSI-Markierung zusammensetzen (Stefan, 20.12.2026)
            $wurzelReal = realpath($wurzel) ?: $wurzel;
            $inhalt     = \App\Libraries\Einbinden::aufloesen($inhalt, $pfad, static function (string $rel) use ($wurzel, $wurzelReal): ?string {
                $voll = $wurzel . '/' . $rel;
                $real = is_file($voll) ? realpath($voll) : false;

                return $real !== false && str_starts_with($real, $wurzelReal . '/') ? (string) file_get_contents($real) : null;
            });
            // Automatisches Neuladen, sobald sich der Arbeitsstand ändert (Stefan, 20.12.2026) – nur in der Arbeitsvorschau der
            // angemeldeten Person. Kundenvorschauen (art kunde) und API-Vorschauen bleiben ohne Skripte (UI-Auftrag §43, §23).
            // Zusätzlich meldet die Seite der einbettenden Anwendung (nur dem Editor-Host) ihren Pfad und Titel, damit
            // Seitenauswahl, Zurück/Vorwärts und Aktualisieren die aktuelle Unterseite kennen (§12, §13).
            if (($v['art'] ?? '') === 'arbeit') {
                $inhalt = preg_match('#</body>#i', $inhalt) ? preg_replace('#</body>#i', self::vorschauSkript($wurzel, $w) . '</body>', $inhalt, 1) : $inhalt . self::vorschauSkript($wurzel, $w);
            }
        }

        return $this->response
            ->setHeader('Content-Type', $typen[$endung] ?? 'application/octet-stream')
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody($inhalt);
    }

    /** Dateien eines Schnappschusses ausliefern – SSI-Teile ebenfalls aus dem Manifest; nie Skripte, nie Dateien des Arbeitsstands */
    private function historisch(array $w, int $schnappschussId, string $pfad): ResponseInterface
    {
        try {
            $manifest = (new Arbeitsstand($w))->manifest($schnappschussId);
        } catch (\Throwable) {
            return $this->unbekannt();
        }
        $pfad = trim($pfad, '/');
        if ($pfad === '' || ! isset($manifest[$pfad])) {
            $pfad = ($pfad === '' ? '' : $pfad . '/') . 'index.html';
        }
        if (! isset($manifest[$pfad])) {
            return $this->unbekannt();
        }
        $lesen = static function (string $rel) use ($manifest): ?string {
            $rel = ltrim($rel, '/');
            if (! isset($manifest[$rel])) {
                return null;
            }
            $p = \App\Libraries\Vergleich::blobPfad($manifest[$rel]['sha256']);

            return $p === null ? null : (string) file_get_contents($p);
        };
        $inhalt = $lesen($pfad);
        if ($inhalt === null) {
            return $this->unbekannt();
        }
        $endung = strtolower(pathinfo($pfad, PATHINFO_EXTENSION));
        if (in_array($endung, ['html', 'htm'], true)) {
            $inhalt = \App\Libraries\Einbinden::aufloesen($inhalt, $pfad, $lesen);
        }

        return $this->response
            ->setHeader('Content-Type', \App\Libraries\Dateien::mime($pfad))
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody($inhalt);
    }

    /** Editor-Host dieser Webseite – einziger erlaubter Empfänger der postMessage-Nachrichten */
    private static function editorHerkunft(array $w): string
    {
        return 'https://' . $w['kennung'] . '.' . config('Skaldwerk')->domain;
    }

    private static function vorschauSkript(string $wurzel, array $w): string
    {
        $stand   = json_encode(self::standKennzeichen($wurzel));
        $ziel    = json_encode(self::editorHerkunft($w));

        // KI-Inspektor (UI-Auftrag Phase 3): eigenes Skript, spricht nur mit dem Editor-Host; nie in Kunden-/API-Vorschauen (Aufruf ist auf art=arbeit begrenzt)
        $inspektor = '<script src="/__skaldwerk/inspektor.js?v=' . @filemtime(FCPATH . 'assets/inspektor-seite.js') . '" data-ziel="' . esc(self::editorHerkunft($w), 'attr') . '" data-skaldwerk-vorschau></script>';

        return $inspektor . '<script data-skaldwerk-vorschau>(function(){var s=' . $stand . ',z=' . $ziel . ';'
            . 'try{if(window.parent&&window.parent!==window){window.parent.postMessage({skaldwerk:"seite",pfad:location.pathname+location.search,titel:document.title},z)}}catch(e){}'
            . 'function t(){fetch("/__skaldwerk/stand",{cache:"no-store"}).then(function(r){return r.json()}).then(function(d){if(d.stand!==s){location.reload()}else{setTimeout(t,2500)}}).catch(function(){setTimeout(t,5000)})}setTimeout(t,2500)})();</script>';
    }

    /** Das Inspektor-Skript (public/assets/inspektor-seite.js) unter dem Vorschauhost – damit es nicht mit Dateien der Website kollidiert */
    public function inspektorSkript(): ResponseInterface
    {
        $datei = FCPATH . 'assets/inspektor-seite.js';
        if (! is_file($datei)) {
            return $this->response->setStatusCode(404)->setBody('');
        }

        return $this->response->setHeader('Content-Type', 'text/javascript; charset=utf-8')->setHeader('Cache-Control', 'public, max-age=86400')->setBody((string) file_get_contents($datei));
    }

    /** Kennzeichen des Arbeitsstands für den Poller: neueste Änderungszeit, Anzahl und Bytes aller Dateien */
    public function stand(): ResponseInterface
    {
        $host = Kontext::$host;
        $w = (new WebseiteModel())->where('kennung', $host->kennung)->first();
        $v = $w === null ? null : db_connect()->table('vorschauen')->where('webseite_id', $w['id'])->where('zufall', $host->zufall)->where('widerrufen_am', null)->where('deaktiviert_am', null)->where('gueltig_bis >', Time::now()->toDateTimeString())->get()->getRowArray();
        if ($v === null) {
            return $this->response->setStatusCode(404)->setJSON(['stand' => null]);
        }

        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['stand' => self::standKennzeichen((new Arbeitsstand($w))->pfad())]);
    }

    private static function standKennzeichen(string $wurzel): string
    {
        $neueste = 0;
        $anzahl  = 0;
        $bytes   = 0;
        if (is_dir($wurzel)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($wurzel, \FilesystemIterator::SKIP_DOTS)) as $d) {
                /** @var \SplFileInfo $d */
                if ($d->isFile()) {
                    $anzahl++;
                    $bytes  += $d->getSize();
                    $neueste = max($neueste, $d->getMTime());
                }
            }
        }

        return $neueste . '-' . $anzahl . '-' . $bytes;
    }

    public function unbekannt(): ResponseInterface
    {
        $host = Kontext::$host;
        $w    = $host?->kennung ? (new WebseiteModel())->where('kennung', $host->kennung)->first() : null;
        $v    = $w === null ? null : db_connect()->table('vorschauen')->select('art, widerrufen_am, deaktiviert_am, gueltig_bis')->where('webseite_id', $w['id'])->where('zufall', $host->zufall)->get()->getRowArray();
        $gueltig = $v !== null && $v['widerrufen_am'] === null && $v['deaktiviert_am'] === null && Time::parse($v['gueltig_bis'])->isAfter(Time::now());
        // Kundenvorschau (§43): neutraler Text ohne technische Angaben – gleich, ob abgelaufen, deaktiviert oder widerrufen
        if ($v !== null && $v['art'] === 'kunde') {
            $text = $gueltig ? 'Diese Seite gibt es in der Vorschau nicht.' : 'Diese Vorschau ist derzeit nicht verfügbar. Bitte wenden Sie sich an die Person, die Ihnen den Vorschaulink zur Verfügung gestellt hat.';
            $body = view('editor/hinweis', ['text' => $text, 'rueckkehr' => null, 'kennung' => null]);
        } else {
            $body = view('editor/hinweis', ['text' => $gueltig ? 'Diese Seite gibt es in der Vorschau nicht.' : 'Diese Vorschau gibt es nicht oder nicht mehr.', 'rueckkehr' => null, 'kennung' => $host?->kennung]);
        }
        // Fehlende Unterseite in der eingebetteten Arbeitsvorschau: der Anwendung Bescheid geben, sie wechselt zur Startseite (§13)
        if ($gueltig && $v['art'] === 'arbeit') {
            $skript = '<script>try{if(window.parent&&window.parent!==window){window.parent.postMessage({skaldwerk:"fehlt",pfad:location.pathname},' . json_encode(self::editorHerkunft($w)) . ')}}catch(e){}</script>';
            $body   = str_replace('</body>', $skript . '</body>', $body);
        }

        return $this->response->setStatusCode(404)->setHeader('X-Robots-Tag', 'noindex')->setBody($body);
    }
}
