<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;
use RuntimeException;

/**
 * Der Arbeitsstand einer Webseite: ein Ordner unter ablage/webseiten/<id>/arbeit, dazu Schnappschüsse
 * als Manifest (Pfad → SHA-256, Bytes) in der Tabelle schnappschuesse; die Dateiinhalte liegen
 * inhaltsadressiert unter ablage/blobs/aa/bb/<sha256> (Vertrag 13.6).
 */
final class Arbeitsstand
{
    private string $wurzel;

    public function __construct(private array $webseite)
    {
        $this->wurzel = rtrim(config('Skaldwerk')->ablage, '/') . '/webseiten/' . (int) $webseite['id'];
    }

    public function pfad(): string
    {
        return $this->wurzel . '/arbeit';
    }

    /** @param array{typ: string, id: string, name: string} $akteur */
    public function anlegenStartstand(string $startstand, array $akteur): int
    {
        if (! is_dir($this->pfad()) && ! mkdir($this->pfad(), 0750, true)) {
            throw new RuntimeException('Arbeitsordner konnte nicht angelegt werden: ' . $this->pfad());
        }
        if ($startstand === 'coming-soon') {
            $vorlage = file_get_contents(APPPATH . 'Views/vorlagen/coming-soon.html');
            file_put_contents($this->pfad() . '/index.html', str_replace('{{name}}', htmlspecialchars((string) $this->webseite['name'], ENT_QUOTES), (string) $vorlage));
        }

        return $this->schnappschuss($akteur, 'angelegt', 'Startstand: ' . $startstand);
    }

    /**
     * Schnappschuss des Arbeitsordners: Blobs ablegen, Manifest speichern.
     *
     * @param array{typ: string, id: string, name: string} $akteur
     */
    public function schnappschuss(array $akteur, string $aktion, ?string $bemerkung = null): int
    {
        $db       = db_connect();
        $manifest = [];
        $bytes    = 0;
        $blobs    = rtrim(config('Skaldwerk')->ablage, '/') . '/blobs';
        $basis    = $this->pfad();
        if (is_dir($basis)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($basis, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $datei) {
                /** @var \SplFileInfo $datei */
                if (! $datei->isFile()) {
                    continue;
                }
                $rel  = str_replace('\\', '/', substr($datei->getPathname(), strlen($basis) + 1));
                $sha  = hash_file('sha256', $datei->getPathname());
                $ziel = $blobs . '/' . substr($sha, 0, 2) . '/' . substr($sha, 2, 2);
                if (! is_file($ziel . '/' . $sha)) {
                    is_dir($ziel) || mkdir($ziel, 0750, true);
                    copy($datei->getPathname(), $ziel . '/' . $sha);
                    $db->table('blobs')->ignore(true)->insert(['sha256' => $sha, 'bytes' => $datei->getSize(), 'created_at' => Time::now()->toDateTimeString()]);
                }
                $manifest[$rel] = ['sha256' => $sha, 'bytes' => $datei->getSize()];
                $bytes += $datei->getSize();
            }
        }
        ksort($manifest);
        $db->table('schnappschuesse')->insert([
            'webseite_id' => (int) $this->webseite['id'],
            'zeit'        => Time::now()->toDateTimeString(),
            'akteur_typ'  => $akteur['typ'],
            'akteur_id'   => $akteur['id'],
            'akteur_name' => $akteur['name'],
            'aktion'      => $aktion,
            'bemerkung'   => $bemerkung,
            'manifest'    => json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'dateien'     => count($manifest),
            'bytes'       => $bytes,
        ]);

        return (int) $db->insertID();
    }

    /** Kennzahlen für die API (Vertrag 3): aus dem letzten Schnappschuss und dem letzten Stand, ohne Dateizugriff. */
    public function kennzahlen(): array
    {
        $db     = db_connect();
        $letzte = $db->table('schnappschuesse')->select('id, zeit, dateien, bytes')->where('webseite_id', $this->webseite['id'])->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
        $stand  = $db->table('staende')->select('nummer, schnappschuss_id, erstellt_am')->where('webseite_id', $this->webseite['id'])->orderBy('nummer', 'DESC')->limit(1)->get()->getRowArray();
        $lauf   = $db->table('ki_laeufe')->where('webseite_id', $this->webseite['id'])->whereIn('status', ['wartet', 'laeuft'])->countAllResults() > 0;

        return [
            'dateien'               => $letzte === null ? 0 : (int) $letzte['dateien'],
            'bytes'                 => $letzte === null ? 0 : (int) $letzte['bytes'],
            'geaendert_am'          => $letzte === null ? null : Time::parse($letzte['zeit'])->format(DATE_ATOM),
            'letzter_stand'         => $stand === null ? null : (int) $stand['nummer'],
            'letzter_stand_am'      => $stand === null ? null : Time::parse($stand['erstellt_am'])->format(DATE_ATOM),
            'geaendert_seit_stand'  => $letzte !== null && ($stand === null || (int) $letzte['id'] > (int) $stand['schnappschuss_id']),
            'ki_lauf_aktiv'         => $lauf,
        ];
    }

    /** Alles zur Webseite entfernen (nach Frist oder mit ?sofort=1). Blobs bleiben für die spätere Bereinigung. */
    public function endgueltigLoeschen(): void
    {
        if (is_dir($this->wurzel)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->wurzel, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $e) {
                $e->isDir() ? rmdir($e->getPathname()) : unlink($e->getPathname());
            }
            rmdir($this->wurzel);
        }
        $db = db_connect();
        foreach (['schnappschuesse', 'staende', 'log', 'ki_laeufe', 'vorschauen', 'api_zugaenge', 'sitzungen', 'sperren'] as $t) {
            $db->table($t)->where('webseite_id', $this->webseite['id'])->delete();
        }
    }
}
