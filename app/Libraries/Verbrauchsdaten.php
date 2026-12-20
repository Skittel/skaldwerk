<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Ki\Kosten;
use CodeIgniter\I18n\Time;

/**
 * KI-Verbrauch einer Webseite (UI-Auftrag Phase 7, §52–§59): Monate, Benutzer, einzelne Aufträge, technische Zähler, CSV.
 * Quelle ist ausschließlich das Protokoll (Tabelle log) mit den dort festgehaltenen Verkaufswerten; nichts wird neu berechnet.
 * Kostenpflichtig sind ki_lauf und ki_bild; kostenfrei sind Verlaufs-Zusammenfassungen (zusammenfassung, VK 0) und
 * fehlgeschlagene/abgebrochene Aufträge (nur in ki_laeufe, kein Protokolleintrag).
 */
final class Verbrauchsdaten
{
    public const KOSTENPFLICHTIG = ['ki_lauf', 'ki_bild'];

    /** Tage nach Monatsende, bevor ein Monat festgeschrieben wird (nachträglich abgeschlossene Aufträge) */
    public const ABSCHLUSS_KARENZ_TAGE = 2;
    public const SEITE = 25;
    public const MAX_MONATE = 6;

    /** Erster Tag des laufenden Monats */
    public static function monatsanfang(?Time $t = null): Time
    {
        $t ??= Time::now();

        return Time::create((int) $t->getYear(), (int) $t->getMonth(), 1, 0, 0, 0);
    }

    /** Monatssummen eines Zeitraums (auch von Start.php genutzt, Form wie bisher plus Zusatzfelder) */
    public static function monat(int $webseiteId, Time $von, Time $bis): array
    {
        $db    = db_connect();
        $basis = static fn () => $db->table('log')->where('webseite_id', $webseiteId)->whereIn('aktion', self::KOSTENPFLICHTIG)->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString());
        $s     = $basis()->select("COUNT(*) AS laeufe, SUM(aktion = 'ki_bild') AS bilder, COALESCE(SUM(token_ein),0) AS token_ein, COALESCE(SUM(token_aus),0) AS token_aus, COALESCE(SUM(kosten_vk_cent),0) AS vk")->get()->getRowArray();

