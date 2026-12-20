<?php

declare(strict_types=1);

namespace App\Libraries;

use Anthropic\Client;
use App\Libraries\Ki\Kosten;
use CodeIgniter\I18n\Time;
use Throwable;

/**
 * Ein bis zwei Sätze je Schnappschuss, die beschreiben, was sich geändert hat (Stefan, 20.12.2026).
 * Der KI-Worker ruft eineAbarbeiten() auf, wenn kein KI-Auftrag wartet. Grundlage ist der Unterschied
 * zum vorigen Schnappschuss: geänderte Textdateien als Zeilen-Diff, Binärdateien nur dem Namen nach,
 * bei KI-Aufträgen zusätzlich der Bericht des Modells. Ohne Dateiunterschied gibt es einen festen Satz
 * ohne Modellaufruf. Die Kosten trägt der Betreiber: im Log steht der EK, der VK ist 0, damit
 * Monatslimit und Verbrauch der Webseite unberührt bleiben.
 */
final class Zusammenfassung
{
    private const MAX_ZEICHEN_JE_DATEI = 6000;
    private const MAX_ZEICHEN_GESAMT   = 24000;

    /** @return bool true, wenn ein Schnappschuss bearbeitet wurde */
    public static function eineAbarbeiten(): bool
    {
        $db = db_connect();
        $s  = $db->table('schnappschuesse')->where('zusammenfassung_status', 'wartet')->orderBy('id', 'ASC')->limit(1)->get()->getRowArray();
        if ($s === null) {
            return false;
        }
        try {
            [$text, $kosten, $titel] = self::erzeugen($s) + [2 => null];
            $db->table('schnappschuesse')->where('id', $s['id'])->update(['zusammenfassung' => $text, 'zusammenfassung_status' => 'fertig'] + ($titel !== null ? ['titel' => $titel] : []));
            if ($kosten !== null) {
                Protokoll::schreiben((int) $s['webseite_id'], 'zusammenfassung', ['id' => 'system', 'name' => 'Skaldwerk'], ['schnappschuss' => (int) $s['id'], 'kennung' => $s['kennung']], [
                    'modell' => $kosten['modell'], 'token_ein' => $kosten['ein'], 'token_aus' => $kosten['aus'],
                    'kosten_ek_cent' => $kosten['ek'], 'kosten_vk_cent' => 0, 'faktor' => 0, 'dauer_s' => $kosten['dauer'], 'ergebnis' => 'ok', 'schnappschuss_nachher' => (int) $s['id'],
                ]);
            }
        } catch (Throwable $e) {
            log_message('error', 'Zusammenfassung Schnappschuss ' . $s['id'] . ': ' . $e->getMessage());
            $db->table('schnappschuesse')->where('id', $s['id'])->update(['zusammenfassung_status' => 'fehler']);
        }

        return true;
    }

