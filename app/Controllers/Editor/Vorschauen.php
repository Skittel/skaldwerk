<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Hostweiche;
use App\Libraries\Kundenvorschau;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Kundenvorschau-Links im Editor (Recht vorschau_kunde; UI-Auftrag Phase 5, §37–§44): Karten statt Tabelle,
 * Bezeichnung, Gültigkeit anpassen, deaktivieren/erneut aktivieren, dauerhaft widerrufen, QR-Code lokal.
 */
class Vorschauen extends Editor
{
    public function index(): string
    {
        $liste = array_map(fn (array $v) => Kundenvorschau::darstellen($v, $this->webseite), Kundenvorschau::liste((int) $this->webseite['id']));
        $neueId = (int) session()->getFlashdata('neue_vorschau');
        $neue = null;
        foreach ($liste as $v) {
            if ($v['id'] === $neueId) {
                $neue = $v;
            }
        }

        return view('editor/vorschauen', $this->ansicht() + [
            'aktive'      => array_values(array_filter($liste, static fn ($v) => $v['gueltig'])),
            'inaktive'    => array_values(array_filter($liste, static fn ($v) => in_array($v['status'], ['abgelaufen', 'deaktiviert'], true))),
            'widerrufene' => array_values(array_filter($liste, static fn ($v) => $v['status'] === 'widerrufen')),
            'neue'        => $neue,
            'dauern'      => Kundenvorschau::DAUERN,
            'darf'        => $this->darf('vorschau_kunde'),
        ]);
    }

    public function anlegen(): ResponseInterface
    {
        if (! $this->darf('vorschau_kunde')) {
            return $this->zu('Dafür fehlt das Recht „vorschau_kunde“.', 'fehler');
        }
        $v = Kundenvorschau::anlegen($this->webseite, (int) $this->request->getPost('tage'), trim((string) ($this->request->getPost('bezeichnung') ?? $this->request->getPost('kommentar') ?? '')), (string) $this->sitzung['benutzer_name'], $this->sitzung['id'], $this->logAkteur());

        return redirect()->to(Hostweiche::url('/vorschauen'))->with('neue_vorschau', $v['id']);
    }

    /** Aktionen je Link: deaktivieren, aktivieren, verlaengern, umbenennen, widerrufen (§42) */
    public function aktion(): ResponseInterface
    {
        if (! $this->darf('vorschau_kunde')) {
            return $this->zu('Dafür fehlt das Recht „vorschau_kunde“.', 'fehler');
        }
        $v = $this->eigene((int) $this->request->getPost('id'));
        if ($v === null) {
            return $this->zu('Vorschaulink unbekannt.', 'fehler', 404);
        }
        $aktion = (string) $this->request->getPost('aktion');
        $status = Kundenvorschau::status($v);
        if ($status === 'widerrufen' && $aktion !== 'widerrufen') {
            return $this->zu('Dieser Vorschaulink ist dauerhaft widerrufen und kann nicht mehr geändert werden.', 'fehler');
        }
        $name = $v['kommentar'] !== null && $v['kommentar'] !== '' ? '„' . $v['kommentar'] . '“' : 'Der Vorschaulink';
        switch ($aktion) {
            case 'deaktivieren':
                if ($status === 'deaktiviert') {
                    return $this->zu($name . ' ist bereits deaktiviert.', 'ok');
                }
                Kundenvorschau::deaktivieren($v, $this->webseite, $this->logAkteur());

                return $this->zu($name . ' ist deaktiviert. Die Adresse bleibt und kann wieder aktiviert werden.', 'ok');
            case 'aktivieren':
            case 'verlaengern':
                $tage = (int) $this->request->getPost('tage');
                if (! isset(Kundenvorschau::DAUERN[$tage])) {
                    return $this->zu('Bitte eine Gültigkeitsdauer wählen.', 'fehler');
                }
                $neu = Kundenvorschau::aktivieren($v, $this->webseite, $tage, $this->logAkteur(), $aktion === 'verlaengern');

                return $this->zu($name . ($aktion === 'aktivieren' ? ' ist wieder aktiv' : ' ist jetzt gültig') . ' bis ' . \App\Libraries\Format::datum($neu['gueltig_bis'], true, $this->webseite['sprache'] ?? 'de') . '.', 'ok');
            case 'umbenennen':
                Kundenvorschau::umbenennen($v, $this->webseite, (string) $this->request->getPost('bezeichnung'), $this->logAkteur());

                return $this->zu('Bezeichnung gespeichert.', 'ok');
            case 'widerrufen':
                if ($status !== 'widerrufen') {
                    Kundenvorschau::widerrufen($v, $this->webseite, $this->logAkteur(), 'editor');
                }

                return $this->zu($name . ' ist dauerhaft widerrufen.', 'ok');
        }

        return $this->zu('Unbekannte Aktion.', 'fehler');
    }

    /** Frühere Route – bleibt für bestehende Formulare */
    public function widerrufen(): ResponseInterface
    {
        $this->request->setGlobal('post', ['aktion' => 'widerrufen'] + (array) $this->request->getPost());

        return $this->aktion();
    }

    /** QR-Code als PNG, lokal erzeugt (§41); g=2 für den Download in höherer Auflösung */
    public function qr(int $id): ResponseInterface
    {
        $v = $this->eigene($id);
        if ($v === null || Kundenvorschau::status($v) === 'widerrufen') {
            return $this->response->setStatusCode(404)->setBody('');
        }
        $gross = (string) $this->request->getGet('g') === '2';
        $png = (new QRCode(new QROptions(['outputInterface' => QRGdImagePNG::class, 'scale' => $gross ? 16 : 10, 'outputBase64' => false, 'eccLevel' => EccLevel::M, 'addQuietzone' => true, 'quietzoneSize' => 2])))->render(Kundenvorschau::url($v, $this->webseite));
        $datei = 'vorschau-' . $this->webseite['kennung'] . '-' . $id . '.png';

        return $this->response->setHeader('Content-Type', 'image/png')->setHeader('Cache-Control', 'private, max-age=3600')
            ->setHeader('Content-Disposition', ((string) $this->request->getGet('download') === '1' ? 'attachment' : 'inline') . '; filename="' . $datei . '"')
            ->setBody($png);
    }

    private function eigene(int $id): ?array
    {
        return $id <= 0 ? null : db_connect()->table('vorschauen')->where('id', $id)->where('webseite_id', $this->webseite['id'])->where('art', 'kunde')->get()->getRowArray();
    }

    private function logAkteur(): array
    {
        return ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']];
    }

    private function zu(string $meldung, string $art, int $status = 0): ResponseInterface
    {
        if ($this->ajax()) {
            return $this->json($art === 'ok', ['meldung' => $meldung], $status ?: ($art === 'ok' ? 200 : 400));
        }

        return redirect()->to(Hostweiche::url('/vorschauen'))->with('meldung', $meldung)->with('meldung_art', $art);
    }
}
