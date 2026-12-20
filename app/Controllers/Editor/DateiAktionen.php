<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/** Dateiaktionen des Editors: hochladen, herunterladen, Arbeitsstand aus ZIP ersetzen, zurücksetzen – jede Änderung legt einen Schnappschuss an. Einen Texteditor gibt es nicht (19.12.2026). */
class DateiAktionen extends EditorBasis
{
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

    /** Datei oder Ordner umbenennen bzw. in einen anderen Ordner verschieben (Stefan, 20.12.2026) */
    public function umbenennen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt('bearbeiten')) {
            return $r;
        }
        $von  = $this->pfad('von');
        $nach = $this->pfad('nach');
        if ($von === null || $von === '' || $nach === null || $nach === '') {
            return $this->zurueck('Bitte einen gültigen neuen Pfad angeben (Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich; Ordner mit „/“).', 'fehler', $von ?: null);
        }
        if ($von === $nach) {
            return $this->zurueck('Der Pfad ist unverändert.', 'ok', $von);
        }
        try {
            $this->dateien->umbenennen($von, $nach);
        } catch (\Throwable $e) {
            return $this->zurueck('Umbenennen fehlgeschlagen: ' . $e->getMessage(), 'fehler', $von);
        }
        $this->festhalten('umbenannt', $von . ' → ' . $nach, ['pfad' => $von, 'nach' => $nach]);
        $hinweis = Dateien::istBild($nach) || ! Dateien::istTextEndung($nach) ? ' Verweise im HTML/CSS auf den alten Pfad bitte anpassen (oder die KI darum bitten).' : '';

        return $this->zurueck($von . ' → ' . $nach . '.' . $hinweis, 'ok', is_file($this->dateien->voll($nach)) ? $nach : null);
    }

    /** Neue leere Textdatei anlegen (Stefan, 20.12.2026) */
    public function anlegen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt('bearbeiten')) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '') {
            return $this->zurueck('Bitte einen gültigen Pfad angeben, z. B. impressum.html oder css/extra.css.', 'fehler');
        }
        if (! Dateien::istTextEndung($pfad)) {
            return $this->zurueck('Neue Dateien hier nur als Textdatei (html, css, js, json, txt, md, xml, svg …); Bilder entstehen unter „Bilder“ oder per Hochladen.', 'fehler');
        }
        if ($this->dateien->existiert($pfad)) {
            return $this->zurueck('Die Datei gibt es schon.', 'fehler', $pfad);
        }
        try {
            $this->dateien->schreiben($pfad, '');
        } catch (\Throwable $e) {
            return $this->zurueck('Anlegen fehlgeschlagen: ' . $e->getMessage(), 'fehler');
        }
        $this->festhalten('datei_angelegt', $pfad . ' angelegt (leer)', ['pfad' => $pfad]);

        return $this->zurueck($pfad . ' angelegt – jetzt im Editor füllen oder die KI bitten.', 'ok', $pfad);
    }

    /** Textdatei aus dem Editor speichern (Stefan, 20.12.2026: Editor mit Speichern-Knopf für alle Textdateien) */
    public function speichern(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt('bearbeiten')) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '' || ! Dateien::istTextEndung($pfad)) {
            return $this->zurueck('Diese Datei lässt sich hier nicht speichern.', 'fehler', $pfad ?: null);
        }
        $inhalt = str_replace("\r\n", "\n", (string) $this->request->getPost('inhalt'));
        if (strlen($inhalt) > Dateien::MAX_TEXT_BYTES) {
            return $this->zurueck('Die Datei ist größer als ' . Dateien::groesse(Dateien::MAX_TEXT_BYTES) . ' – bitte als Upload.', 'fehler', $pfad);
        }
        if ($this->dateien->existiert($pfad) && $this->dateien->lesen($pfad) === $inhalt) {
            return $this->zurueck('Keine Änderung.', 'ok', $pfad);
        }
        try {
            $this->dateien->schreiben($pfad, $inhalt);
        } catch (\Throwable $e) {
            return $this->zurueck('Speichern fehlgeschlagen: ' . $e->getMessage(), 'fehler', $pfad);
        }
        $this->festhalten('datei_geaendert', $pfad . ' im Editor gespeichert', ['pfad' => $pfad, 'bytes' => strlen($inhalt)]);

        return $this->zurueck($pfad . ' gespeichert (' . Dateien::groesse(strlen($inhalt)) . ').', 'ok', $pfad);
    }

    /** Datei löschen (Stefan, 20.12.2026: nachträglich umbenennen, verschieben, löschen) */
    public function loeschen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt('bearbeiten')) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '' || ! $this->dateien->existiert($pfad)) {
            return $this->zurueck('Datei nicht gefunden.', 'fehler');
        }
        try {
            $n = $this->dateien->loeschen($pfad);
        } catch (\Throwable $e) {
            return $this->zurueck('Löschen fehlgeschlagen: ' . $e->getMessage(), 'fehler', $pfad);
        }
        $this->festhalten('datei_geloescht', $pfad . ' gelöscht', ['pfad' => $pfad, 'anzahl' => $n]);

        return $this->zurueck($pfad . ' gelöscht' . ($n > 1 ? ' (' . $n . ' Dateien)' : '') . '. Der vorige Stand bleibt im Verlauf; Verweise im HTML/CSS bitte anpassen.', 'ok');
    }

    /** Ganzen Arbeitsstand als ZIP herunterladen – zum Bearbeiten außerhalb */
    public function herunterladen(): ResponseInterface
    {
        $tmp = tempnam(sys_get_temp_dir(), 'skw');
        try {
            $this->arbeit->zipAusArbeit($tmp);
            $name = $this->webseite['kennung'] . '-arbeitsstand-' . date('Ymd-Hi') . '.zip';

            return $this->response->setHeader('Content-Type', 'application/zip')->setHeader('Cache-Control', 'no-store')->setHeader('X-Robots-Tag', 'noindex')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')->setBody((string) file_get_contents($tmp));
        } finally {
            @unlink($tmp);
        }
    }

    /** Arbeitsstand komplett durch ein hochgeladenes ZIP ersetzen (außerhalb bearbeitet); der vorige Stand bleibt im Verlauf */
    public function ersetzen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt('hochladen')) {
            return $r;
        }
        $zip = $this->request->getFile('zip');
        if ($zip === null || ! $zip->isValid()) {
            return $this->zurueck('Keine ZIP-Datei erhalten' . ($zip !== null ? ': ' . $zip->getErrorString() : '.'), 'fehler');
        }
        $fehler = $this->arbeit->ausZipErsetzen($zip->getTempName());
        if ($fehler !== []) {
            return $this->zurueck('ZIP abgelehnt: ' . implode('; ', array_slice($fehler, 0, 5)), 'fehler');
        }
        // Kennzahlen kommen aus dem Schnappschuss – also erst festhalten, dann zählen
        $id = $this->festhalten('hochgeladen', 'Arbeitsstand aus ZIP ersetzt', ['zip' => $zip->getClientName()]);
        $n  = count($this->arbeit->manifest($id));

        return $this->zurueck('Arbeitsstand ersetzt: ' . $n . ' Dateien. Der vorige Stand steht im Verlauf.', 'ok');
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
