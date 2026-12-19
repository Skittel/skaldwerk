<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/** Schreibende Dateiaktionen des Editors; jede legt einen Schnappschuss an. */
class DateiAktionen extends EditorBasis
{
    public function speichern(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt()) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '') {
            return $this->zurueck('Ungültiger Pfad.', 'fehler');
        }
        $inhalt = (string) $this->request->getPost('inhalt');
        $inhalt = str_replace("\r\n", "\n", $inhalt);
        if (strlen($inhalt) > Dateien::MAX_TEXT_BYTES) {
            return $this->zurueck('Datei zu groß für den Texteditor (2 MB).', 'fehler', $pfad);
        }
        try {
            $alt = is_file($this->dateien->voll($pfad)) ? $this->dateien->lesen($pfad) : null;
            if ($alt === $inhalt) {
                return $this->zurueck('Keine Änderung.', 'ok', $pfad);
            }
            $this->dateien->schreiben($pfad, $inhalt);
        } catch (RuntimeException $e) {
            return $this->zurueck($e->getMessage(), 'fehler', $pfad);
        }
        $this->festhalten('bearbeitet', $pfad . ' gespeichert', ['pfad' => $pfad, 'bytes' => strlen($inhalt)]);

        return $this->zurueck($pfad . ' gespeichert.', 'ok', $pfad);
    }

    public function anlegen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt()) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        $typ  = (string) $this->request->getPost('typ') === 'ordner' ? 'ordner' : 'datei';
        if ($pfad === null || $pfad === '') {
            return $this->zurueck('Ungültiger Name. Erlaubt sind Buchstaben, Ziffern, Punkt, Minus, Unterstrich.', 'fehler');
        }
        if ($this->dateien->existiert($pfad)) {
            return $this->zurueck($pfad . ' gibt es schon.', 'fehler', $pfad);
        }
        try {
            if ($typ === 'ordner') {
                $this->dateien->ordnerAnlegen($pfad);
            } else {
                $this->dateien->schreiben($pfad, Dateien::endung($pfad) === 'html' ? "<!doctype html>\n<html lang=\"" . esc($this->webseite['sprache'] ?: 'de', 'attr') . "\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<title></title>\n</head>\n<body>\n\n</body>\n</html>\n" : '');
            }
        } catch (RuntimeException $e) {
            return $this->zurueck($e->getMessage(), 'fehler');
        }
        if ($typ === 'datei') {
            $this->festhalten('angelegt', $pfad . ' angelegt', ['pfad' => $pfad]);
        }

        return $this->zurueck($pfad . ' angelegt.', 'ok', $typ === 'datei' ? $pfad : null);
    }

    public function umbenennen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt()) {
            return $r;
        }
        $von  = $this->pfad('von');
        $nach = $this->pfad('nach');
        if ($von === null || $von === '' || $nach === null || $nach === '') {
            return $this->zurueck('Ungültiger Pfad.', 'fehler');
        }
        try {
            $this->dateien->umbenennen($von, $nach);
        } catch (RuntimeException $e) {
            return $this->zurueck($e->getMessage(), 'fehler', $von);
        }
        $this->festhalten('umbenannt', $von . ' → ' . $nach, ['pfad' => $von, 'nach' => $nach]);

        return $this->zurueck('Umbenannt in ' . $nach . '.', 'ok', is_file($this->dateien->voll($nach)) ? $nach : null);
    }

    public function loeschen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt()) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '') {
            return $this->zurueck('Ungültiger Pfad.', 'fehler');
        }
        try {
            $n = $this->dateien->loeschen($pfad);
        } catch (RuntimeException $e) {
            return $this->zurueck($e->getMessage(), 'fehler', $pfad);
        }
        $this->festhalten('geloescht', $pfad . ' gelöscht', ['pfad' => $pfad, 'anzahl' => $n]);

        return $this->zurueck($pfad . ' gelöscht (im Verlauf wiederherstellbar).', 'ok');
    }

    public function hochladen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt('hochladen')) {
            return $r;
        }
        $ordner = $this->pfad('ordner');
        if ($ordner === null) {
            return $this->zurueck('Ungültiger Zielordner.', 'fehler');
        }
        $dateien = $this->request->getFileMultiple('dateien') ?? [];
        $ok = $fehler = [];
        $gesamt = 0;
        foreach ($dateien as $d) {
            if (! $d->isValid()) {
                $fehler[] = $d->getClientName() . ': ' . $d->getErrorString();
                continue;
            }
            $name = Dateien::normalisieren($d->getClientName());
            if ($name === null || $name === '' || str_contains($name, '/') || ! Dateien::erlaubt($name)) {
                $fehler[] = $d->getClientName() . ': Name oder Typ nicht erlaubt';
                continue;
            }
            $rel = ($ordner === '' ? '' : $ordner . '/') . $name;
            try {
                is_dir(dirname($this->dateien->voll($rel))) || mkdir(dirname($this->dateien->voll($rel)), 0750, true);
                $d->move(dirname($this->dateien->voll($rel)), basename($rel), true);
                $ok[] = $rel;
                $gesamt += (int) filesize($this->dateien->voll($rel));
            } catch (\Throwable $e) {
                $fehler[] = $name . ': ' . $e->getMessage();
            }
        }
        if ($ok !== []) {
            $id = $this->arbeit->schnappschuss($this->akteur(), 'hochgeladen', count($ok) . ' Datei(en) hochgeladen');
            \App\Libraries\Protokoll::schreiben((int) $this->webseite['id'], 'hochgeladen', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], ['pfade' => $ok, 'bytes' => $gesamt, 'sitzung_id' => $this->sitzung['id']], ['schnappschuss_nachher' => $id, 'dateien' => json_encode($ok, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
        $m = count($ok) . ' Datei(en) hochgeladen.' . ($fehler !== [] ? ' Abgelehnt: ' . implode('; ', $fehler) : '');

        return $this->zurueck($m, $fehler === [] ? 'ok' : 'fehler', count($ok) === 1 && is_file($this->dateien->voll($ok[0])) ? $ok[0] : null);
    }

    /** Datei roh ausliefern (Bildvorschau, Download) */
    public function laden(): ResponseInterface
    {
        $pfad = $this->pfad('pfad', false);
        if ($pfad === null || $pfad === '' || ! is_file($this->dateien->voll($pfad))) {
            return $this->response->setStatusCode(404)->setBody('nicht gefunden');
        }
        $voll = $this->dateien->voll($pfad);

        return $this->response->setHeader('Content-Type', Dateien::mime($pfad))->setHeader('Cache-Control', 'no-store')->setHeader('X-Robots-Tag', 'noindex')
            ->setHeader('Content-Disposition', ((string) $this->request->getGet('download') === '1' ? 'attachment' : 'inline') . '; filename="' . basename($pfad) . '"')
            ->setBody((string) file_get_contents($voll));
    }

    /** Rückgängig: auf einen Schnappschuss zurücksetzen */
    public function wiederherstellen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt()) {
            return $r;
        }
        $id = (int) $this->request->getPost('schnappschuss');
        $z = db_connect()->table('schnappschuesse')->where('id', $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($z === null) {
            return $this->zurueck('Schnappschuss unbekannt.', 'fehler');
        }
        try {
            $neu = $this->arbeit->wiederherstellen($id, $this->akteur());
        } catch (RuntimeException $e) {
            return $this->zurueck($e->getMessage(), 'fehler');
        }
        \App\Libraries\Protokoll::schreiben((int) $this->webseite['id'], 'wiederhergestellt', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], ['schnappschuss' => $id, 'zeit' => $z['zeit'], 'sitzung_id' => $this->sitzung['id']], ['schnappschuss_vorher' => $id, 'schnappschuss_nachher' => $neu]);

        return $this->zurueck('Arbeitsstand auf ' . substr($z['zeit'], 0, 16) . ' zurückgesetzt.', 'ok');
    }
}
