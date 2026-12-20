<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Dateien;
use App\Libraries\Vergleich;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Versionsvergleich für den Editor (Editor-Modernisierung Phase 4, 20.12.2026, §28–§30). Nur Daten dieser
 * Webseite: Schnappschüsse werden über webseite_id geprüft, Blobs nur ausgeliefert, wenn der Hash im Manifest
 * eines eigenen Schnappschusses steht. Alles lesend; auch im Lesemodus erlaubt. Keine KI-Kosten.
 */
class VergleichAktionen extends EditorBasis
{
    /** Übersicht zweier Projektstände: von/bis je „s:<id>“ oder „arbeit“ */
    public function uebersicht(): ResponseInterface
    {
        [$von, $fVon] = $this->stand((string) $this->request->getGet('von'));
        [$bis, $fBis] = $this->stand((string) $this->request->getGet('bis'));
        if ($fVon !== null || $fBis !== null) {
            return $this->json(false, ['meldung' => $fVon ?? $fBis], 404);
        }
        $v = new Vergleich($this->arbeit, $this->dateien);

        return $this->json(true, ['von' => $von['info'], 'bis' => $bis['info']] + $v->uebersicht($von['manifest'], $bis['manifest'], $von['lesen'], $bis['lesen']));
    }

    /** Änderungsübersicht eines KI-Auftrags aus den zugeordneten Schnappschüssen vorher/nachher */
    public function lauf(string $id): ResponseInterface
    {
        $db = db_connect();
        $l  = $db->table('ki_laeufe')->select('id, status, schnappschuss_vorher, schnappschuss_nachher, parameter')->where('id', $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($l === null) {
            return $this->json(false, ['meldung' => 'Auftrag nicht gefunden.'], 404);
        }
        $p = (array) json_decode((string) ($l['parameter'] ?? '{}'), true);
        if ($l['status'] !== 'fertig' || ($p['modus'] ?? 'bearbeiten') === 'fragen' || empty($l['schnappschuss_nachher'])) {
            return $this->json(true, ['eindeutig' => false, 'grund' => 'Zu diesem Auftrag gibt es keinen resultierenden Versionsstand.']);
        }
        $nachherId = (int) $l['schnappschuss_nachher'];
        $vorherId  = (int) ($l['schnappschuss_vorher'] ?? 0);
        // Der Stand „vorher“ ist der letzte Schnappschuss vor dem Start; liegen dazwischen fremde Schnappschüsse,
        // ist die Zuordnung nicht eindeutig → keine (möglicherweise falschen) Angaben
        $dazwischen = $db->table('schnappschuesse')->where('webseite_id', $this->webseite['id'])->where('id >', $vorherId)->where('id <', $nachherId)->countAllResults();
        if ($vorherId === 0 || $dazwischen > 0) {
            return $this->json(true, ['eindeutig' => false, 'grund' => $vorherId === 0 ? 'Kein Versionsstand vor dem Auftrag bekannt.' : 'Zwischen Start und Ende des Auftrags wurden weitere Versionsstände angelegt; die Änderungen lassen sich nicht eindeutig zuordnen.']);
        }
        [$von, $fVon] = $this->stand('s:' . $vorherId);
        [$bis, $fBis] = $this->stand('s:' . $nachherId);
        if ($fVon !== null || $fBis !== null) {
            return $this->json(false, ['meldung' => $fVon ?? $fBis], 404);
        }
        $v = new Vergleich($this->arbeit, $this->dateien);

        return $this->json(true, ['eindeutig' => true, 'von' => $von['info'], 'bis' => $bis['info']] + $v->uebersicht($von['manifest'], $bis['manifest']));
    }

    /** Eine Datei in zwei Ständen (Text als Inhalt, Bild/Binär als Metadaten + URL) */
    public function datei(): ResponseInterface
    {
        $pfad = $this->pfad('pfad', false);
        if ($pfad === null || $pfad === '') {
            return $this->json(false, ['meldung' => 'Ungültiger Pfad.'], 400);
        }
        $seiten = [];
        foreach (['von', 'bis'] as $k) {
            [$s, $f] = $this->stand((string) $this->request->getGet($k));
            if ($f !== null) {
                return $this->json(false, ['meldung' => $f], 404);
            }
            $e = $s['manifest'][$pfad] ?? null;
            $seite = ['info' => $s['info'], 'vorhanden' => $e !== null, 'bytes' => $e['bytes'] ?? null, 'sha256' => $e['sha256'] ?? null, 'art' => 'binaer', 'inhalt' => null, 'url' => null];
            if ($e !== null) {
                if (Dateien::istBild($pfad) && Dateien::endung($pfad) !== 'svg') {
                    $seite['art'] = 'bild';
                    $seite['url'] = $s['url']($pfad, $e);
                } elseif (Dateien::istTextEndung($pfad) && $e['bytes'] <= Dateien::MAX_TEXT_BYTES) {
                    $inhalt = $s['lesen']($pfad, $e);
                    if ($inhalt !== null && mb_check_encoding($inhalt, 'UTF-8')) {
                        $seite['art']    = 'text';
                        $seite['inhalt'] = $inhalt;
                    }
                }
                if ($seite['art'] === 'binaer') {
                    $seite['url'] = $s['url']($pfad, $e);
                }
            }
            $seiten[$k] = $seite;
        }

        return $this->json(true, ['pfad' => $pfad] + $seiten);
    }

    /** Blob eines eigenen Schnappschusses ausliefern (Bilder/Binärdateien im Vergleich) */
    public function blob(): ResponseInterface
    {
        $sha = (string) $this->request->getGet('sha');
        $sid = (int) $this->request->getGet('s');
        $pfad = $this->pfad('pfad', false) ?? '';
        $manifest = $this->arbeit->manifest($this->eigenerSchnappschuss($sid) ?? 0);
        if ($pfad === '' || ($manifest[$pfad]['sha256'] ?? '') !== $sha) {
            return $this->response->setStatusCode(404)->setBody('');
        }
        $p = Vergleich::blobPfad($sha);
        if ($p === null) {
            return $this->response->setStatusCode(404)->setBody('');
        }
        $download = $this->request->getGet('download') === '1';

        return $this->response->setHeader('Cache-Control', 'private, max-age=86400')->setHeader('Content-Type', Dateien::mime($pfad))
            ->setHeader('Content-Disposition', ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode(basename($pfad)) . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')->setBody((string) file_get_contents($p));
    }

    private function eigenerSchnappschuss(int $id): ?int
    {
        if ($id <= 0) {
            return null;
        }
        $z = db_connect()->table('schnappschuesse')->select('id')->where('id', $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();

        return $z === null ? null : (int) $z['id'];
    }

    /**
     * Stand auflösen: „arbeit“ (aktueller Arbeitsstand) oder „s:<id>“ (eigener Schnappschuss).
     * @return array{0: ?array{manifest: array, info: array, lesen: callable, url: callable}, 1: ?string}
     */
    private function stand(string $kennung): array
    {
        if ($kennung === 'arbeit') {
            $v = new Vergleich($this->arbeit, $this->dateien);

            return [[
                'manifest' => $v->arbeitsManifest(),
                'info'     => ['art' => 'arbeit', 'bezeichnung' => 'Arbeitsstand (gespeichert)', 'zeit' => null, 'id' => null, 'kennung' => null],
                'lesen'    => fn (string $pfad, array $e): ?string => $this->dateien->existiert($pfad) ? $this->dateien->lesen($pfad) : null,
                'url'      => fn (string $pfad, array $e): string => '/datei/laden?pfad=' . rawurlencode($pfad) . '&v=' . substr($e['sha256'], 0, 8),
            ], null];
        }
        if (! preg_match('/^s:(\d{1,12})$/', $kennung, $m)) {
            return [null, 'Ungültige Versionsangabe.'];
        }
        $z = db_connect()->table('schnappschuesse')->select('id, kennung, zeit, akteur_name, akteur_typ, aktion, bemerkung, manifest')->where('id', (int) $m[1])->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($z === null) {
            return [null, 'Versionsstand nicht gefunden.'];
        }
        $id = (int) $z['id'];

        return [[
            'manifest' => (array) json_decode((string) $z['manifest'], true),
            'info'     => ['art' => 'schnappschuss', 'id' => $id, 'kennung' => $z['kennung'], 'zeit' => $z['zeit'], 'akteur' => $z['akteur_name'], 'bezeichnung' => ($z['bemerkung'] ?: $z['aktion']) ?: 'Versionsstand'],
            'lesen'    => fn (string $pfad, array $e): ?string => Vergleich::blob($e['sha256']),
            'url'      => fn (string $pfad, array $e): string => '/vergleich/blob?s=' . $id . '&pfad=' . rawurlencode($pfad) . '&sha=' . $e['sha256'],
        ], null];
    }
}
