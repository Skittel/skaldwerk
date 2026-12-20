<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Dateien;
use App\Libraries\Farbanalyse;
use App\Libraries\Suche;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Projektweite Suche und Farbanalyse für den Werkzeugbereich „Suche“ (Editor-Modernisierung, 20.12.2026,
 * §22–§27, Farbersetzung §31). Nur der Arbeitsstand der Webseite dieser Sitzung (EditorBasis bindet Mandant und Rechte);
 * auch im Lesemodus erlaubt. POST, damit Suchbegriffe nicht in Zugriffsprotokollen landen; nichts wird geloggt.
 */
class Projektsuche extends EditorBasis
{
    public function text(): ResponseInterface
    {
        $begriff = str_replace("\r\n", "\n", (string) $this->request->getPost('q'));
        $erg = (new Suche($this->dateien))->text($begriff, [
            'gross'  => $this->request->getPost('gross') === '1',
            'wort'   => $this->request->getPost('wort') === '1',
            'regex'  => $this->request->getPost('regex') === '1',
            'system' => $this->request->getPost('system') === '1',
            'filter' => (string) $this->request->getPost('filter'),
            'ab'     => (int) $this->request->getPost('ab'),
            'max'    => (int) ($this->request->getPost('max') ?: Suche::MAX_TREFFER),
        ]);
        if (isset($erg['fehler'])) {
            return $this->json(false, ['meldung' => $erg['fehler']], 422);
        }

        return $this->json(true, $erg);
    }

    public function farben(): ResponseInterface
    {
        return $this->json(true, (new Farbanalyse($this->dateien))->palette($this->request->getPost('system') === '1'));
    }

    /**
     * Gezielte Farbersetzung (Phase 4, §31): $stellen JSON [{pfad, byte, roh}], $nach neue Farbe, $vorschau=1 liefert nur
     * die neuen Inhalte je Datei (nichts wird geschrieben). Beim Anwenden: Recht + Sperre, Hashes je Datei gegen $basis
     * prüfen, alle neuen Inhalte erst berechnen, dann schreiben, ein gemeinsamer Verlaufseintrag. Keine KI.
     */
    public function ersetzen(): ResponseInterface
    {
        $vorschau = $this->request->getPost('vorschau') === '1';
        if (! $vorschau && ($r = $this->schreibenErlaubt('bearbeiten'))) {
            return $r;
        }
        if ($vorschau && ! $this->darf('bearbeiten')) {
            return $this->json(false, ['meldung' => 'Dafür fehlt das Recht „bearbeiten“.'], 403);
        }
        if (! $vorschau && $this->arbeit->kiLaufAktiv()) {
            return $this->json(false, ['meldung' => 'Während eines KI-Auftrags sind keine Änderungen möglich.'], 409);
        }
        $von  = (string) $this->request->getPost('von');
        $neu  = Farbanalyse::parse((string) $this->request->getPost('nach'));
        $roh  = json_decode((string) $this->request->getPost('stellen'), true);
        $basis = (array) (json_decode((string) $this->request->getPost('basis'), true) ?: []);
        if ($neu === null) {
            return $this->json(false, ['meldung' => 'Die neue Farbe ist keine gültige Farbangabe.'], 422);
        }
        if (! is_array($roh) || $roh === [] || count($roh) > 5000) {
            return $this->json(false, ['meldung' => 'Keine Fundstellen gewählt.'], 422);
        }
        $jeDatei = [];
        foreach ($roh as $st) {
            $pfad = Dateien::normalisieren((string) ($st['pfad'] ?? ''));
            if ($pfad === null || $pfad === '' || Farbanalyse::sprache($pfad) === null) {
                return $this->json(false, ['meldung' => 'Ungültige Fundstelle.'], 422);
            }
            $jeDatei[$pfad][] = ['byte' => (int) ($st['byte'] ?? -1), 'roh' => (string) ($st['roh'] ?? '')];
        }
        $neuHex  = Farbanalyse::hex($neu) . ($neu['a'] < 1 ? ' (' . round($neu['a'] * 100) . ' % Deckkraft)' : '');
        $dateien = [];
        $gesamt  = 0;
        foreach ($jeDatei as $pfad => $stellen) {
            if (! $this->dateien->existiert($pfad)) {
                return $this->json(false, ['meldung' => '/' . $pfad . ' gibt es nicht mehr.'], 409);
            }
            $inhalt = $this->dateien->lesen($pfad);
            $sha    = hash('sha256', $inhalt);
            if (! $vorschau && isset($basis[$pfad]) && $basis[$pfad] !== $sha) {
                return $this->json(false, ['meldung' => '/' . $pfad . ' wurde inzwischen geändert. Bitte die Vorschau erneut öffnen.', 'konflikt' => true, 'pfad' => $pfad], 409);
            }
            $e = Farbanalyse::ersetzen($inhalt, Farbanalyse::sprache($pfad), $stellen, $neu);
            if ($e['fehler'] !== null) {
                return $this->json(false, ['meldung' => '/' . $pfad . ': ' . $e['fehler'], 'konflikt' => true, 'pfad' => $pfad], 409);
            }
            $dateien[$pfad] = ['pfad' => $pfad, 'anzahl' => $e['anzahl'], 'basis' => $sha, 'vorher' => $inhalt, 'nachher' => $e['inhalt']];
            $gesamt += $e['anzahl'];
        }
        $text = 'Farbe ' . $von . ' durch ' . $neuHex . ' ersetzt. ' . $gesamt . ($gesamt === 1 ? ' Fundstelle' : ' Fundstellen') . ' in ' . count($dateien) . (count($dateien) === 1 ? ' Datei' : ' Dateien') . ' geändert.';
        if ($vorschau) {
            return $this->json(true, ['text' => $text, 'anzahl' => $gesamt, 'dateien' => array_values($dateien)]);
        }
        // Anwenden: erst alles berechnet, jetzt schreiben; bei einem Fehler die schon geschriebenen Dateien zurücksetzen
        $geschrieben = [];
        try {
            foreach ($dateien as $pfad => $d) {
                $this->dateien->schreiben($pfad, $d['nachher']);
                $geschrieben[] = $pfad;
            }
        } catch (\Throwable $ex) {
            foreach ($geschrieben as $pfad) {
                try {
                    $this->dateien->schreiben($pfad, $dateien[$pfad]['vorher']);
                } catch (\Throwable) {
                }
            }

            return $this->json(false, ['meldung' => 'Schreiben fehlgeschlagen, es wurde nichts geändert: ' . $ex->getMessage()], 500);
        }
        $id = $this->festhalten('farbe_ersetzt', $text, ['von' => $von, 'nach' => Farbanalyse::hex($neu), 'alpha' => $neu['a'], 'anzahl' => $gesamt, 'dateien' => array_map(static fn ($d) => ['pfad' => $d['pfad'], 'anzahl' => $d['anzahl']], array_values($dateien))]);

        return $this->json(true, ['meldung' => $text, 'anzahl' => $gesamt, 'schnappschuss' => $id, 'dateien' => array_map(static fn ($d) => ['pfad' => $d['pfad'], 'anzahl' => $d['anzahl'], 'sha256' => hash('sha256', $d['nachher'])], array_values($dateien))]);
    }
}