    /** @return array{0: string, 1: ?array{modell: string, ein: int, aus: int, ek: float, dauer: int}} */
    private static function erzeugen(array $s): array
    {
        $db      = db_connect();
        $vorher  = $db->table('schnappschuesse')->select('manifest')->where('webseite_id', $s['webseite_id'])->where('id <', $s['id'])->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
        $mVor    = $vorher === null ? [] : (array) json_decode((string) $vorher['manifest'], true);
        $mNach   = (array) json_decode((string) $s['manifest'], true);
        $d       = Arbeitsstand::unterschied($mVor, $mNach);
        $anzahl  = count($d['neu']) + count($d['geaendert']) + count($d['geloescht']);

        if ($anzahl === 0) {
            return [match ($s['aktion']) {
                'stand'             => 'Stand eingefroren, keine Dateiänderung.',
                'angelegt'          => 'Webseite angelegt' . ($vorher === null && count($mNach) > 0 ? ' mit ' . count($mNach) . ' Datei(en).' : '.'),
                'wiederhergestellt' => 'Auf einen früheren Stand zurückgesetzt; die Dateien entsprechen wieder diesem Stand.',
                'markiert'          => 'Merkpunkt ohne Dateiänderung.',
                default             => 'Keine Dateiänderung.',
            }, null];
        }

        // Umbenennen/Verschieben ohne Inhaltsänderung: Zuordnung über gleiche Prüfsumme, dann kein Modellaufruf
        $material = self::material($d, $mVor, $mNach, $s);
        if ($material === null) {
            return [self::festerSatz($d, $mVor, $mNach), null];
        }

        $cfg    = config('Ki');
        $modell = (string) ($cfg->anthropic['modellZusammenfassung'] ?? 'claude-haiku-5-5');
        $client = new Client(apiKey: (string) $cfg->anthropic['key']);
        $t      = microtime(true);
        $antwort = $client->messages->create(
            model: $modell,
            maxTokens: 2000, // Haiku 5.5 verbraucht einen Teil der Ausgabe fürs Nachdenken; bei 300 kam öfter kein Text an (20.12.2026)
            system: 'Du schreibst für den Änderungsverlauf einer kleinen Webseite. Beginne mit einer Zeile „Titel: …“ – höchstens sieben Wörter, benennt die Änderung konkret, kein Satzzeichen am Ende. Fasse danach in höchstens zwei deutschen Sätzen zusammen, was sich inhaltlich geändert hat – so, dass es eine Person ohne Technikkenntnis versteht. '
                . 'Nenne Dateien mit Pfad ab Wurzel (/index.html) oder die Seite (Datenschutzseite). Kein Markdown, keine Aufzählung, keine Einleitung, keine Bewertung, keine Wiederholung des Titels. Beschreibe nur, was sich geändert hat – keine Vermutungen über Absicht oder Zweck der Änderung (also nicht „Testtext“, „vermutlich“, „um …“). Wenn nur Kleinigkeiten geändert wurden, sag das kurz.',
            messages: [['role' => 'user', 'content' => $material]],
            requestOptions: ['timeout' => 60.0, 'maxRetries' => 2],
        );
        $text = '';
        foreach ($antwort->content as $block) {
            if (($block->type ?? '') === 'text') {
                $text .= $block->text;
            }
        }
        $titel = null;
        if (preg_match('/^\s*Titel:\s*(.+?)\s*$/mu', $text, $tm)) {
            $titel = mb_substr(rtrim(trim($tm[1], " \"„“"), '.:;,!'), 0, 80);
            $text  = preg_replace('/^\s*Titel:.*$/mu', '', $text, 1);
        }
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if ($text === '') {
            log_message('warning', 'Zusammenfassung Schnappschuss ' . $s['id'] . ': kein Text (stop_reason ' . ($antwort->stopReason ?? '?') . ')');
            $text = self::festerSatz($d, $mVor, $mNach);
        }
        $u  = $antwort->usage;
        $ek = Kosten::ekCent($modell, $u->inputTokens, $u->outputTokens, (int) ($u->cacheReadInputTokens ?? 0), (int) ($u->cacheCreationInputTokens ?? 0));

        return [mb_substr($text, 0, 1000), ['modell' => $modell, 'ein' => $u->inputTokens, 'aus' => $u->outputTokens, 'ek' => $ek, 'dauer' => (int) round(microtime(true) - $t)], $titel !== '' ? $titel : null];
    }

    /** Text für das Modell; null, wenn sich nur Namen geändert haben (gleiche Prüfsummen) */
    private static function material(array $d, array $mVor, array $mNach, array $s): ?string
    {
        $shaVor  = array_map(static fn ($e) => $e['sha256'], $mVor);
        $shaNach = array_map(static fn ($e) => $e['sha256'], $mNach);
        $nurUmbenannt = $d['geaendert'] === [] && $d['neu'] !== [] && count($d['neu']) === count($d['geloescht'])
            && array_diff(array_intersect_key($shaNach, array_flip($d['neu'])), array_intersect_key($shaVor, array_flip($d['geloescht']))) === [];
        if ($nurUmbenannt) {
            return null;
        }

        $teile = ['Aktion: ' . $s['aktion'] . ($s['bemerkung'] ? ' – ' . $s['bemerkung'] : '')];
        if (in_array($s['aktion'], ['ki', 'ki_bild'], true)) {
            $lauf = db_connect()->table('ki_laeufe')->select('prompt, ergebnis')->where('schnappschuss_nachher', $s['id'])->get()->getRowArray();
            if ($lauf !== null) {
                $teile[] = "Auftrag an die KI:\n" . mb_substr((string) $lauf['prompt'], 0, 2000) . "\n\nBericht der KI:\n" . mb_substr((string) $lauf['ergebnis'], 0, 4000);
            }
        }
        $rest = self::MAX_ZEICHEN_GESAMT;
        foreach ($d['neu'] as $p) {
            $teile[] = 'Neu: /' . $p . ' (' . Dateien::groesse((int) $mNach[$p]['bytes']) . ')' . (Dateien::istTextEndung($p) && $rest > 0 ? "\n" . self::ausschnitt(self::blob($mNach[$p]['sha256']), min(self::MAX_ZEICHEN_JE_DATEI, $rest), $rest) : '');
        }
        foreach ($d['geloescht'] as $p) {
            $teile[] = 'Gelöscht: /' . $p;
        }
        foreach ($d['geaendert'] as $p) {
            if (! Dateien::istTextEndung($p) || $rest <= 0) {
                $teile[] = 'Geändert: /' . $p . ' (' . Dateien::groesse((int) $mVor[$p]['bytes']) . ' → ' . Dateien::groesse((int) $mNach[$p]['bytes']) . ')';
                continue;
            }
            $teile[] = 'Geändert: /' . $p . "\n" . self::ausschnitt(self::zeilenDiff(self::blob($mVor[$p]['sha256']), self::blob($mNach[$p]['sha256'])), min(self::MAX_ZEICHEN_JE_DATEI, $rest), $rest);
        }

        return implode("\n\n", $teile);
    }

