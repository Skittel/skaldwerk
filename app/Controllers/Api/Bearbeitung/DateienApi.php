<?php

declare(strict_types=1);

namespace App\Controllers\Api\Bearbeitung;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;
use ZipArchive;

/** Dateien lesen und ändern (Vertrag 11.2). Pfade relativ zur Wurzel des Arbeitsstands. */
class DateienApi extends BearbeitungController
{
    public const MAX_BYTES = 52428800;

    public function liste(): ResponseInterface
    {
        $aus = [];
        $this->sammeln($this->dateien->baum(), $aus);

        return $this->response->setJSON(['dateien' => $aus, 'anzahl' => count($aus)]);
    }

    public function lesen(string ...$teile): ResponseInterface
    {
        $pfad = $this->pfadAus($teile);
        if ($pfad === null || ! is_file($this->dateien->voll($pfad))) {
            return $this->fehler(404, 'nicht_gefunden', 'Datei nicht gefunden.');
        }

        return $this->response->setHeader('Content-Type', Dateien::mime($pfad))->setHeader('Cache-Control', 'no-store')->setHeader('X-Skaldwerk-Pfad', $pfad)->setBody((string) file_get_contents($this->dateien->voll($pfad)));
    }

    public function schreiben(string ...$teile): ResponseInterface
    {
        if ($r = $this->schreibenPruefen()) {
            return $r;
        }
        $pfad = $this->pfadAus($teile);
        if ($pfad === null) {
            return $this->fehler(422, 'ungueltig', 'Pfad unzulässig (erlaubt: Buchstaben, Ziffern, Punkt, Minus, Unterstrich, Leerzeichen; kein „..“).');
        }
        if ((int) $this->request->getHeaderLine('Content-Length') > self::MAX_BYTES) {
            return $this->fehler(413, 'zu_gross', 'Höchstens 50 MB je Datei.');
        }
        $inhalt = (string) $this->request->getBody();
        if (strlen($inhalt) > self::MAX_BYTES) {
            return $this->fehler(413, 'zu_gross', 'Höchstens 50 MB je Datei.');
        }
        $neu = ! is_file($this->dateien->voll($pfad));
        try {
            if (! $neu && $this->dateien->lesen($pfad) === $inhalt) {
                return $this->response->setJSON(['pfad' => $pfad, 'bytes' => strlen($inhalt), 'geaendert' => false]);
            }
            $this->dateien->schreiben($pfad, $inhalt);
        } catch (RuntimeException $e) {
            return $this->fehler(422, 'ungueltig', $e->getMessage());
        }
        $sid = $this->festhalten($neu ? 'angelegt' : 'bearbeitet', $pfad . ($neu ? ' angelegt' : ' gespeichert'), ['pfad' => $pfad, 'bytes' => strlen($inhalt)], [$pfad]);

        return $this->response->setStatusCode($neu ? 201 : 200)->setJSON(['pfad' => $pfad, 'bytes' => strlen($inhalt), 'geaendert' => true, 'sha256' => hash('sha256', $inhalt), 'schnappschuss' => $sid]);
    }

    public function ersetzen(string ...$teile): ResponseInterface
    {
        if ($r = $this->schreibenPruefen()) {
            return $r;
        }
        $pfad = $this->pfadAus($teile);
        if ($pfad === null || ! is_file($this->dateien->voll($pfad))) {
            return $this->fehler(404, 'nicht_gefunden', 'Datei nicht gefunden.');
        }
        $b = $this->body();
        if ($b === null || ! isset($b['alt']) || ! is_string($b['alt']) || $b['alt'] === '' || ! isset($b['neu']) || ! is_string($b['neu'])) {
            return $this->fehler(422, 'ungueltig', 'Body: { "alt": "…", "neu": "…", "alle": false }; alt darf nicht leer sein.');
        }
        if (! Dateien::istTextEndung($pfad)) {
            return $this->fehler(422, 'ungueltig', 'Ersetzen geht nur in Textdateien.');
        }
        $inhalt = $this->dateien->lesen($pfad);
        $n = substr_count($inhalt, $b['alt']);
        if ($n === 0) {
            return $this->fehler(404, 'nicht_gefunden', '„alt“ kommt in der Datei nicht vor.');
        }
        if ($n > 1 && empty($b['alle'])) {
            return $this->fehler(409, 'mehrdeutig', '„alt“ kommt ' . $n . '-mal vor; mehr Kontext mitgeben oder "alle": true.');
        }
        $neu = str_replace($b['alt'], $b['neu'], $inhalt);
        $this->dateien->schreiben($pfad, $neu);
        $sid = $this->festhalten('bearbeitet', $pfad . ': ' . $n . ' Stelle(n) ersetzt', ['pfad' => $pfad, 'ersetzt' => $n], [$pfad]);

        return $this->response->setJSON(['pfad' => $pfad, 'ersetzt' => $n, 'bytes' => strlen($neu), 'schnappschuss' => $sid]);
    }

