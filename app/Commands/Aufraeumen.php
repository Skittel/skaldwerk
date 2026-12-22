<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Arbeitsstand;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\I18n\Time;

/**
 * php spark aufraeumen [--probe]
 *
 * Setzt die Fristen durch (täglich über skaldwerk-aufraeumen.timer als www-data):
 * gelöschte Webseiten nach der Löschfrist endgültig entfernen, abgelaufene Stände samt Paket,
 * Schnappschüsse älter als verlauf_tage (nie den neuesten, nie die eines gültigen Stands),
 * Blobs ohne Verweis, alte Sitzungen und verfallene Anmelde-Links, Nonces, Idempotenz-Antworten,
 * abgelaufene Vorschauen, Restordner vom ZIP-Ersetzen, Logdateien älter als 14 Tage, KI-Aufnahmen älter als
 * Ki::$sonde['aufbewahrungTage'] (Bilddateien; der Protokolleintrag bleibt) und liegengebliebene Sondendateien.
 * --probe zählt nur und löscht nichts.
 */
class Aufraeumen extends BaseCommand
{
    protected $group       = 'Skaldwerk';
    protected $name        = 'aufraeumen';
    protected $description = 'Fristen durchsetzen: gelöschte Webseiten, Stände, Schnappschüsse, Blobs, Sitzungen, Nonces, Idempotenz, Vorschauen, Restordner, Logdateien, KI-Aufnahmen';
    protected $usage       = 'aufraeumen [--probe]';
    protected $options     = ['--probe' => 'Nur zählen, nichts löschen'];

    private const LOG_TAGE       = 14;
    private const SITZUNG_TAGE   = 7;
    private const VORSCHAU_TAGE  = 7;
    private const BLOB_SCHONFRIST_TAGE = 1;

    private bool $probe = false;

