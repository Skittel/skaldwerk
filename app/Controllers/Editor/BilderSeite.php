<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Bild\Bilder;
use App\Libraries\Bild\Galerie;
use App\Libraries\Dateien;
use App\Libraries\Hostweiche;
use App\Libraries\Ki\Kosten;
use App\Libraries\Protokoll;
use App\Models\SitzungModel;
use App\Models\WebseiteModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use RuntimeException;

/**
 * Bilderverwaltung (Stefan, 20.12.2026, Auftrag „Neugestaltung der Bilderverwaltung“): Galerie, Erzeugen,
 * Bearbeiten, Ableiten, Hochladen, Umbenennen/Duplizieren/Löschen, Entwürfe übernehmen. Antworten als JSON,
 * wenn per fetch gerufen (X-Requested-With), sonst Weiterleitung mit Meldung. Kosten und Rechte wie bisher.
 */
class BilderSeite extends Editor
{
    private const MAX_UPLOAD = 20;

    public function index(): string
    {
        $galerie = new Galerie($this->dateien, (int) $this->webseite['id']);
        $gewaehlt = Dateien::normalisieren((string) $this->request->getGet('bild'));
        $info = $gewaehlt !== null && $gewaehlt !== '' ? $galerie->info($gewaehlt) : null;
        $kosten = [];
        $anbieter = Bilder::anbieter('standard');
        foreach (Bilder::FORMATE as $k => [$b, $h]) {
            $kosten[$k] = Kosten::vkCent($anbieter->ekCent($b, $h), (float) $this->webseite['faktor']);
        }

        return view('editor/bilder', $this->ansicht() + [
            'bilder'     => $galerie->liste(),
            'info'       => $info,
            'formate'    => Bilder::FORMATE,
            'formatTexte' => Bilder::FORMAT_TEXTE,
            'stile'      => Bilder::STILE,
            'stufen'     => $this->stufen(),
            'limit'      => Kosten::limitStand($this->webseite),
            'kostenCent' => $kosten,
            'stilVorlage' => trim((string) ($this->webseite['stilprofil'] ?? '')),
            'stand'      => Ki::standDaten($this->webseite),
            'vorgabe'    => mb_substr(trim((string) $this->request->getGet('prompt')), 0, 4000),
            'aktiverLauf' => db_connect()->table('ki_laeufe')->select('id')->where('webseite_id', $this->webseite['id'])->where('art', 'bild')->whereIn('status', ['wartet', 'laeuft'])->orderBy('created_at', 'DESC')->get()->getRow()->id ?? null,
            'lauf'       => (string) $this->request->getGet('lauf'),
        ]);
    }