    public function umbenennen(string ...$teile): ResponseInterface
    {
        if ($r = $this->schreibenPruefen()) {
            return $r;
        }
        $von = $this->pfadAus($teile);
        $b = $this->body();
        $nach = $b === null ? null : Dateien::normalisieren((string) ($b['neu'] ?? ''));
        if ($von === null || $nach === null || $nach === '') {
            return $this->fehler(422, 'ungueltig', 'Body: { "neu": "pfad/neuer-name.html" }');
        }
        try {
            $this->dateien->umbenennen($von, $nach);
        } catch (RuntimeException $e) {
            return $this->fehler(str_contains($e->getMessage(), 'nicht gefunden') ? 404 : 422, str_contains($e->getMessage(), 'nicht gefunden') ? 'nicht_gefunden' : 'ungueltig', $e->getMessage());
        }
        $sid = $this->festhalten('umbenannt', $von . ' → ' . $nach, ['pfad' => $von, 'nach' => $nach], [$von, $nach]);

        return $this->response->setJSON(['von' => $von, 'nach' => $nach, 'schnappschuss' => $sid]);
    }

    public function loeschen(string ...$teile): ResponseInterface
    {
        if ($r = $this->schreibenPruefen()) {
            return $r;
        }
        $pfad = $this->pfadAus($teile);
        if ($pfad === null) {
            return $this->fehler(422, 'ungueltig', 'Pfad unzulässig.');
        }
        try {
            $n = $this->dateien->loeschen($pfad);
        } catch (RuntimeException $e) {
            return $this->fehler(404, 'nicht_gefunden', $e->getMessage());
        }
        $sid = $this->festhalten('geloescht', $pfad . ' gelöscht', ['pfad' => $pfad, 'anzahl' => $n], [$pfad]);

        return $this->response->setJSON(['pfad' => $pfad, 'geloescht' => $n, 'schnappschuss' => $sid]);
    }

    /** POST /dateien: ZIP entpacken, ?ersetzen=1 leert vorher den Arbeitsstand */
    public function zip(): ResponseInterface
    {
        if ($r = $this->schreibenPruefen((string) $this->request->getGet('ersetzen') === '1' ? 'bearbeiten' : 'hochladen')) {
            return $r;
        }
        $roh = (string) $this->request->getBody();
        if ($roh === '' || strlen($roh) > Arbeitsstand::MAX_BYTES) {
            return $this->fehler($roh === '' ? 422 : 413, $roh === '' ? 'ungueltig' : 'zu_gross', $roh === '' ? 'Body muss die ZIP-Datei sein (Content-Type application/zip).' : 'ZIP höchstens 200 MB.');
        }
        $tmp = tempnam(WRITEPATH . 'uploads', 'api-zip-');
        file_put_contents($tmp, $roh);
        try {
            if ((string) $this->request->getGet('ersetzen') === '1') {
                $warnungen = $this->arbeit->ausZipErsetzen($tmp);
                if ($warnungen !== []) {
                    throw new RuntimeException(implode(' ', $warnungen));
                }
                $pfade = array_column($this->sammelnFlach(), 'pfad');
                $ok    = count($pfade);
            } else {
                [$pfade, $abgelehnt] = $this->entpacken($tmp);
                $ok = count($pfade);
            }
        } catch (RuntimeException $e) {
            @unlink($tmp);

            return $this->fehler(422, 'ungueltig', $e->getMessage());
        }
        @unlink($tmp);
        $sid = $this->festhalten('hochgeladen', $ok . ' Datei(en) aus ZIP' . ((string) $this->request->getGet('ersetzen') === '1' ? ' (Arbeitsstand ersetzt)' : ''), ['anzahl' => $ok, 'ersetzt' => (string) $this->request->getGet('ersetzen') === '1'], is_array($pfade) ? array_slice($pfade, 0, 200) : []);

        return $this->response->setJSON(['dateien' => $ok, 'abgelehnt' => $abgelehnt ?? [], 'schnappschuss' => $sid]);
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private function entpacken(string $zipPfad): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPfad) !== true) {
            throw new RuntimeException('ZIP lässt sich nicht öffnen.');
        }
        if ($zip->numFiles > Arbeitsstand::MAX_DATEIEN) {
            throw new RuntimeException('Mehr als ' . Arbeitsstand::MAX_DATEIEN . ' Einträge.');
        }
        $ok = $abgelehnt = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_ends_with($name, '/')) {
                continue;
            }
            $rel = Dateien::normalisieren($name);
            if ($rel === null || $rel === '' || ! Dateien::erlaubt($rel)) {
                $abgelehnt[] = $name;
                continue;
            }
            $this->dateien->schreiben($rel, (string) $zip->getFromIndex($i));
            $ok[] = $rel;
        }
        $zip->close();

        return [$ok, $abgelehnt];
    }

    /** @return list<array{pfad: string}> */
    private function sammelnFlach(): array
    {
        $aus = [];
        $this->sammeln($this->dateien->baum(), $aus);

        return $aus;
    }

    private function sammeln(array $knoten, array &$liste): void
    {
        foreach ($knoten as $k) {
            if ($k['typ'] === 'ordner') {
                $this->sammeln($k['kinder'], $liste);
            } else {
                $voll = $this->dateien->voll($k['pfad']);
                $liste[] = ['pfad' => $k['pfad'], 'bytes' => (int) $k['bytes'], 'geaendert_am' => date(DATE_ATOM, (int) filemtime($voll)), 'sha256' => hash_file('sha256', $voll), 'text' => Dateien::istTextEndung($k['pfad'])];
            }
        }
    }
}