    public function run(array $params): int
    {
        $this->probe = CLI::getOption('probe') !== null;
        $cfg    = config('Skaldwerk');
        $db     = db_connect();
        $jetzt  = Time::now();
        $ablage = rtrim($cfg->ablage, '/');
        $start  = microtime(true);

        CLI::write(($this->probe ? 'Probe (nichts wird gelöscht)' : 'Aufräumlauf') . ' ' . $jetzt->toDateTimeString(), 'yellow');

        // 1. Webseiten nach der Löschfrist endgültig entfernen (Vertrag 3.2)
        $webseiten = $db->table('webseiten')->where('geloescht_am <', $jetzt->subDays($cfg->loeschfristTage)->toDateTimeString())->get()->getResultArray();
        foreach ($webseiten as $w) {
            if (! $this->probe) {
                (new Arbeitsstand($w))->endgueltigLoeschen();
                $db->table('webseiten')->where('id', $w['id'])->delete();
            }
            CLI::write('  endgültig gelöscht: ' . $w['kennung'] . ' (seit ' . $w['geloescht_am'] . ')');
        }
        $this->zeile('Webseiten endgültig gelöscht', count($webseiten));

        // 2. Abgelaufene Stände samt Paket (Vertrag 5, staendeTage)
        $staende = $db->table('staende')->where('gueltig_bis <', $jetzt->toDateTimeString())->get()->getResultArray();
        foreach ($staende as $s) {
            $pfad = (new Arbeitsstand(['id' => (int) $s['webseite_id']]))->paketPfad((int) $s['nummer']);
            if (! $this->probe) {
                is_file($pfad) && @unlink($pfad);
                $db->table('staende')->where('id', $s['id'])->delete();
            }
        }
        $this->zeile('Stände abgelaufen', count($staende));

        // 3. Schnappschüsse älter als verlauf_tage – nie den neuesten, nie die eines (noch) vorhandenen Stands
        $n = 0;
        foreach ($db->table('webseiten')->where('verlauf_tage IS NOT NULL', null, false)->where('verlauf_tage >', 0)->where('geloescht_am', null)->get()->getResultArray() as $w) {
            $neuester = (int) ($db->table('schnappschuesse')->selectMax('id')->where('webseite_id', $w['id'])->get()->getRow()->id ?? 0);
            $behalten = array_map('intval', array_column($db->table('staende')->select('schnappschuss_id')->where('webseite_id', $w['id'])->get()->getResultArray(), 'schnappschuss_id'));
            $behalten[] = $neuester;
            $ids = array_column($db->table('schnappschuesse')->select('id')->where('webseite_id', $w['id'])->where('zeit <', $jetzt->subDays((int) $w['verlauf_tage'])->toDateTimeString())->whereNotIn('id', $behalten)->get()->getResultArray(), 'id');
            if ($ids !== [] && ! $this->probe) {
                $db->table('schnappschuesse')->whereIn('id', $ids)->delete();
            }
            $n += count($ids);
        }
        $this->zeile('Schnappschüsse nach verlauf_tage', $n);

        // 4. Blobs, auf die kein Manifest mehr zeigt (Schonfrist 1 Tag gegen laufende Schnappschüsse)
        $verwendet = [];
        for ($offset = 0; ; $offset += 200) {
            $zeilen = $db->table('schnappschuesse')->select('manifest')->orderBy('id')->limit(200, $offset)->get()->getResultArray();
            if ($zeilen === []) {
                break;
            }
            foreach ($zeilen as $z) {
                foreach ((array) json_decode((string) $z['manifest'], true) as $e) {
                    if (isset($e['sha256'])) {
                        $verwendet[$e['sha256']] = true;
                    }
                }
            }
        }
        $weg = [];
        foreach ($db->table('blobs')->select('sha256, bytes')->groupStart()->where('created_at <', $jetzt->subDays(self::BLOB_SCHONFRIST_TAGE)->toDateTimeString())->orWhere('created_at', null)->groupEnd()->get()->getResultArray() as $b) {
            if (! isset($verwendet[$b['sha256']])) {
                $weg[] = $b;
            }
        }
        $bytes = 0;
        foreach ($weg as $b) {
            $bytes += (int) $b['bytes'];
            if (! $this->probe) {
                $pfad = $ablage . '/blobs/' . substr($b['sha256'], 0, 2) . '/' . substr($b['sha256'], 2, 2) . '/' . $b['sha256'];
                is_file($pfad) && @unlink($pfad);
                $db->table('blobs')->where('sha256', $b['sha256'])->delete();
            }
        }
        $this->zeile('Blobs ohne Verweis', count($weg), $bytes);

        // 5. Sitzungen: beendete oder abgelaufene nach 7 Tagen; nie eingelöste Anmelde-Links nach einem Tag („verfällt ohne Spuren“)
        $this->zeile('Sitzungen alt', $this->loeschen($db->table('sitzungen')->groupStart()->where('beendet_am IS NOT NULL', null, false)->orWhere('laeuft_ab <', $jetzt->toDateTimeString())->groupEnd()->where('created_at <', $jetzt->subDays(self::SITZUNG_TAGE)->toDateTimeString())));
        $this->zeile('Anmelde-Links verfallen', $this->loeschen($db->table('sitzungen')->where('angemeldet_am', null)->where('anmelde_gueltig_bis <', $jetzt->subDays(1)->toDateTimeString())));

        // 6. Nonces und Idempotenz-Antworten der Verwaltungs-API (Vertrag 2.2, 2.3)
        $this->zeile('Nonces', $this->loeschen($db->table('nonces')->where('zeit <', $jetzt->subSeconds(2 * $cfg->nonceMerkenS)->toDateTimeString())));
        $this->zeile('Idempotenz-Antworten', $this->loeschen($db->table('idempotenz')->where('zeit <', $jetzt->subSeconds($cfg->idempotenzS)->toDateTimeString())));

        // 7. Vorschauen: abgelaufen oder widerrufen seit 7 Tagen
        $this->zeile('Vorschauen', $this->loeschen($db->table('vorschauen')->groupStart()->where('gueltig_bis <', $jetzt->subDays(self::VORSCHAU_TAGE)->toDateTimeString())->orWhere('widerrufen_am <', $jetzt->subDays(self::VORSCHAU_TAGE)->toDateTimeString())->groupEnd()));

        // 8. Restordner: arbeit.neu-*/arbeit.alt-* vom ZIP-Ersetzen (älter als ein Tag) und Ordner ohne Webseite
        $n = 0;
        $ids = array_map('intval', array_column($db->table('webseiten')->select('id')->get()->getResultArray(), 'id'));
        foreach (glob($ablage . '/webseiten/*', GLOB_ONLYDIR) ?: [] as $ordner) {
            $id = (int) basename($ordner);
            if (! in_array($id, $ids, true)) {
                $this->probe || Arbeitsstand::ordnerLoeschen($ordner);
                CLI::write('  Ordner ohne Webseite: ' . $ordner);
                $n++;
                continue;
            }
            foreach (glob($ordner . '/arbeit.{neu,alt}-*', GLOB_ONLYDIR | GLOB_BRACE) ?: [] as $rest) {
                if (filemtime($rest) < $jetzt->subDays(1)->getTimestamp()) {
                    $this->probe || Arbeitsstand::ordnerLoeschen($rest);
                    $n++;
                }
            }
        }
        $this->zeile('Restordner', $n);

        // 9. Logdateien älter als 14 Tage
        $n = 0;
        foreach (glob(WRITEPATH . 'logs/log-*.log') ?: [] as $log) {
            if (filemtime($log) < $jetzt->subDays(self::LOG_TAGE)->getTimestamp()) {
                $this->probe || @unlink($log);
                $n++;
            }
        }
        $this->zeile('Logdateien', $n);

        // 10. KI-Aufnahmen (vorschau_ansehen/vorschau_vergleichen) älter als aufbewahrungTage – nach created_at des Laufs; Ordner ohne Lauf sofort
        [$n, $bytes] = $this->aufnahmenAufraeumen($ablage, $jetzt);
        $this->zeile('KI-Aufnahmen', $n, $bytes);

        // 11. Liegengebliebene Sondendateien (abgebrochene Läufe) älter als ein Tag
        $n = 0;
        $home = rtrim((string) (config('Ki')->sonde['home'] ?? ''), '/');
        foreach ($home === '' ? [] : array_merge(glob($home . '/aufnahmen/*') ?: [], glob($home . '/mitschnitt/*') ?: []) as $rest) {
            if (filemtime($rest) < $jetzt->subDays(1)->getTimestamp()) {
                $this->probe || (is_dir($rest) ? Arbeitsstand::ordnerLoeschen($rest) : @unlink($rest));
                $n++;
            }
        }
        $this->zeile('Sondendateien liegengeblieben', $n);

        // Abgeschlossene Verbrauchsmonate festschreiben (K4 §11.6) – legt nur an, löscht und ändert nichts
        if (! $this->probe) {
            CLI::write('  Verbrauchsmonate festgeschrieben: ' . \App\Libraries\Verbrauchsdaten::monateAbschliessen());
        }

        CLI::write(sprintf('fertig in %.1f s', microtime(true) - $start), 'green');

        return EXIT_SUCCESS;
    }

