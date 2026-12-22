<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/**
 * Browser-Sonde (Playwright/Chromium unter /opt/skaldwerk/sonde, 22.12.2026): gemeinsamer Unterbau für die KI-Werkzeuge
 * vorschau_ansehen und vorschau_vergleichen, den Browser-Mitschnitt der Website-Übernahme und die Spark-Befehle.
 * Die Skripte laufen als www-data im Sandkasten des KI-Workers (HOME = Config\Ki::$sonde['home'] als Schreibort), mit timeout.
 */
final class Sonde
{
    /** Konfiguration (Config\Ki::$sonde) */
    public static function konfig(): array
    {
        return (array) config('Ki')->sonde;
    }

    /** Ist die Sonde auf diesem Server nutzbar? */
    public static function eingerichtet(string $skript = 'skript'): bool
    {
        $c = self::konfig();

        return is_executable((string) ($c['python'] ?? '')) && is_file((string) ($c[$skript] ?? ''));
    }

    /**
     * Sondenskript ausführen und die JSON-Antwort (letzte Zeile) lesen.
     *
     * @param string $skript Schlüssel in Config\Ki::$sonde ('skript', 'mitschnitt', 'vergleich')
     * @return array|null Antwort mit ok=true, sonst null und $fehler gesetzt
     */
    public static function laufen(string $skript, array $auftrag, int $sekunden, ?string &$fehler = null): ?array
    {
        $c = self::konfig();
        if (! self::eingerichtet($skript)) {
            $fehler = 'Die Browser-Sonde ist auf diesem Server nicht eingerichtet.';

            return null;
        }
        $cmd  = ['/usr/bin/timeout', (string) ($sekunden + 15), (string) $c['python'], '-I', (string) $c[$skript], (string) json_encode($auftrag, JSON_UNESCAPED_SLASHES)];
        $env  = ['HOME' => (string) $c['home'], 'PLAYWRIGHT_BROWSERS_PATH' => (string) $c['browsers'], 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'LANG' => 'C.UTF-8'];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (! is_resource($proc)) {
            $fehler = 'Browser-Sonde konnte nicht gestartet werden.';

            return null;
        }
        fclose($pipes[0]);
        $aus = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code   = proc_close($proc);
        $zeilen = array_values(array_filter(explode("\n", trim($aus))));
        $erg    = $zeilen === [] ? null : json_decode((string) end($zeilen), true);
        if (! is_array($erg) || empty($erg['ok'])) {
            $fehler = (string) ($erg['fehler'] ?? ($code === 124 ? 'Zeitüberschreitung' : 'Sonde ohne Ergebnis'));
            log_message('warning', 'Sonde ' . $skript . ' fehlgeschlagen (Code ' . $code . '): ' . mb_substr($err !== '' ? $err : $aus, -400));

            return null;
        }

        return $erg;
    }

    /** Schreibbarer Ablageordner unter HOME der Sonde, z. B. 'aufnahmen'; null, wenn nicht anlegbar */
    public static function ablage(string $unterordner): ?string
    {
        $ordner = rtrim((string) (self::konfig()['home'] ?? ''), '/') . '/' . trim($unterordner, '/');
        if ($ordner === '/' . trim($unterordner, '/')) {
            return null;
        }

        return is_dir($ordner) || @mkdir($ordner, 0750, true) ? $ordner : null;
    }

    /**
     * Vorschaueintrag art=ki anlegen: ein Host, über den die Sonde den Arbeitsstand ohne Editor-Skripte sieht.
     * Gilt bis Laufende + 10 min; mit kiVorschauWiderrufen() beenden.
     */
    public static function kiVorschauAnlegen(array $webseite, ?string $laufId, ?int $sekunden = null): array
    {
        $jetzt = Time::now();
        $zeile = [
            'webseite_id' => $webseite['id'], 'zufall' => Hostweiche::zufall(), 'art' => 'ki', 'sitzung_id' => null,
            'kommentar' => $laufId !== null ? 'KI-Lauf ' . $laufId : 'Sonde', 'ausgegeben_von' => 'KI',
            'gueltig_bis' => $jetzt->addSeconds(($sekunden ?? (int) config('Ki')->maxSekunden) + 600)->toDateTimeString(), 'created_at' => $jetzt->toDateTimeString(),
        ];
        $db = db_connect();
        $db->table('vorschauen')->insert($zeile);
        $zeile['id'] = (int) $db->insertID();

        return $zeile;
    }

    public static function kiVorschauWiderrufen(?array $vorschau): void
    {
        if ($vorschau !== null && ! empty($vorschau['id'])) {
            db_connect()->table('vorschauen')->where('id', (int) $vorschau['id'])->update(['widerrufen_am' => Time::now()->toDateTimeString()]);
        }
    }

    /** Adresse einer Seite des Arbeitsstands über den Vorschaueintrag */
    public static function vorschauUrl(array $vorschau, array $webseite, string $pfad): string
    {
        return 'https://' . $vorschau['zufall'] . '-' . $webseite['kennung'] . '.' . config('Skaldwerk')->domain . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($pfad, '/'))));
    }
}