        return [
            'von'       => $von,
            'bis'       => $bis,
            'name'      => Format::monat($von),
            'laeufe'    => (int) ($s['laeufe'] ?? 0),
            'bilder'    => (int) ($s['bilder'] ?? 0),
            'token_ein' => (int) ($s['token_ein'] ?? 0),
            'token_aus' => (int) ($s['token_aus'] ?? 0),
            'vk_cent'   => round((float) ($s['vk'] ?? 0), 4),
            'personen'  => self::jeBenutzer($webseiteId, $von, $bis),
            'aktuell'   => $von->format('Y-m') === self::monatsanfang()->format('Y-m'),
        ];
    }

    /**
     * Vorhandene Monate, neueste zuerst: der laufende immer, davor nur Monate mit Protokolleinträgen (höchstens MAX_MONATE zurück).
     * Keine fiktiven Monate, abgeschlossene Monate nur mit den damals festgehaltenen Werten.
     *
     * @return list<array>
     */
    public static function monate(int $webseiteId): array
    {
        $db     = db_connect();
        $start  = self::monatsanfang();
        $grenze = $start->subMonths(self::MAX_MONATE);
        $mitDaten = array_column($db->table('log')->select("DATE_FORMAT(zeit, '%Y-%m') AS m")->where('webseite_id', $webseiteId)->whereIn('aktion', self::KOSTENPFLICHTIG)
            ->where('zeit >=', $grenze->toDateTimeString())->where('zeit <', $start->toDateTimeString())->groupBy('m')->get()->getResultArray(), 'm');
        // Festgeschriebene Monate (K4 §11.6) haben Vorrang vor der Berechnung aus den Einzelprotokollen
        $fest = array_column($db->table('verbrauch_monate')->where('webseite_id', $webseiteId)->get()->getResultArray(), null, 'monat');
        $liste = [self::monat($webseiteId, $start, $start->addMonths(1)) + ['festgeschrieben' => null]];
        for ($i = 1; $i <= self::MAX_MONATE; $i++) {
            $von = $start->subMonths($i);
            $ym  = $von->format('Y-m');
            if (isset($fest[$ym])) {
                $liste[] = self::ausFestschreibung($fest[$ym], $von);
            } elseif (in_array($ym, $mitDaten, true)) {
                $liste[] = self::monat($webseiteId, $von, $von->addMonths(1)) + ['festgeschrieben' => null];
            }
        }

        return $liste;
    }

    /** Monatszeile aus verbrauch_monate in der Form von monat() */
    private static function ausFestschreibung(array $f, Time $von): array
    {
        return [
            'von'       => $von,
            'bis'       => $von->addMonths(1),
            'name'      => Format::monat($von),
            'laeufe'    => (int) $f['laeufe'],
            'bilder'    => (int) $f['bilder'],
            'token_ein' => (int) $f['token_ein'],
            'token_aus' => (int) $f['token_aus'],
            'vk_cent'   => round((float) $f['vk_cent'], 4),
            'personen'  => [],
            'aktuell'   => false,
            'festgeschrieben' => $f['abgeschlossen_am'],
        ];
    }

    /**
     * Abgeschlossene Monate festschreiben (K4 §11.6): je Webseite und Monat genau eine Zeile, wiederholbar ohne Doppelbuchung.
     * Ein Monat wird erst festgeschrieben, wenn sein Ende mindestens ABSCHLUSS_KARENZ_TAGE zurückliegt, damit Aufträge, die
     * über den Monatswechsel liefen, mitgezählt sind. Bestehende Zeilen werden nie neu berechnet (keine Neubewertung
     * historischer Kosten). Rückgabe: Anzahl neu festgeschriebener Monate.
     */
    public static function monateAbschliessen(?int $nurWebseite = null): int
    {
        $db    = db_connect();
        $jetzt = Time::now();
        $start = self::monatsanfang();
        $q = $db->table('log')->select("webseite_id, DATE_FORMAT(zeit, '%Y-%m') AS m")->whereIn('aktion', self::KOSTENPFLICHTIG)->where('zeit <', $start->toDateTimeString())->groupBy('webseite_id, m');
        if ($nurWebseite !== null) {
            $q->where('webseite_id', $nurWebseite);
        }
        $vorhanden = [];
        foreach ($db->table('verbrauch_monate')->select('webseite_id, monat')->get()->getResultArray() as $v) {
            $vorhanden[$v['webseite_id'] . ' ' . $v['monat']] = true;
        }
        $n = 0;
        foreach ($q->get()->getResultArray() as $z) {
            if (isset($vorhanden[$z['webseite_id'] . ' ' . $z['m']])) {
                continue;
            }
            $von = Time::parse($z['m'] . '-01 00:00:00');
            $bis = $von->addMonths(1);
            if ($bis->addDays(self::ABSCHLUSS_KARENZ_TAGE)->isAfter($jetzt)) {
                continue; // Karenz: zu frisch
            }
            $id = (int) $z['webseite_id'];
            $m  = self::monat($id, $von, $bis);
            $t  = self::technik($id, $von, $bis);
            $ek = $db->table('log')->selectSum('kosten_ek_cent', 'ek')->where('webseite_id', $id)->whereIn('aktion', self::KOSTENPFLICHTIG)->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString())->get()->getRowArray();
            $db->table('verbrauch_monate')->insert([
                'webseite_id' => $id, 'monat' => $z['m'], 'laeufe' => $m['laeufe'], 'bilder' => $m['bilder'],
                'bild_erzeugt' => $t['bild_erzeugt'], 'bild_bearbeitet' => $t['bild_bearbeitet'], 'fehlgeschlagen' => $t['fehlgeschlagen'],
                'token_ein' => $m['token_ein'], 'token_aus' => $m['token_aus'], 'token_cache' => $t['cache_lesen'] + $t['cache_schreiben'],
                'vk_cent' => $m['vk_cent'], 'ek_cent' => round((float) ($ek['ek'] ?? 0), 4),
                'abgeschlossen_am' => $jetzt->toDateTimeString(), 'created_at' => $jetzt->toDateTimeString(),
            ]);
            $n++;
        }

        return $n;
    }

    public static function jeBenutzer(int $webseiteId, Time $von, Time $bis): array
    {
        $zeilen = db_connect()->table('log')->select("MIN(benutzer_name) AS benutzer_name, MIN(zugang_bemerkung) AS zugang_bemerkung, zugang_id, COALESCE(benutzer_id, '') AS benutzer_id, COUNT(*) AS laeufe, SUM(aktion = 'ki_bild') AS bilder, COALESCE(SUM(kosten_vk_cent),0) AS vk")
            ->where('webseite_id', $webseiteId)->whereIn('aktion', self::KOSTENPFLICHTIG)->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString())
            ->groupBy('zugang_id, COALESCE(benutzer_id, \'\')')->orderBy('vk', 'DESC')->get()->getResultArray();

        return array_map(static fn (array $z): array => [
            'name'    => $z['zugang_id'] !== null ? 'API-Zugang „' . ($z['zugang_bemerkung'] ?? '?') . '“' : (string) ($z['benutzer_name'] ?? '–'),
            'api'     => $z['zugang_id'] !== null,
            'person'  => $z['zugang_id'] !== null ? (string) ($z['benutzer_name'] ?? '') : '',
            'laeufe'  => (int) $z['laeufe'],
            'bilder'  => (int) $z['bilder'],
            'vk_cent' => round((float) $z['vk'], 4),
        ], $zeilen);
    }

    /** Auswahlwerte für die Filter: Benutzer und API-Zugänge, die im Monat vorkommen */
    public static function filterwerte(int $webseiteId, Time $von, Time $bis): array
    {
        $db = db_connect();
        $z  = $db->table('log')->select('benutzer_id, benutzer_name, zugang_id, zugang_bemerkung')->where('webseite_id', $webseiteId)
            ->whereIn('aktion', array_merge(self::KOSTENPFLICHTIG, ['zusammenfassung']))->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString())
            ->groupBy('benutzer_id, benutzer_name, zugang_id, zugang_bemerkung')->get()->getResultArray();
        $benutzer = [];
        $zugaenge = [];
        foreach ($z as $r) {
            if ($r['zugang_id'] !== null) {
                $zugaenge[(string) $r['zugang_id']] = (string) ($r['zugang_bemerkung'] ?? '?');
            } elseif ($r['benutzer_id'] !== null && $r['benutzer_name'] !== 'Skaldwerk') {
                $benutzer[(string) $r['benutzer_id']] = (string) $r['benutzer_name'];
            }
        }
        asort($benutzer);
        asort($zugaenge);

        return ['benutzer' => $benutzer, 'zugaenge' => $zugaenge];
    }

    /**
     * Einzelne Aufträge eines Monats (§56/§57), neueste zuerst, gefiltert und seitenweise.
     * Filter: benutzer (id), zugang (id oder 'alle'), typ (text|bild), q, von, bis (Y-m-d), kostenfrei (bool).
     *
     * @return array{zeilen: list<array>, weitere: bool, gesamt: int}
     */
    public static function auftraege(int $webseiteId, Time $von, Time $bis, array $f, int $seite = 0, ?int $jeSeite = null): array
    {
        $alle = self::alleAuftraege($webseiteId, $von, $bis, (bool) ($f['kostenfrei'] ?? false));
        $q    = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $vonTag = self::tag($f['von'] ?? null);
        $bisTag = self::tag($f['bis'] ?? null);
        $treffer = array_values(array_filter($alle, static function (array $a) use ($f, $q, $vonTag, $bisTag): bool {
            if (($f['benutzer'] ?? '') !== '' && ($a['api'] || (string) $a['benutzer_id'] !== (string) $f['benutzer'])) {
                return false;
            }
            if (($f['zugang'] ?? '') !== '' && (! $a['api'] || ($f['zugang'] !== 'alle' && (string) $a['zugang_id'] !== (string) $f['zugang']))) {
                return false;
            }
            if (($f['typ'] ?? '') !== '' && $a['typ'] !== $f['typ']) {
                return false;
            }
            if ($vonTag !== null && substr($a['zeit'], 0, 10) < $vonTag) {
                return false;
            }
            if ($bisTag !== null && substr($a['zeit'], 0, 10) > $bisTag) {
                return false;
            }
            if ($q !== '' && ! str_contains(mb_strtolower($a['titel'] . ' ' . $a['funktion'] . ' ' . $a['benutzer'] . ' ' . $a['suchtext']), $q)) {
                return false;
            }

            return true;
        }));
        $gesamt = count($treffer);
        if ($jeSeite === null) {
            return ['zeilen' => $treffer, 'weitere' => false, 'gesamt' => $gesamt];
        }
        $start = max(0, $seite) * $jeSeite;

        return ['zeilen' => array_slice($treffer, $start, $jeSeite), 'weitere' => $gesamt > $start + $jeSeite, 'gesamt' => $gesamt];
    }

    /** Protokolleinträge des Monats als einheitliche Auftragszeilen; optional mit kostenfreien Vorgängen */
    private static function alleAuftraege(int $webseiteId, Time $von, Time $bis, bool $mitKostenfrei): array
    {
        $db = db_connect();
        $aktionen = $mitKostenfrei ? array_merge(self::KOSTENPFLICHTIG, ['zusammenfassung']) : self::KOSTENPFLICHTIG;
        $zeilen = $db->table('log l')->select('l.id, l.zeit, l.benutzer_id, l.benutzer_name, l.zugang_id, l.zugang_bemerkung, l.aktion, l.lauf_id, l.modell_stufe, l.modell, l.kosten_vk_cent, l.dauer_s, l.ergebnis, l.schnappschuss_nachher, l.details, SUBSTRING(l.prompt, 1, 200) AS prompt, s.titel AS s_titel, s.bemerkung AS s_bemerkung, s.aktion AS s_aktion')
            ->join('schnappschuesse s', 's.id = l.schnappschuss_nachher', 'left')
            ->where('l.webseite_id', $webseiteId)->whereIn('l.aktion', $aktionen)->where('l.zeit >=', $von->toDateTimeString())->where('l.zeit <', $bis->toDateTimeString())
            ->orderBy('l.zeit', 'DESC')->orderBy('l.id', 'DESC')->limit(5000)->get()->getResultArray();
        $liste = [];
        foreach ($zeilen as $z) {
            $d = (array) json_decode((string) ($z['details'] ?? ''), true);
            $api = $z['zugang_id'] !== null;
            $vk  = round((float) ($z['kosten_vk_cent'] ?? 0), 4);
            $kostenfrei = $z['aktion'] === 'zusammenfassung';
            $titel = $z['s_titel'] !== null || $z['s_bemerkung'] !== null
                ? Verlauf::titel(['titel' => $z['s_titel'], 'aktion' => $z['s_aktion'] ?? $z['aktion'], 'bemerkung' => $z['s_bemerkung'] ?? '', 'ki_bild_bearbeitet' => in_array($d['aktion'] ?? '', ['bearbeiten', 'ableiten'], true)])
                : ($z['aktion'] === 'zusammenfassung' ? 'Zusammenfassung für Version ' . (string) ($d['kennung'] ?? '') : Format::kuerzen(trim((string) ($z['prompt'] ?? '')) ?: 'KI-Auftrag', 60));
            $liste[] = [
                'id'          => (int) $z['id'],
                'zeit'        => (string) $z['zeit'],
                'benutzer_id' => $z['benutzer_id'],
                'zugang_id'   => $z['zugang_id'],
                'benutzer'    => $api ? 'API-Zugang „' . ($z['zugang_bemerkung'] ?? '?') . '“' : (string) ($z['benutzer_name'] ?? '–'),
                'person'      => $api ? (string) ($z['benutzer_name'] ?? '') : '',
                'api'         => $api,
                'typ'         => $z['aktion'] === 'ki_bild' ? 'bild' : 'text',
                'funktion'    => self::funktion($z['aktion'], $d, (string) ($z['modell_stufe'] ?? '')),
                'titel'       => $titel,
                'suchtext'    => $z['aktion'] === 'zusammenfassung' ? '' : (string) ($z['prompt'] ?? ''),
                'vk_cent'     => $vk,
                'kostenfrei'  => $kostenfrei,
                'fehler'      => ($z['ergebnis'] ?? 'ok') !== 'ok',
                'link'        => $z['aktion'] === 'zusammenfassung' ? ($z['schnappschuss_nachher'] ? '/verlauf?s=' . (int) $z['schnappschuss_nachher'] : null) : ($z['lauf_id'] ? '/ki?lauf=' . rawurlencode((string) $z['lauf_id']) : null),
                'bilder'      => (int) ($d['bilder'] ?? 0),
            ];
        }
        if ($mitKostenfrei) { // Fehlgeschlagene und abgebrochene Aufträge stehen nur in ki_laeufe und kosten nichts
            $laeufe = $db->table('ki_laeufe')->select('id, art, status, stufe, akteur_name, akteur_typ, akteur_id, zugang_id, SUBSTRING(prompt, 1, 200) AS prompt, beendet_am, created_at')
                ->where('webseite_id', $webseiteId)->whereIn('status', ['fehler', 'abgebrochen'])->where('COALESCE(beendet_am, created_at) >=', $von->toDateTimeString())->where('COALESCE(beendet_am, created_at) <', $bis->toDateTimeString())
                ->orderBy('id', 'DESC')->limit(1000)->get()->getResultArray();
            foreach ($laeufe as $l) {
                $api = $l['akteur_typ'] === 'api_zugang' || $l['zugang_id'] !== null;
                $liste[] = [
                    'id' => 0, 'zeit' => (string) ($l['beendet_am'] ?? $l['created_at']), 'benutzer_id' => $api ? null : $l['akteur_id'], 'zugang_id' => $l['zugang_id'],
                    'benutzer' => (string) $l['akteur_name'], 'person' => '', 'api' => $api, 'typ' => $l['art'] === 'bild' ? 'bild' : 'text',
                    'funktion' => ($l['art'] === 'bild' ? 'Bild' : 'KI-Assistent') . ($l['status'] === 'abgebrochen' ? ' · abgebrochen' : ' · fehlgeschlagen'),
                    'titel' => Format::kuerzen(trim((string) ($l['prompt'] ?? '')) ?: 'KI-Auftrag', 60), 'suchtext' => (string) ($l['prompt'] ?? ''),
                    'vk_cent' => 0.0, 'kostenfrei' => true, 'fehler' => true, 'link' => '/ki?lauf=' . rawurlencode((string) $l['id']), 'bilder' => 0,
                ];
            }
            usort($liste, static fn ($a, $b) => strcmp($b['zeit'], $a['zeit']));
        }

        return $liste;
    }

    private static function funktion(string $aktion, array $d, string $stufe): string
    {
        if ($aktion === 'zusammenfassung') {
            return 'Zusammenfassung · kostenfrei';
        }
        if ($aktion === 'ki_bild') {
            $a = (string) ($d['aktion'] ?? 'erzeugen');

            return match ($a) { 'bearbeiten' => 'Bild bearbeiten', 'ableiten' => 'Bild ableiten', default => 'Bild erzeugen' };
        }
        $modus = (string) ($d['modus'] ?? 'bearbeiten');
        $name  = match ($modus) { 'fragen' => 'KI-Assistent · Frage', 'inspektor' => 'KI-Assistent · Inspektor', default => 'KI-Assistent' };

        return $name . ($stufe === 'gruendlich' ? ' · gründlich' : '');
    }

    /** Technische Verbrauchsdaten eines Monats (§58): nur Zähler, keine Einkaufspreise oder Faktoren */
    public static function technik(int $webseiteId, Time $von, Time $bis): array
    {
        $db = db_connect();
        $s  = $db->table('log')->select("COUNT(*) AS n, SUM(kosten_vk_cent > 0) AS kostenpflichtig, COALESCE(SUM(token_ein),0) AS ein, COALESCE(SUM(token_aus),0) AS aus, COALESCE(SUM(token_cache),0) AS cache_lesen,
                COALESCE(SUM(JSON_EXTRACT(details, '$.cache_geschrieben')),0) AS cache_schreiben, COALESCE(SUM(JSON_EXTRACT(details, '$.suchen')),0) AS suchen,
                COALESCE(SUM(CASE WHEN aktion = 'ki_lauf' THEN JSON_EXTRACT(details, '$.bilder') ELSE 0 END),0) AS bilder_im_lauf,
                SUM(aktion = 'ki_bild' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(details, '$.aktion')), 'erzeugen') = 'erzeugen') AS bild_erzeugt,
                SUM(aktion = 'ki_bild' AND JSON_UNQUOTE(JSON_EXTRACT(details, '$.aktion')) IN ('bearbeiten', 'ableiten')) AS bild_bearbeitet,
                COALESCE(SUM(CASE WHEN aktion = 'ki_bild' THEN JSON_EXTRACT(details, '$.bilder') ELSE 0 END),0) AS bild_dateien,
                COALESCE(SUM(kosten_vk_cent),0) AS vk, COALESCE(SUM(dauer_s),0) AS dauer")
            ->where('webseite_id', $webseiteId)->whereIn('aktion', self::KOSTENPFLICHTIG)->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString())->get()->getRowArray();
        $modelle = array_column($db->table('log')->select('modell, COUNT(*) AS n')->where('webseite_id', $webseiteId)->whereIn('aktion', self::KOSTENPFLICHTIG)->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString())
            ->where('modell IS NOT NULL')->groupBy('modell')->orderBy('n', 'DESC')->get()->getResultArray(), 'n', 'modell');
        $fehl = $db->table('ki_laeufe')->where('webseite_id', $webseiteId)->whereIn('status', ['fehler', 'abgebrochen'])->where('COALESCE(beendet_am, created_at) >=', $von->toDateTimeString())->where('COALESCE(beendet_am, created_at) <', $bis->toDateTimeString())->countAllResults();
        $zsf  = $db->table('log')->where('webseite_id', $webseiteId)->where('aktion', 'zusammenfassung')->where('zeit >=', $von->toDateTimeString())->where('zeit <', $bis->toDateTimeString())->countAllResults();
        $kp   = (int) ($s['kostenpflichtig'] ?? 0);

        return [
            'auftraege'       => (int) ($s['n'] ?? 0),
            'kostenpflichtig' => $kp,
            'token_ein'       => (int) ($s['ein'] ?? 0),
            'token_aus'       => (int) ($s['aus'] ?? 0),
            'cache_lesen'     => (int) ($s['cache_lesen'] ?? 0),
            'cache_schreiben' => (int) ($s['cache_schreiben'] ?? 0),
            'token_gesamt'    => (int) ($s['ein'] ?? 0) + (int) ($s['aus'] ?? 0) + (int) ($s['cache_lesen'] ?? 0) + (int) ($s['cache_schreiben'] ?? 0),
            'suchen'          => (int) ($s['suchen'] ?? 0),
            'bild_erzeugt'    => (int) ($s['bild_erzeugt'] ?? 0) + (int) ($s['bilder_im_lauf'] ?? 0),
            'bild_bearbeitet' => (int) ($s['bild_bearbeitet'] ?? 0),
            'bild_dateien'    => (int) ($s['bild_dateien'] ?? 0) + (int) ($s['bilder_im_lauf'] ?? 0),
            'schnitt_cent'    => $kp > 0 ? round((float) $s['vk'] / $kp, 4) : null,
            'dauer_s'         => (int) ($s['dauer'] ?? 0),
            'modelle'         => $modelle,
            'fehlgeschlagen'  => $fehl,
            'zusammenfassungen' => $zsf,
        ];
    }

    /** Stand des Monatslimits in Darstellungsform (§54); unbegrenzt → prozent null */
    public static function limit(array $webseite): array
    {
        $s = Kosten::limitStand($webseite);
        $prozent = $s['limit'] === null ? null : ($s['limit'] > 0 ? round($s['verbraucht'] / $s['limit'] * 100, 2) : ($s['verbraucht'] > 0 ? 100.0 : 0.0));

        return $s + ['prozent' => $prozent, 'stufe' => $prozent === null ? '' : ($prozent >= 90 ? 'rot' : ($prozent >= 75 ? 'orange' : 'tuerkis'))];
    }

    // ---- CSV (§59) ----

    /** CSV-Text mit BOM, Semikolon, deutschem Dezimaltrenner, Formel-Schutz */
    public static function csv(array $kopf, array $zeilen): string
    {
        $aus = "\xEF\xBB\xBF" . self::csvZeile($kopf);
        foreach ($zeilen as $z) {
            $aus .= self::csvZeile($z);
        }

        return $aus;
    }

    private static function csvZeile(array $felder): string
    {
        $t = [];
        foreach ($felder as $f) {
            if (is_float($f)) {
                $f = number_format($f, 4, ',', '');
            } elseif (is_int($f)) {
                $f = (string) $f;
            } else {
                $f = (string) $f;
                if ($f !== '' && (str_contains('=+-@', $f[0]) || $f[0] === "\t" || $f[0] === "\r")) {
                    $f = "'" . $f; // Formel-Injektion verhindern
                }
            }
            $t[] = '"' . str_replace('"', '""', str_replace(["\r\n", "\r", "\n"], ' ', $f)) . '"';
        }

        return implode(';', $t) . "\r\n";
    }

    private static function tag(?string $s): ?string
    {
        return $s !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
    }
}
