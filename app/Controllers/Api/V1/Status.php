<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Vertrag 7: GET /status – Zustand des Skaldwerk-Servers für die Serverseite der Verwaltung
 * (20.12.2026). Systemwerte wie bei den Kuratoron-Servern (tools/systemwerte.sh), dazu
 * Dienste, Versionen, Zertifikate, Zahlen (gesamt und der aufrufenden Verwaltung) und das
 * Fehlerprotokoll des Tages.
 */
class Status extends ApiController
{
    public function index(): ResponseInterface
    {
        $db    = db_connect();
        $jetzt = Time::now();
        $cfg   = config('Skaldwerk');
        $vid   = (int) $this->verwaltung()['id'];
        $stoerungen = [];

        // Systemwerte über das Skript (1 s wegen der CPU-Messung)
        $system = [];
        $skript = ROOTPATH . 'tools/systemwerte.sh';
        if (is_file($skript)) {
            $system = json_decode((string) $this->befehl(['bash', $skript], 8), true) ?: [];
        }
        if ($system === []) {
            $stoerungen[] = 'Systemwerte nicht lesbar';
        }

        // Dienste und Timer
        $dienste = [];
        foreach (['skaldwerk-ki' => 'ki_worker', 'skaldwerk-aufraeumen.timer' => 'aufraeumen_timer', 'apache2' => 'apache2', 'mysql' => 'mysql'] as $unit => $name) {
            $dienste[$name] = trim($this->befehl(['systemctl', 'is-active', $unit], 3)) ?: 'unbekannt';
            if ($dienste[$name] !== 'active' && $name !== 'mysql') {
                $stoerungen[] = $unit . ' ' . $dienste[$name];
            }
        }
        $timer = [];
        foreach (preg_split('/\R/', trim($this->befehl(['systemctl', 'show', '-p', 'NextElapseUSecRealtime,LastTriggerUSec', 'skaldwerk-aufraeumen.timer'], 3))) as $z) {
            [$k, $v] = array_pad(explode('=', $z, 2), 2, '');
            $timer[$k] = trim($v);
        }
        $dienste['aufraeumen_naechster'] = self::zeit($timer['NextElapseUSecRealtime'] ?? '');
        $dienste['aufraeumen_letzter']   = self::zeit($timer['LastTriggerUSec'] ?? '');

        // Zertifikate der beiden Hosts (Apache lauscht lokal auf 443)
        $zertifikate = [];
        foreach ([$cfg->domain, 'eu01.skaldwerk.online'] as $host) {
            $bis = $this->zertifikatBis($host);
            $zertifikate[] = ['host' => $host, 'gueltig_bis' => $bis?->format(DATE_ATOM), 'tage' => $bis === null ? null : (int) floor(($bis->getTimestamp() - $jetzt->getTimestamp()) / 86400)];
            if ($bis === null) {
                $stoerungen[] = 'Zertifikat ' . $host . ' nicht lesbar';
            } elseif ($bis->getTimestamp() - $jetzt->getTimestamp() < 10 * 86400) {
                $stoerungen[] = 'Zertifikat ' . $host . ' läuft in weniger als 10 Tagen ab';
            }
        }

        // Zahlen: gesamt und für die aufrufende Verwaltung
        $heute   = $jetzt->setTime(0, 0, 0)->toDateTimeString();
        $zahlen  = static function (?int $verwaltungId) use ($db, $jetzt, $heute): array {
            $w = $db->table('webseiten');
            if ($verwaltungId !== null) {
                $w->where('verwaltung_id', $verwaltungId);
            }
            $ids = array_map('intval', array_column((clone $w)->select('id')->get()->getResultArray(), 'id'));
            $je  = static fn (string $t) => $ids === [] ? $db->table($t)->where('1 = 0', null, false) : ($verwaltungId === null ? $db->table($t) : $db->table($t)->whereIn('webseite_id', $ids));
            $ki  = $je('log')->whereIn('aktion', ['ki_lauf', 'ki_bild'])->where('zeit >=', $heute)->select('COUNT(*) AS n, COALESCE(SUM(kosten_vk_cent),0) AS vk, COALESCE(SUM(kosten_ek_cent),0) AS ek')->get()->getRowArray();

            return [
                'webseiten'              => (clone $w)->where('geloescht_am', null)->countAllResults(),
                'webseiten_in_loeschfrist' => (clone $w)->where('geloescht_am IS NOT NULL', null, false)->countAllResults(),
                'sitzungen_aktiv'        => $je('sitzungen')->where('angemeldet_am IS NOT NULL', null, false)->where('beendet_am', null)->where('laeuft_ab >', $jetzt->toDateTimeString())->countAllResults(),
                'ki_laeufe_wartend'      => $je('ki_laeufe')->where('status', 'wartet')->countAllResults(),
                'ki_laeufe_laufend'      => $je('ki_laeufe')->where('status', 'laeuft')->countAllResults(),
                'ki_laeufe_heute'        => (int) ($ki['n'] ?? 0),
                'kosten_vk_cent_heute'   => round((float) ($ki['vk'] ?? 0), 4),
                'kosten_ek_cent_heute'   => round((float) ($ki['ek'] ?? 0), 4),
                'staende'                => $je('staende')->countAllResults(),
                'staende_bytes'          => (int) ($je('staende')->selectSum('paket_bytes')->get()->getRow()->paket_bytes ?? 0),
                'schnappschuesse'        => $je('schnappschuesse')->countAllResults(),
            ];
        };
        $gesamt = $zahlen(null);
        $blobs  = $db->table('blobs')->select('COUNT(*) AS n, COALESCE(SUM(bytes),0) AS b')->get()->getRowArray();
        $gesamt['blobs'] = (int) ($blobs['n'] ?? 0);
        $gesamt['blobs_bytes'] = (int) ($blobs['b'] ?? 0);
        $gesamt['verwaltungen'] = $db->table('verwaltungen')->where('aktiv', 1)->countAllResults();

        // Fehlerprotokoll des Tages
        $log = WRITEPATH . 'logs/log-' . $jetzt->format('Y-m-d') . '.log';
        $protokoll = ['critical' => 0, 'error' => 0, 'letzter_fehler' => null];
        if (is_file($log) && is_readable($log)) {
            foreach (file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $zeile) {
                if (str_starts_with($zeile, 'CRITICAL')) {
                    $protokoll['critical']++;
                    $protokoll['letzter_fehler'] = mb_substr($zeile, 0, 300);
                } elseif (str_starts_with($zeile, 'ERROR')) {
                    $protokoll['error']++;
                    $protokoll['letzter_fehler'] = mb_substr($zeile, 0, 300);
                }
            }
        }

        $version = [
            'skaldwerk' => SKALDWERK_VERSION,
            'commit'    => trim((string) @file_get_contents(ROOTPATH . 'VERSION')) ?: null,
            'php'       => PHP_VERSION,
            'datenbank' => $db->getVersion(),
        ];

        return $this->response->setJSON([
            'zeit'        => $jetzt->format(DATE_ATOM),
            'hostname'    => trim((string) gethostname()),
            'gesund'      => $stoerungen === [],
            'stoerungen'  => $stoerungen,
            'version'     => $version,
            'system'      => $system,
            'dienste'     => $dienste,
            'zertifikate' => $zertifikate,
            'zahlen'      => ['gesamt' => $gesamt, 'eigene' => $zahlen($vid)],
            'protokoll_heute' => $protokoll,
            'ablage'      => ['pfad' => $cfg->ablage, 'frei_bytes' => (int) @disk_free_space($cfg->ablage), 'gesamt_bytes' => (int) @disk_total_space($cfg->ablage)],
        ]);
    }