    /** Alle Bilder als JSON (Galerie, Auswahldialog im KI-Assistenten) */
    public function liste(): ResponseInterface
    {
        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['bilder' => (new Galerie($this->dateien, (int) $this->webseite['id']))->liste()]);
    }

    /** Ein Bild mit Begleitdaten und Verwendung */
    public function info(): ResponseInterface
    {
        $pfad = $this->pfad('pfad', false);
        $info = $pfad !== null && $pfad !== '' ? (new Galerie($this->dateien, (int) $this->webseite['id']))->info($pfad) : null;
        if ($info === null) {
            return $this->response->setStatusCode(404)->setJSON(['fehler' => 'Kein Bild.']);
        }
        // geschätzte Kosten einer KI-Bearbeitung dieses Bildes (tatsächliche Kalkulation des Anbieters)
        $info['kosten_cent'] = $info['breite'] && $info['hoehe'] && $info['format'] !== 'SVG' ? Kosten::vkCent(Bilder::anbieter('standard')->ekCent((int) $info['breite'], (int) $info['hoehe']), (float) $this->webseite['faktor']) : null;
        $info['kosten'] = $info['kosten_cent'] === null ? null : Kosten::euro($info['kosten_cent']);

        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON($info);
    }

    public function erzeugen(): ResponseInterface
    {
        if ($r = $this->kiErlaubt()) {
            return $r;
        }
        $prompt = trim(str_replace("\r\n", "\n", (string) $this->request->getPost('prompt')));
        if (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 4000) {
            return $this->antwort(false, 'Bitte eine Bildbeschreibung mit 3 bis 4.000 Zeichen eingeben.');
        }
        $format = (string) $this->request->getPost('format');
        if (! isset(Bilder::FORMATE[$format])) {
            $format = 'quer';
        }
        $stil = (string) $this->request->getPost('stil');
        if (! isset(Bilder::STILE[$stil])) {
            $stil = 'auto';
        }
        $vorgabe = mb_substr(trim(str_replace("\r\n", "\n", (string) $this->request->getPost('stilvorgabe'))), 0, 2000);
        $anzahl  = max(1, min(4, (int) $this->request->getPost('anzahl')));
        $rohname = trim((string) $this->request->getPost('dateiname'));
        $name    = $rohname === '' ? 'bild-' . date('Ymd-His') : Bilder::name($rohname);
        $ziel    = $anzahl === 1 ? 'bilder/' . $name . '.webp' : null;
        $ueberschreiben = (string) $this->request->getPost('ueberschreiben') === '1';
        if ($ziel !== null && $rohname !== '' && ! $ueberschreiben && file_exists($this->dateien->voll($ziel))) {
            $frei = (new Bilder($this->arbeit, $this->webseite))->freierPfad($ziel);

            return $this->antwort(false, 'Die Datei /' . $ziel . ' gibt es schon.', ['kollision' => $ziel, 'vorschlag' => preg_replace('/^bilder\/(.+)\.webp$/', '$1', $frei)], 409);
        }
        $id = $this->laufAnlegen($prompt, ['aktion' => 'erzeugen', 'format' => $format, 'anzahl' => $anzahl, 'dateiname' => $name, 'stil' => $stil, 'stilvorgabe' => $vorgabe, 'ueberschreiben' => $ueberschreiben && $rohname !== '', 'quelle' => 'bilder']);

        return $this->antwort(true, null, ['lauf' => $id]);
    }

    public function bearbeiten(): ResponseInterface
    {
        if ($r = $this->kiErlaubt()) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '' || ! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad) || Dateien::endung($pfad) === 'svg') {
            return $this->antwort(false, 'Dieses Bild lässt sich nicht mit KI bearbeiten (SVG-Dateien sind ausgenommen).');
        }
        $anweisung = trim(str_replace("\r\n", "\n", (string) $this->request->getPost('anweisung')));
        if (mb_strlen($anweisung) < 3 || mb_strlen($anweisung) > 4000) {
            return $this->antwort(false, 'Bitte eine Anweisung mit 3 bis 4.000 Zeichen eingeben.');
        }
        $maske = null;
        $m = (string) $this->request->getPost('maske');
        if (str_starts_with($m, 'data:image/png;base64,')) {
            $maske = substr($m, 22);
        }
        $id = $this->laufAnlegen($anweisung, ['aktion' => 'bearbeiten', 'pfad' => $pfad, 'ersetzen' => (string) $this->request->getPost('ersetzen') === '1', 'maske' => $maske, 'quelle' => 'bilder']);

        return $this->antwort(true, null, ['lauf' => $id]);
    }

    /** Ohne KI: skalieren / Format wandeln */
    public function ableiten(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubtJson()) {
            return $r;
        }
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '' || ! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad) || Dateien::endung($pfad) === 'svg') {
            return $this->antwort(false, 'Kein Bild (SVG-Dateien lassen sich hier nicht umrechnen).');
        }
        $breite = max(0, min(4096, (int) $this->request->getPost('breite')));
        $endung = in_array((string) $this->request->getPost('endung'), ['webp', 'jpg', 'png'], true) ? (string) $this->request->getPost('endung') : 'webp';
        $basis  = preg_replace('/\.[a-z0-9]+$/i', '', $pfad);
        $ziel   = $basis . ($breite > 0 ? '-' . $breite : '') . '.' . $endung;
        if ($ziel === $pfad) {
            return $this->antwort(false, 'Ziel wäre dieselbe Datei – bitte eine andere Breite oder ein anderes Format wählen.');
        }
        $bilder = new Bilder($this->arbeit, $this->webseite);
        if ((string) $this->request->getPost('ueberschreiben') !== '1') {
            $ziel = $bilder->freierPfad($ziel);
        }
        try {
            $erg = $bilder->ableiten($pfad, $ziel, $breite);
        } catch (RuntimeException | \ImagickException $e) {
            return $this->antwort(false, 'Umrechnung fehlgeschlagen: ' . $e->getMessage());
        }
        $this->festhalten('bild_abgeleitet', $ziel . ' aus ' . $pfad, ['pfad' => $ziel, 'quelle' => $pfad, 'breite' => $erg['breite'], 'hoehe' => $erg['hoehe']]);

        return $this->antwort(true, '/' . $ziel . ' angelegt (' . $erg['breite'] . ' × ' . $erg['hoehe'] . ').', ['pfad' => $ziel]);
    }

    /** Bilder hochladen (Mehrfach, Drag-and-drop, Zwischenablage) – Ziel immer der Ordner bilder/ oder ein Unterordner */
    public function hochladen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubtJson('hochladen')) {
            return $r;
        }
        $ordner = $this->pfad('ordner') ?? 'bilder';
        if ($ordner === '' || $ordner === null) {
            $ordner = 'bilder';
        }
        $ersetzen = (string) $this->request->getPost('ueberschreiben') === '1';
        $zielpfad = $this->pfad('zielpfad'); // „Ersetzen“ eines bestimmten Bildes
        $dateien  = array_slice($this->request->getFileMultiple('dateien') ?? [], 0, self::MAX_UPLOAD);
        $ok = $fehler = $kollision = [];
        $gesamt = 0;
        foreach ($dateien as $d) {
            $clientName = (string) $d->getClientName();
            if (! $d->isValid()) {
                $fehler[] = ['datei' => $clientName, 'grund' => $d->getErrorString()];
                continue;
            }
            if ($d->getSize() > Bilder::MAX_BYTES) {
                $fehler[] = ['datei' => $clientName, 'grund' => 'größer als 20 MB'];
                continue;
            }
            $name = Dateien::normalisieren($clientName);
            if ($name === null || $name === '' || str_contains($name, '/') || ! Dateien::erlaubt($name) || ! Dateien::istBild($name)) {
                $fehler[] = ['datei' => $clientName, 'grund' => 'kein unterstütztes Bildformat oder unzulässiger Name'];
                continue;
            }
            if (Dateien::endung($name) === 'svg') {
                $inhalt = (string) file_get_contents($d->getTempName());
                if (preg_match('/<script|on[a-z]+\s*=|javascript:|<foreignObject/i', $inhalt)) {
                    $fehler[] = ['datei' => $clientName, 'grund' => 'SVG mit Skript oder aktiven Inhalten wird nicht übernommen'];
                    continue;
                }
            } elseif (@getimagesize($d->getTempName()) === false) {
                $fehler[] = ['datei' => $clientName, 'grund' => 'Datei ist kein gültiges Bild'];
                continue;
            }
            $rel = $zielpfad !== null && $zielpfad !== '' && count($dateien) === 1 ? $zielpfad : $ordner . '/' . $name;
            if (file_exists($this->dateien->voll($rel)) && ! $ersetzen) {
                $kollision[] = $rel;
                continue;
            }
            try {
                is_dir(dirname($this->dateien->voll($rel))) || mkdir(dirname($this->dateien->voll($rel)), 0750, true);
                $d->move(dirname($this->dateien->voll($rel)), basename($rel), true);
                if ($ersetzen && $zielpfad !== null && Dateien::endung($rel) !== 'svg') { // alte Begleitdaten passen nicht mehr zum neuen Bild
                    $json = $this->dateien->voll(Galerie::begleitPfad($rel));
                    is_file($json) && unlink($json);
                }
                $ok[] = $rel;
                $gesamt += (int) filesize($this->dateien->voll($rel));
            } catch (\Throwable $e) {
                $fehler[] = ['datei' => $clientName, 'grund' => $e->getMessage()];
            }
        }
        if ($ok !== []) {
            $this->arbeit->schnappschuss($this->akteur(), 'hochgeladen', count($ok) . ' Bild(er) hochgeladen');
            Protokoll::schreiben((int) $this->webseite['id'], 'hochgeladen', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], ['pfade' => $ok, 'bytes' => $gesamt, 'sitzung_id' => $this->sitzung['id'], 'quelle' => 'bilder']);
            (new \App\Libraries\Sperre())->beruehren((int) $this->webseite['id'], 'sitzung', $this->sitzung['id']);
        }
        $m = count($ok) . ' Bild(er) hochgeladen.' . ($kollision !== [] ? ' Schon vorhanden: ' . implode(', ', array_map(static fn ($k) => '/' . $k, $kollision)) : '') . ($fehler !== [] ? ' Abgelehnt: ' . implode('; ', array_map(static fn ($f) => $f['datei'] . ' (' . $f['grund'] . ')', $fehler)) : '');

        return $this->antwort($fehler === [] && $kollision === [], $m, ['ok' => $ok, 'fehler' => $fehler, 'kollision' => $kollision], $kollision !== [] && $ok === [] && $fehler === [] ? 409 : 200);
    }

    /** Dreipunkt-Aktionen: umbenennen, duplizieren, loeschen, uebernehmen (Entwurf → bilder/) */
    public function aktion(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubtJson()) {
            return $r;
        }
        $art  = (string) $this->request->getPost('art');
        $pfad = $this->pfad('pfad');
        if ($pfad === null || $pfad === '' || ! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad)) {
            return $this->antwort(false, 'Kein Bild.');
        }
        $json = Galerie::begleitPfad($pfad);
        $hatJson = is_file($this->dateien->voll($json));
        $bilder = new Bilder($this->arbeit, $this->webseite);
        try {
            switch ($art) {
                case 'umbenennen':
                    $neu = trim((string) $this->request->getPost('name'));
                    $neu = Dateien::normalisieren($neu);
                    if ($neu === null || $neu === '' || str_contains($neu, '/')) {
                        return $this->antwort(false, 'Bitte einen gültigen Dateinamen ohne Ordner eingeben.');
                    }
                    if (Dateien::endung($neu) === '') {
                        $neu .= '.' . Dateien::endung($pfad);
                    }
                    if (Dateien::endung($neu) !== Dateien::endung($pfad)) {
                        return $this->antwort(false, 'Die Dateiendung muss .' . Dateien::endung($pfad) . ' bleiben (Umwandeln unter „Größe und Format“).');
                    }
                    $ziel = (dirname($pfad) === '.' ? '' : dirname($pfad) . '/') . $neu;
                    if ($ziel === $pfad) {
                        return $this->antwort(true, 'Name unverändert.', ['pfad' => $pfad]);
                    }
                    if (file_exists($this->dateien->voll($ziel))) {
                        return $this->antwort(false, 'Eine Datei /' . $ziel . ' gibt es schon.', ['kollision' => $ziel], 409);
                    }
                    $this->dateien->umbenennen($pfad, $ziel);
                    $hatJson && $this->dateien->umbenennen($json, Galerie::begleitPfad($ziel));
                    $this->festhalten('umbenannt', $pfad . ' → ' . $ziel, ['pfad' => $pfad, 'nach' => $ziel]);

                    return $this->antwort(true, 'Umbenannt in /' . $ziel . '. Verweise in Seiten werden nicht automatisch angepasst.', ['pfad' => $ziel]);
                case 'duplizieren':
                    $ziel = $bilder->freierPfad(preg_replace('/\.[a-z0-9]+$/i', '', $pfad) . '-kopie.' . Dateien::endung($pfad));
                    $this->dateien->schreiben($ziel, $this->dateien->lesen($pfad));
                    if ($hatJson) {
                        $b = $this->arbeit ? (array) json_decode($this->dateien->lesen($json), true) : [];
                        $b['quelle_kopie'] = $pfad;
                        $this->dateien->schreiben(Galerie::begleitPfad($ziel), json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
                    }
                    $this->festhalten('datei_angelegt', $ziel . ' als Kopie von ' . $pfad, ['pfad' => $ziel, 'quelle' => $pfad]);

                    return $this->antwort(true, 'Kopie /' . $ziel . ' angelegt.', ['pfad' => $ziel]);
                case 'loeschen':
                    $this->dateien->loeschen($pfad);
                    $hatJson && $this->dateien->loeschen($json);
                    $this->festhalten('datei_geloescht', $pfad . ' gelöscht', ['pfad' => $pfad, 'anzahl' => 1]);

                    return $this->antwort(true, '/' . $pfad . ' gelöscht. Über den Verlauf lässt es sich wiederherstellen.');
                case 'uebernehmen': // Entwurf → bilder/<name ohne -n>.webp, nie überschreiben
                    if (! str_starts_with($pfad, Galerie::ENTWURF_ORDNER)) {
                        return $this->antwort(false, 'Nur Entwürfe lassen sich übernehmen.');
                    }
                    $ziel = $bilder->freierPfad('bilder/' . preg_replace('/-\d+(\.[a-z0-9]+)$/i', '$1', basename($pfad)));
                    $this->dateien->umbenennen($pfad, $ziel);
                    $hatJson && $this->dateien->umbenennen($json, Galerie::begleitPfad($ziel));
                    $this->festhalten('umbenannt', $pfad . ' → ' . $ziel, ['pfad' => $pfad, 'nach' => $ziel, 'entwurf' => true]);

                    return $this->antwort(true, 'Übernommen als /' . $ziel . '.', ['pfad' => $ziel]);
                default:
                    return $this->antwort(false, 'Unbekannte Aktion.');
            }
        } catch (RuntimeException $e) {
            return $this->antwort(false, $e->getMessage());
        }
    }

    /** Stilprofil der Webseite (weiter für die API und Textläufe; in der Oberfläche nur noch als Vorlage) */
    public function stilprofil(): ResponseInterface
    {
        if (! $this->darf('bearbeiten') || ! $this->haeltSperre()) {
            return $this->antwort(false, 'Dafür brauchst du das Recht „bearbeiten“ und die Bearbeitung.');
        }
        $stil = trim(str_replace("\r\n", "\n", (string) $this->request->getPost('stilprofil')));
        if (mb_strlen($stil) > 2000) {
            return $this->antwort(false, 'Stilprofil höchstens 2.000 Zeichen.');
        }
        (new WebseiteModel())->update($this->webseite['id'], ['stilprofil' => $stil === '' ? null : $stil]);
        Protokoll::schreiben((int) $this->webseite['id'], 'stilprofil', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], ['laenge' => mb_strlen($stil)]);

        return $this->antwort(true, 'Stilprofil gespeichert.');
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

    private function stufen(): array
    {
        return array_values(array_intersect(SitzungModel::STUFEN, (array) json_decode((string) $this->sitzung['ki_modelle'], true) ?: ['standard']));
    }

    private function kiErlaubt(): ?ResponseInterface
    {
        if (! $this->darf('ki')) {
            return $this->antwort(false, 'Dafür fehlt das Recht „ki“.', [], 403);
        }
        if (! $this->haeltSperre()) {
            return $this->antwort(false, 'Du hältst die Bearbeitung nicht. Erst „Bearbeitung übernehmen“.', [], 423);
        }
        if ($this->arbeit->kiLaufAktiv()) {
            return $this->antwort(false, 'Es läuft schon ein KI-Auftrag. Bitte warten, bis er abgeschlossen ist.', [], 423);
        }
        $stand = Kosten::limitStand($this->webseite);
        if ($stand['erschoepft']) {
            return $this->antwort(false, 'Monatslimit erschöpft: ' . Kosten::euro($stand['verbraucht']) . ' von ' . Kosten::euro((float) $stand['limit']) . '. Rücksetzung am Monatsersten.', [], 402);
        }

        return null;
    }

    private function schreibenErlaubtJson(string $recht = 'bearbeiten'): ?ResponseInterface
    {
        if (! $this->darf($recht)) {
            return $this->antwort(false, 'Dafür fehlt das Recht „' . $recht . '“.', [], 403);
        }
        if (! $this->haeltSperre()) {
            return $this->antwort(false, 'Du hältst die Bearbeitung nicht. Erst „Bearbeitung übernehmen“.', [], 423);
        }
        if ($this->arbeit->kiLaufAktiv()) {
            return $this->antwort(false, 'Ein KI-Auftrag läuft gerade; bitte abwarten.', [], 423);
        }

        return null;
    }

    /** JSON bei fetch, sonst Weiterleitung auf /bilder mit Meldung */
    private function antwort(bool $ok, ?string $meldung, array $extra = [], int $status = 200): ResponseInterface
    {
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode($ok ? 200 : ($status === 200 ? 422 : $status))->setHeader('Cache-Control', 'no-store')
                ->setJSON(['ok' => $ok, 'meldung' => $meldung, 'csrf' => [csrf_token() => csrf_hash()]] + $extra);
        }
        $ziel = Hostweiche::url('/bilder') . (isset($extra['lauf']) ? '?lauf=' . $extra['lauf'] : (isset($extra['pfad']) ? '?bild=' . rawurlencode((string) $extra['pfad']) : ''));
        $r = redirect()->to($ziel);

        return $meldung === null ? $r : $r->with('meldung', $meldung)->with('meldung_art', $ok ? 'ok' : 'fehler');
    }
}
