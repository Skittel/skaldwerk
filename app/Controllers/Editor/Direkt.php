<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Dateien;
use App\Libraries\Direktbearbeitung;
use App\Libraries\Einbinden;
use App\Libraries\Inspektor;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Visueller Editor, Reiter „Direkt“ (Phase B, 22.12.2026): Ist-Werte eines gewählten Elements lesen und Änderungen
 * ohne KI in den Quellcode schreiben. Recht „bearbeiten“; Schreiben nur mit gehaltener Bearbeitung, jede Speicherung
 * ein Schnappschuss (wie der Editor). Antworten immer JSON mit frischem CSRF-Token.
 */
class Direkt extends Editor
{
    /** POST kontext → Fundstelle und Ist-Werte */
    public function element(): ResponseInterface
    {
        if (! $this->darf('bearbeiten')) {
            return $this->json(false, ['meldung' => 'Dafür fehlt das Recht „bearbeiten“.'], 403);
        }
        [$seite, $element, $fehler] = $this->kontext();
        if ($fehler !== null) {
            return $this->json(false, ['meldung' => $fehler], 422);
        }
        $quelle = (new Inspektor($this->dateien, $this->dateien->voll('')))->fundstelle($seite, $element);
        if ($quelle === null) {
            return $this->json(true, ['quelle' => null, 'element' => null]);
        }
        $src  = str_replace("\r\n", "\n", $this->dateien->lesen($quelle['datei']));
        $ist  = Direktbearbeitung::lesen($src, (int) $quelle['zeile'], $element);
        if ($ist === null) {
            return $this->json(true, ['quelle' => $quelle, 'element' => null]);
        }

        return $this->json(true, ['quelle' => $quelle, 'element' => $ist, 'sha256' => hash('sha256', $src), 'tags' => $ist['wechselbar'] ? Direktbearbeitung::TAGS_WECHSEL : null]);
    }

    /** POST kontext, aenderungen (JSON), sha256 → Datei ändern + Schnappschuss */
    public function speichern(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt('bearbeiten')) {
            return $r;
        }
        [$seite, $element, $fehler] = $this->kontext();
        if ($fehler !== null) {
            return $this->json(false, ['meldung' => $fehler], 422);
        }
        $aenderungen = json_decode((string) $this->request->getPost('aenderungen'), true);
        if (! is_array($aenderungen) || $aenderungen === []) {
            return $this->json(false, ['meldung' => 'Keine Änderung angegeben.'], 422);
        }
        $quelle = (new Inspektor($this->dateien, $this->dateien->voll('')))->fundstelle($seite, $element);
        if ($quelle === null) {
            return $this->json(false, ['meldung' => 'Keine eindeutige Fundstelle im Quellcode – bitte „Mit KI“ oder den Editor verwenden.'], 409);
        }
        $datei = (string) $quelle['datei'];
        $src   = str_replace("\r\n", "\n", $this->dateien->lesen($datei));
        $basis = (string) $this->request->getPost('sha256');
        if ($basis !== '' && $basis !== hash('sha256', $src)) {
            return $this->json(false, ['meldung' => '/' . $datei . ' wurde inzwischen geändert. Bitte die Seite neu laden und erneut ändern.', 'konflikt' => true], 409);
        }
        $erg = Direktbearbeitung::anwenden($src, (int) $quelle['zeile'], $element, $aenderungen, $fehler);
        if ($erg === null) {
            return $this->json(false, ['meldung' => $fehler ?? 'Änderung nicht möglich.'], 422);
        }
        [$neu, $was] = $erg;
        if ($was === []) {
            return $this->json(true, ['meldung' => 'Keine Änderung.', 'unveraendert' => true, 'sha256' => hash('sha256', $src)]);
        }
        try {
            $this->dateien->schreiben($datei, $neu);
        } catch (\Throwable $e) {
            return $this->json(false, ['meldung' => 'Speichern fehlgeschlagen: ' . $e->getMessage()], 500);
        }
        $label = $element['label'] !== '' ? $element['label'] : '‹' . $element['tag'] . '›';
        $bemerkung = $label . ' auf /' . $seite . ' direkt geändert: ' . implode(', ', $was);
        $id = $this->festhalten('direkt_geaendert', $bemerkung, ['pfad' => $datei, 'seite' => $seite, 'was' => $was, 'selector' => $element['selector']]);

        return $this->json(true, ['meldung' => 'Gespeichert: ' . implode(', ', $was) . '.', 'schnappschuss' => $id, 'sha256' => hash('sha256', $neu), 'was' => $was, 'datei' => $datei]);
    }

    /** Seite + Element aus dem Inspektor-Kontext (Teilmenge von Ki::inspektorKontext) */
    private function kontext(): array
    {
        $k     = (array) json_decode((string) $this->request->getPost('kontext'), true);
        $seite = Dateien::normalisieren((string) ($k['seite'] ?? ''));
        if ($seite === null) {
            return [null, null, 'Ungültiger Seitenpfad.'];
        }
        $seite = ltrim($seite, '/');
        if ($seite === '' || str_ends_with($seite, '/')) {
            $seite .= 'index.html';
        }
        if (! Einbinden::istHtml($seite) || ! is_file($this->dateien->voll($seite))) {
            return [null, null, 'Die Seite /' . $seite . ' gibt es im Arbeitsstand nicht (mehr).'];
        }
        $e   = (array) ($k['element'] ?? []);
        $tag = strtolower((string) ($e['tag'] ?? ''));
        if (! preg_match('/^[a-z][a-z0-9-]{0,30}$/', $tag)) {
            return [null, null, 'Ungültiges Element.'];
        }
        $sauber = static fn ($s, int $max): string => mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $s)), 0, $max);
        $id = (string) ($e['id'] ?? '');

        return [$seite, [
            'tag'      => $tag,
            'label'    => $sauber($e['label'] ?? '', 40),
            'id'       => preg_match('/^[\w-]{1,80}$/u', $id) ? $id : '',
            'classes'  => array_values(array_filter(array_map('strval', array_slice((array) ($e['classes'] ?? []), 0, 20)), static fn ($c) => preg_match('/^[\w-]{1,80}$/u', $c) === 1)),
            'text'     => $sauber($e['text'] ?? '', 300),
            'selector' => $sauber($e['selector'] ?? '', 300),
            'href'     => $sauber($e['href'] ?? '', 500),
            'src'      => $sauber($e['src'] ?? '', 500),
        ], null];
    }
}
