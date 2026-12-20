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

    public function paketPfad(int $nummer): string
    {
        return $this->wurzel . '/staende/' . $nummer . '.zip';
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
    /**
     * Kennung eines Verlaufseintrags: yymmdd-xxxx-xxxx (Stefan, 20.12.2026). Zufallsteil ohne
     * verwechselbare Zeichen (0/o, 1/l/i), damit sie sich am Telefon durchsagen lässt.
     */
    public static function kennungNeu(Time $zeit): string
    {
        $zeichen = 'abcdefghjkmnpqrstuvwxyz23456789';
        $teil    = static function () use ($zeichen): string {
            $s = '';
            for ($i = 0; $i < 4; $i++) {
                $s .= $zeichen[random_int(0, strlen($zeichen) - 1)];
            }

            return $s;
        };

        return $zeit->format('ymd') . '-' . $teil() . '-' . $teil();
    }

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
        $jetzt = Time::now();
        do {
            $kennung = self::kennungNeu($jetzt);
        } while ($db->table('schnappschuesse')->where('kennung', $kennung)->countAllResults() > 0);
        $db->table('schnappschuesse')->insert([
            'kennung'     => $kennung,
            'webseite_id' => (int) $this->webseite['id'],
            'zeit'        => $jetzt->toDateTimeString(),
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
        self::ordnerLoeschen($this->wurzel);
        $db = db_connect();
        foreach (['schnappschuesse', 'staende', 'log', 'ki_laeufe', 'vorschauen', 'api_zugaenge', 'sitzungen', 'sperren'] as $t) {
            $db->table($t)->where('webseite_id', $this->webseite['id'])->delete();
        }
    }

    public const MAX_DATEIEN = 5000;
    public const MAX_BYTES   = 209715200;

    private function blobPfad(string $sha): string
    {
        return rtrim(config('Skaldwerk')->ablage, '/') . '/blobs/' . substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha;
    }

    /**
     * ZIP aus einem Schnappschuss-Manifest bauen (deterministisch: Pfade sortiert, feste Zeitstempel).
     *
     * @return array{pfad: string, sha256: string, bytes: int, dateien: int}
     */
    public function zipAusSchnappschuss(int $schnappschussId, string $zielPfad): array
    {
        $z = db_connect()->table('schnappschuesse')->where('id', $schnappschussId)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
        if ($z === null) {
            throw new RuntimeException('Schnappschuss unbekannt.');
        }
        $manifest = (array) json_decode((string) $z['manifest'], true);
        ksort($manifest);
        is_dir(dirname($zielPfad)) || mkdir(dirname($zielPfad), 0750, true);
        @unlink($zielPfad);
        $zip = new \ZipArchive();
        if ($zip->open($zielPfad, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP konnte nicht angelegt werden.');
        }
        $zeit  = Time::parse($z['zeit'])->getTimestamp();
        $lesen = fn (string $rel): ?string => isset($manifest[$rel]) ? (string) file_get_contents($this->blobPfad($manifest[$rel]['sha256'])) : null;
        $n     = 0;
        foreach ($manifest as $rel => $e) {
            // Besucherversion: gemeinsame Teile sind eingesetzt, der Ordner teile/ bleibt draußen (Stefan, 20.12.2026)
            if (Einbinden::istTeil($rel)) {
                continue;
            }
            if (Einbinden::istHtml($rel)) {
                $zip->addFromString($rel, Einbinden::aufloesen((string) $lesen($rel), $rel, $lesen));
            } else {
                $zip->addFile($this->blobPfad($e['sha256']), $rel);
            }
            $zip->setMtimeName($rel, $zeit);
            $n++;
        }
        if ($n === 0) {
            $zip->addEmptyDir('.');
        }
        $zip->close();

        return ['pfad' => $zielPfad, 'sha256' => hash_file('sha256', $zielPfad), 'bytes' => filesize($zielPfad), 'dateien' => $n];
    }

    /** Aktuellen Arbeitsordner als ZIP exportieren (Vertrag 3.2). */
    public function zipAusArbeit(string $zielPfad): array
    {
        $basis = $this->pfad();
        @unlink($zielPfad);
        $zip = new \ZipArchive();
        if ($zip->open($zielPfad, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP konnte nicht angelegt werden.');
        }
        $n = 0;
        if (is_dir($basis)) {
            $dateien = [];
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($basis, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $d) {
                if ($d->isFile()) {
                    $dateien[str_replace('\\', '/', substr($d->getPathname(), strlen($basis) + 1))] = $d->getPathname();
                }
            }
            ksort($dateien);
            foreach ($dateien as $rel => $voll) {
                $zip->addFile($voll, $rel);
                $n++;
            }
        }
        if ($n === 0) {
            $zip->addEmptyDir('.');
        }
        $zip->close();

        return ['pfad' => $zielPfad, 'sha256' => hash_file('sha256', $zielPfad), 'bytes' => filesize($zielPfad), 'dateien' => $n];
    }

    /**
     * Arbeitsstand durch den Inhalt eines ZIP ersetzen (Vertrag 3.1). Liefert Fehlermeldungen oder [] bei Erfolg.
     *
     * @return list<string>
     */
    public function ausZipErsetzen(string $zipPfad): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPfad) !== true) {
            return ['Kein lesbares ZIP.'];
        }
        $fehler  = [];
        $eintraege = [];
        $bytes   = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st  = $zip->statIndex($i);
            $rel = str_replace('\\', '/', (string) $st['name']);
            if ($rel === '' || str_ends_with($rel, '/')) {
                continue;
            }
            $rel = ltrim($rel, '/');
            if (str_starts_with($rel, '__MACOSX/') || basename($rel) === '.DS_Store') {
                continue;
            }
            $teile = explode('/', $rel);
            if (in_array('..', $teile, true) || in_array('', $teile, true) || in_array('.', $teile, true) || preg_match('/^[a-zA-Z]:/', $rel) || str_contains($rel, "\0")) {
                $fehler[] = 'Unzulässiger Pfad: ' . $rel;
                continue;
            }
            $eintraege[$rel] = $i;
            $bytes += (int) $st['size'];
        }
        if (count($eintraege) > self::MAX_DATEIEN) {
            $fehler[] = 'Mehr als ' . self::MAX_DATEIEN . ' Dateien.';
        }
        if ($bytes > self::MAX_BYTES) {
            $fehler[] = 'Mehr als 200 MB entpackt.';
        }
        if ($fehler !== []) {
            $zip->close();

            return $fehler;
        }
        $neu = $this->wurzel . '/arbeit.neu-' . bin2hex(random_bytes(4));
        mkdir($neu, 0750, true);
        foreach ($eintraege as $rel => $i) {
            $ziel = $neu . '/' . $rel;
            is_dir(dirname($ziel)) || mkdir(dirname($ziel), 0750, true);
            $quelle = $zip->getStream($zip->getNameIndex($i));
            $out = fopen($ziel, 'wb');
            stream_copy_to_stream($quelle, $out);
            fclose($quelle);
            fclose($out);
        }
        $zip->close();
        $alt = $this->wurzel . '/arbeit.alt-' . bin2hex(random_bytes(4));
        if (is_dir($this->pfad())) {
            rename($this->pfad(), $alt);
        }
        rename($neu, $this->pfad());
        if (is_dir($alt)) {
            self::ordnerLoeschen($alt);
        }

        return [];
    }

    /** Warnungen für einen Stand (Vertrag 5.1) */
    public function warnungen(array $manifest): array
    {
        $w = [];
        if (! isset($manifest['index.html'])) {
            $w[] = 'index.html fehlt';
        }
        if ($manifest === []) {
            $w[] = 'Arbeitsstand ist leer';
        }

        return $w;
    }

    public function manifest(int $schnappschussId): array
    {
        $z = db_connect()->table('schnappschuesse')->select('manifest')->where('id', $schnappschussId)->get()->getRowArray();

        return $z === null ? [] : (array) json_decode((string) $z['manifest'], true);
    }

    public static function ordnerLoeschen(string $pfad): void
    {
        if (! is_dir($pfad)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($pfad, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $e) {
            $e->isDir() ? rmdir($e->getPathname()) : unlink($e->getPathname());
        }
        rmdir($pfad);
    }

    /** Läuft gerade ein KI-Auftrag? */
    public function kiLaufAktiv(): bool
    {
        // Fragen-Läufe (Auftrag 20.12.2026, §19) haben nur Lesewerkzeuge und sperren den Editor nicht
        return db_connect()->table('ki_laeufe')->where('webseite_id', $this->webseite['id'])->whereIn('status', ['wartet', 'laeuft'])
            ->where("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(parameter, '$.modus')), '') <> 'fragen'", null, false)->countAllResults() > 0;
    }

    /** Arbeitsordner auf einen Schnappschuss zurücksetzen (Rückgängig); liefert den neuen Schnappschuss. */
    public function wiederherstellen(int $schnappschussId, array $akteur, ?string $bemerkung = null): int
    {
        $manifest = $this->manifest($schnappschussId);
        $neu = $this->wurzel . '/arbeit.neu-' . bin2hex(random_bytes(4));
        mkdir($neu, 0750, true);
        foreach ($manifest as $rel => $e) {
            $ziel = $neu . '/' . $rel;
            is_dir(dirname($ziel)) || mkdir(dirname($ziel), 0750, true);
            if (! copy($this->blobPfad($e['sha256']), $ziel)) {
                self::ordnerLoeschen($neu);
                throw new RuntimeException('Blob fehlt: ' . $rel);
            }
        }
        $alt = $this->wurzel . '/arbeit.alt-' . bin2hex(random_bytes(4));
        if (is_dir($this->pfad())) {
            rename($this->pfad(), $alt);
        }
        rename($neu, $this->pfad());
        self::ordnerLoeschen($alt);

        return $this->schnappschuss($akteur, 'wiederhergestellt', $bemerkung ?? 'Zurück auf Schnappschuss ' . $schnappschussId);
    }

    /**
     * Einzelne Dateien aus einem Schnappschuss zurückholen (UI-Auftrag Phase 4, §34): Dateien, die es im Stand gibt,
     * werden aus den Blobs geschrieben; Dateien aus der Liste, die es im Stand nicht gab, werden entfernt. Alles
     * andere bleibt. Danach ein Schnappschuss „wiederhergestellt“.
     * @param string[] $pfade
     */
    public function dateienWiederherstellen(int $schnappschussId, array $pfade, array $akteur, ?string $bemerkung = null): int
    {
        $manifest = $this->manifest($schnappschussId);
        $wurzel   = $this->pfad();
        $real     = realpath($wurzel) ?: $wurzel;
        foreach ($pfade as $rel) {
            $rel = Dateien::normalisieren((string) $rel);
            if ($rel === null || $rel === '') {
                throw new RuntimeException('Ungültiger Pfad in der Dateiliste.');
            }
            $ziel = $wurzel . '/' . $rel;
            if (isset($manifest[$rel])) {
                $blob = $this->blobPfad($manifest[$rel]['sha256']);
                if (! is_file($blob)) {
                    throw new RuntimeException('Blob fehlt: ' . $rel);
                }
                is_dir(dirname($ziel)) || mkdir(dirname($ziel), 0750, true);
                if (! str_starts_with(realpath(dirname($ziel)) ?: '', $real)) {
                    throw new RuntimeException('Pfad außerhalb des Arbeitsstands: ' . $rel);
                }
                $tmp = $ziel . '.neu-' . bin2hex(random_bytes(3));
                if (! copy($blob, $tmp) || ! rename($tmp, $ziel)) {
                    @unlink($tmp);
                    throw new RuntimeException('Datei konnte nicht geschrieben werden: ' . $rel);
                }
            } elseif (is_file($ziel) && str_starts_with(realpath($ziel) ?: '', $real . '/')) {
                unlink($ziel);
                // leere Ordner bis zur Wurzel entfernen
                $d = dirname($ziel);
                while ($d !== $wurzel && str_starts_with($d, $wurzel . '/') && is_dir($d) && count(scandir($d) ?: []) === 2) {
                    rmdir($d);
                    $d = dirname($d);
                }
            }
        }

        return $this->schnappschuss($akteur, 'wiederhergestellt', $bemerkung ?? count($pfade) . ' Datei(en) aus Schnappschuss ' . $schnappschussId . ' wiederhergestellt');
    }

    /** Unterschied zweier Manifeste: geänderte/neue/gelöschte Pfade */
    public static function unterschied(array $vorher, array $nachher): array
    {
        $d = ['neu' => [], 'geaendert' => [], 'geloescht' => []];
        foreach ($nachher as $p => $e) {
            if (! isset($vorher[$p])) {
                $d['neu'][] = $p;
            } elseif ($vorher[$p]['sha256'] !== $e['sha256']) {
                $d['geaendert'][] = $p;
            }
        }
        foreach ($vorher as $p => $e) {
            if (! isset($nachher[$p])) {
                $d['geloescht'][] = $p;
            }
        }

        return $d;
    }
}
