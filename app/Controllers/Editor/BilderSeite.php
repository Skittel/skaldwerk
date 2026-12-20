<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Bild\Bilder;
use App\Libraries\Dateien;
use App\Libraries\Ki\Kosten;
use App\Libraries\Protokoll;
use App\Models\SitzungModel;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use RuntimeException;

/** Bilder im Editor: erzeugen, bearbeiten, ableiten, Stilprofil (Vertrag 13.2). */
class BilderSeite extends Editor
{
    public function index(): string
    {
        $alle = [];
        $this->sammeln($this->dateien->baum(), $alle);
        $entwuerfe = array_values(array_filter($alle, static fn ($p) => str_starts_with($p['pfad'], 'bilder/entwuerfe/')));
        $bilder    = array_values(array_filter($alle, static fn ($p) => ! str_starts_with($p['pfad'], 'bilder/entwuerfe/')));

        return view('editor/bilder', $this->ansicht() + [
            'bilder'    => $bilder,
            'entwuerfe' => $entwuerfe,
            'formate'   => Bilder::FORMATE,
            'stufen'    => array_values(array_intersect(SitzungModel::STUFEN, (array) json_decode((string) $this->sitzung['ki_modelle'], true) ?: ['standard'])),
            'limit'     => Kosten::limitStand($this->webseite),
            'anbieter'  => Bilder::anbieter('standard'),
        ]);
    }

    public function erzeugen(): ResponseInterface
    {
        if ($r = $this->kiErlaubt()) {
            return $r;
        }
        $prompt = trim((string) $this->request->getPost('prompt'));
        if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 4000) {
            return $this->zu('/bilder', 'Bitte eine Bildbeschreibung mit 3 bis 4.000 Zeichen eingeben.', 'fehler');
        }
        $format = (string) $this->request->getPost('format');
        if (! isset(Bilder::FORMATE[$format])) {
            $format = 'quer';
        }
        $anzahl = max(1, min(4, (int) $this->request->getPost('anzahl')));
        $name   = Bilder::name((string) $this->request->getPost('dateiname') ?: mb_substr($prompt, 0, 40));
        $id     = $this->laufAnlegen($prompt, ['aktion' => 'erzeugen', 'format' => $format, 'anzahl' => $anzahl, 'dateiname' => $name]);