    /**
     * Aufbewahrte KI-Aufnahmen: <ablage>/webseiten/<id>/aufnahmen/<lauf>/. Gelöscht wird der Ordner, wenn der Lauf älter als
     * aufbewahrungTage ist oder nicht (mehr) existiert; der Protokolleintrag zeigt dann „nach N Tagen gelöscht“.
     *
     * @return array{int, int} Ordner, Bytes
     */
    private function aufnahmenAufraeumen(string $ablage, Time $jetzt): array
    {
        $tage = max(1, (int) (config('Ki')->sonde['aufbewahrungTage'] ?? 90));
        $grenze = $jetzt->subDays($tage)->toDateTimeString();
        $db = db_connect();
        $n = 0;
        $bytes = 0;
        foreach (glob($ablage . '/webseiten/*/aufnahmen/*', GLOB_ONLYDIR) ?: [] as $ordner) {
            $laufId = basename($ordner);
            $lauf = preg_match('/^[A-Za-z0-9_-]{4,64}$/', $laufId) ? $db->table('ki_laeufe')->select('created_at')->where('id', $laufId)->get()->getRowArray() : null;
            if ($lauf !== null && (string) $lauf['created_at'] >= $grenze) {
                continue;
            }
            foreach (glob($ordner . '/*') ?: [] as $f) {
                $bytes += (int) @filesize($f);
            }
            $this->probe || Arbeitsstand::ordnerLoeschen($ordner);
            $n++;
        }

        return [$n, $bytes];
    }

    /** Zählt die Treffer des Builders und löscht sie, wenn kein Probelauf. */
    private function loeschen(\CodeIgniter\Database\BaseBuilder $q): int
    {
        $n = $q->countAllResults(false);
        if ($n > 0 && ! $this->probe) {
            $q->delete();
        }

        return $n;
    }

    private function zeile(string $was, int $n, int $bytes = 0): void
    {
        CLI::write(str_pad($was, 36) . str_pad((string) $n, 6, ' ', STR_PAD_LEFT) . ($bytes > 0 ? '  ' . number_format($bytes / 1048576, 1, ',', '.') . ' MB' : ''));
    }
}