    /** Befehl ohne Shell ausführen, Ausgabe zurückgeben; leer bei Fehler oder Zeitüberschreitung. */
    private function befehl(array $befehl, int $sekunden): string
    {
        $p = @proc_open($befehl, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($p)) {
            return '';
        }
        stream_set_blocking($pipes[1], false);
        $aus   = '';
        $ende  = microtime(true) + $sekunden;
        do {
            $aus .= (string) stream_get_contents($pipes[1]);
            $st = proc_get_status($p);
            if (! $st['running']) {
                $aus .= (string) stream_get_contents($pipes[1]);
                break;
            }
            usleep(50000);
        } while (microtime(true) < $ende);
        if (($st['running'] ?? false) === true) {
            proc_terminate($p);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($p);

        return $aus;
    }

    private function zertifikatBis(string $host): ?Time
    {
        $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'SNI_enabled' => true, 'peer_name' => $host, 'verify_peer' => false, 'verify_peer_name' => false]]);
        $s   = @stream_socket_client('ssl://127.0.0.1:443', $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx);
        if ($s === false) {
            return null;
        }
        $params = stream_context_get_params($s);
        fclose($s);
        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        $info = $cert !== null ? openssl_x509_parse($cert) : false;

        return is_array($info) && isset($info['validTo_time_t']) ? Time::createFromTimestamp((int) $info['validTo_time_t']) : null;
    }

    /** systemd-Zeitangabe („Sun 2026-12-20 03:40:00 UTC“) nach ISO; leer → null */
    private static function zeit(string $s): ?string
    {
        if ($s === '' || $s === 'n/a') {
            return null;
        }
        try {
            return Time::parse($s)->format(DATE_ATOM);
        } catch (\Throwable) {
            return null;
        }
    }
}