        return redirect()->to(\App\Libraries\Hostweiche::url('/ki?lauf=' . $id));
    }

    public function bearbeiten(): ResponseInterface
    {
        if ($r = $this->kiErlaubt()) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '' || ! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad) || Dateien::endung($pfad) === 'svg') {
            return $this->zu('/bilder', 'Kein bearbeitbares Bild.', 'fehler');
        }
        $anweisung = trim((string) $this->request->getPost('anweisung'));
        if (mb_strlen($anweisung) < 3) {
            return $this->zurueck('Bitte eine Anweisung eingeben.', 'fehler', $pfad);
        }
        $maske = null;
        $m = (string) $this->request->getPost('maske');
        if (str_starts_with($m, 'data:image/png;base64,')) {
            $maske = substr($m, 22);
        }
        $id = $this->laufAnlegen($anweisung, ['aktion' => 'bearbeiten', 'pfad' => $pfad, 'ersetzen' => (string) $this->request->getPost('ersetzen') === '1', 'maske' => $maske]);

        return redirect()->to(\App\Libraries\Hostweiche::url('/ki?lauf=' . $id));
    }

    /** Ohne KI: skalieren / Format wandeln */
    public function ableiten(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt()) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '' || ! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad) || Dateien::endung($pfad) === 'svg') {
            return $this->zu('/bilder', 'Kein Bild.', 'fehler');
        }
        $breite = max(0, min(4096, (int) $this->request->getPost('breite')));
        $endung = in_array((string) $this->request->getPost('endung'), ['webp', 'jpg', 'png'], true) ? (string) $this->request->getPost('endung') : 'webp';
        $basis  = preg_replace('/\.[a-z0-9]+$/i', '', $pfad);
        $ziel   = $basis . ($breite > 0 ? '-' . $breite : '') . '.' . $endung;
        if ($ziel === $pfad) {
            return $this->zurueck('Ziel wäre dieselbe Datei.', 'fehler', $pfad);
        }
        try {
            $erg = (new Bilder($this->arbeit, $this->webseite))->ableiten($pfad, $ziel, $breite);
        } catch (RuntimeException | \ImagickException $e) {
            return $this->zurueck('Ableitung fehlgeschlagen: ' . $e->getMessage(), 'fehler', $pfad);
        }
        $this->festhalten('bild_abgeleitet', $ziel . ' aus ' . $pfad, ['pfad' => $ziel, 'quelle' => $pfad, 'breite' => $erg['breite'], 'hoehe' => $erg['hoehe']]);

        return $this->zurueck($ziel . ' angelegt (' . $erg['breite'] . '×' . $erg['hoehe'] . ').', 'ok', $ziel);
    }

    public function stilprofil(): ResponseInterface
    {
        if (! $this->darf('bearbeiten') || ! $this->haeltSperre()) {
            return $this->zu('/bilder', 'Dafür brauchst du das Recht „bearbeiten“ und die Bearbeitung.', 'fehler');
        }
        $stil = trim(str_replace("\r\n", "\n", (string) $this->request->getPost('stilprofil')));
        if (mb_strlen($stil) > 2000) {
            return $this->zu('/bilder', 'Stilprofil höchstens 2.000 Zeichen.', 'fehler');
        }
        (new WebseiteModel())->update($this->webseite['id'], ['stilprofil' => $stil === '' ? null : $stil]);
        Protokoll::schreiben((int) $this->webseite['id'], 'stilprofil', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], ['laenge' => mb_strlen($stil)]);

        return $this->zu('/bilder', 'Stilprofil gespeichert.', 'ok');
    }

    private function laufAnlegen(string $prompt, array $parameter): string
    {
        $erlaubt = (array) json_decode((string) $this->sitzung['ki_modelle'], true) ?: ['standard'];
        $stufe = (string) $this->request->getPost('stufe');
        if (! in_array($stufe, $erlaubt, true)) {
            $stufe = $erlaubt[0];
        }
        $id = 'b_' . bin2hex(random_bytes(10));
        db_connect()->table('ki_laeufe')->insert([
            'id' => $id, 'webseite_id' => $this->webseite['id'], 'art' => 'bild', 'status' => 'wartet', 'stufe' => $stufe, 'prompt' => $prompt,
            'parameter' => json_encode($parameter + ['sitzung_id' => $this->sitzung['id']], JSON_UNESCAPED_UNICODE), 'akteur_typ' => 'sitzung', 'akteur_id' => $this->sitzung['benutzer_id'], 'akteur_name' => $this->sitzung['benutzer_name'],
            'created_at' => Time::now()->toDateTimeString(),
        ]);

        return $id;
    }

    private function kiErlaubt(): ?ResponseInterface
    {
        if (! $this->darf('ki')) {
            return $this->zu('/bilder', 'Dafür fehlt das Recht „ki“.', 'fehler');
        }
        if (! $this->haeltSperre()) {
            return $this->zu('/bilder', 'Du hältst die Bearbeitung nicht. Erst „Bearbeitung übernehmen“.', 'fehler');
        }
        if ($this->arbeit->kiLaufAktiv()) {
            return $this->zu('/bilder', 'Es läuft schon ein KI-Lauf.', 'fehler');
        }
        $stand = Kosten::limitStand($this->webseite);
        if ($stand['erschoepft']) {
            return $this->zu('/bilder', 'Monatslimit erschöpft: ' . Kosten::euro($stand['verbraucht']) . ' von ' . Kosten::euro((float) $stand['limit']) . '. Rücksetzung am Monatsersten.', 'fehler');
        }

        return null;
    }

    private function zu(string $pfad, string $meldung, string $art): ResponseInterface
    {
        return redirect()->to(\App\Libraries\Hostweiche::url($pfad))->with('meldung', $meldung)->with('meldung_art', $art);
    }

    private function sammeln(array $knoten, array &$liste): void
    {
        foreach ($knoten as $k) {
            if ($k['typ'] === 'ordner') {
                $this->sammeln($k['kinder'], $liste);
            } elseif (Dateien::istBild($k['pfad'])) {
                $liste[] = $k;
            }
        }
    }
}