    private static function festerSatz(array $d, array $mVor, array $mNach): string
    {
        if ($d['geaendert'] === [] && count($d['neu']) === count($d['geloescht'])) {
            $paare = [];
            foreach ($d['geloescht'] as $alt) {
                foreach ($d['neu'] as $neu) {
                    if ($mVor[$alt]['sha256'] === $mNach[$neu]['sha256']) {
                        $paare[] = '/' . $alt . ' → /' . $neu;
                        break;
                    }
                }
            }
            if ($paare !== []) {
                return 'Umbenannt oder verschoben, Inhalt unverändert: ' . implode(', ', array_slice($paare, 0, 5)) . (count($paare) > 5 ? ' und ' . (count($paare) - 5) . ' weitere' : '') . '.';
            }
        }
        $s = [];
        if ($d['neu'] !== []) {
            $s[] = count($d['neu']) . ' neue Datei(en): ' . implode(', ', array_map(static fn ($p) => '/' . $p, array_slice($d['neu'], 0, 5)));
        }
        if ($d['geaendert'] !== []) {
            $s[] = count($d['geaendert']) . ' geändert: ' . implode(', ', array_map(static fn ($p) => '/' . $p, array_slice($d['geaendert'], 0, 5)));
        }
        if ($d['geloescht'] !== []) {
            $s[] = count($d['geloescht']) . ' gelöscht: ' . implode(', ', array_map(static fn ($p) => '/' . $p, array_slice($d['geloescht'], 0, 5)));
        }

        return implode('; ', $s) . '.';
    }

    private static function blob(string $sha): string
    {
        $pfad = rtrim(config('Skaldwerk')->ablage, '/') . '/blobs/' . substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha;

        return is_file($pfad) ? (string) file_get_contents($pfad, false, null, 0, 400000) : '';
    }

    /** Einfacher Zeilenvergleich: entfernte Zeilen mit −, neue mit +, in Reihenfolge der jeweiligen Datei */
    private static function zeilenDiff(string $alt, string $neu): string
    {
        $a = preg_split('/\R/', $alt) ?: [];
        $n = preg_split('/\R/', $neu) ?: [];
        $weg = array_diff_assoc($a, $n) + array_diff($a, $n);
        $dazu = array_diff_assoc($n, $a) + array_diff($n, $a);
        // Gemeinsame Zeilen, die nur verrutscht sind, nicht doppelt melden
        $weg  = array_filter($weg, static fn ($z) => ! in_array($z, $n, true) || trim($z) === '' ? trim($z) !== '' && ! in_array($z, $n, true) : true);
        $dazu = array_filter($dazu, static fn ($z) => trim($z) !== '' && ! in_array($z, $a, true));
        ksort($weg);
        ksort($dazu);
        $aus = [];
        foreach ($weg as $z) {
            $aus[] = '− ' . $z;
        }
        foreach ($dazu as $z) {
            $aus[] = '+ ' . $z;
        }

        return $aus === [] ? '(nur Leerzeilen oder Zeilenreihenfolge geändert)' : implode("\n", $aus);
    }

    private static function ausschnitt(string $text, int $max, int &$rest): string
    {
        $text = mb_substr($text, 0, $max);
        $rest -= mb_strlen($text);

        return $text . (mb_strlen($text) >= $max ? "\n…(gekürzt)" : '');
    }
}
