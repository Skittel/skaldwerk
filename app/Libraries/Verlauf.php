<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/**
 * Versionsverlauf (UI-Auftrag Phase 4, 20.12.2026, §24–§36): zentrale Regeln für Kurztitel, Typen, Akteure,
 * Suche und Filter, „Letzte Änderung rückgängig“ und die Auswirkung einer Wiederherstellung. Grundlage bleiben
 * die Schnappschüsse (Manifeste, Blobs, Kennungen) – keine zweite Versionsverwaltung. Kurztitel werden aus
 * vorhandenen Angaben abgeleitet, nichts wird erfunden; die KI-Zusammenfassung liefert seit Phase 4 zusätzlich
 * einen Titel (Spalte titel), ältere Einträge bekommen einen lokal abgeleiteten.
 */
final class Verlauf
{
    public const SEITE = 60;

    /** Typen für Zeitleiste und Filter (§26): Schlüssel → [Bezeichnung, Icon] */
    public const TYPEN = [
        'editor'          => ['Editor', 'editor-stift'],
        'ki'              => ['KI-Assistent', 'ki'],
        'bild'            => ['Bild mit KI erstellt', 'bild'],
        'kibild'          => ['Bild mit KI bearbeitet', 'bild-stift'],
        'bildbearbeitung' => ['Bildbearbeitung', 'bild-stift'],
        'upload'          => ['Datei hochgeladen', 'hochladen'],
        'zip'             => ['ZIP-Import', 'archiv'],
        'wieder'          => ['Wiederherstellung', 'history'],
        'api'             => ['Änderung über API', 'schnittstelle'],
        'stand'           => ['Übergabestand', 'paket'],
        'angelegt'        => ['Projekt erstellt', 'plus'],
        'verwaltung'      => ['Verwaltung', 'paket'],
    ];

    /** Typ eines Eintrags */
    public static function typ(array $s): string
    {
        if (($s['akteur_typ'] ?? '') === 'api_zugang') {
            return 'api';
        }
        $a = (string) ($s['aktion'] ?? '');
        $b = (string) ($s['bemerkung'] ?? '');

        return match (true) {
            $a === 'ki'                                          => 'ki',
            $a === 'ki_bild' && (($s['ki_bild_bearbeitet'] ?? false) || str_starts_with($b, 'KI-Bild bearbeitet')) => 'kibild',
            $a === 'ki_bild'                                     => 'bild',
            str_starts_with($a, 'bild_')                         => 'bildbearbeitung',
            $a === 'hochgeladen' && stripos($b, 'zip') !== false => 'zip',
            $a === 'hochgeladen', $a === 'ersetzt'               => 'upload',
            $a === 'wiederhergestellt'                           => 'wieder',
            $a === 'stand'                                       => 'stand',
            $a === 'angelegt'                                    => 'angelegt',
            $a === 'arbeitsstand_gesetzt'                        => 'verwaltung',
            default                                              => 'editor',
        };
    }

    public static function typName(array $s): string
    {
        return self::TYPEN[self::typ($s)][0];
    }

    public static function ikon(array $s): string
    {
        return self::TYPEN[self::typ($s)][1];
    }

    /**
     * Kurztitel (§27): gespeicherter Titel, sonst lokal aus Aktion und Bemerkung abgeleitet. Höchstens 60 Zeichen,
     * ohne Satzzeichen am Ende, nichts erfunden.
     */
    public static function titel(array $s, bool $kurz = true): string
    {
        $t = trim((string) ($s['titel'] ?? ''));
        if ($t !== '') {
            return self::kuerzen($t, $kurz ? 60 : 200);
        }
        $a = (string) ($s['aktion'] ?? '');
        $b = trim((string) ($s['bemerkung'] ?? ''));
        $pfad = static fn (string $p): string => '/' . ltrim(trim($p), '/');
        $t = match (true) {
            $a === 'ki'                 => 'KI-Auftrag: ' . preg_replace('/^KI:\s*/u', '', $b),
            $a === 'ki_bild'            => (str_starts_with($b, 'KI-Bild bearbeitet') || ($s['ki_bild_bearbeitet'] ?? false) ? 'Bild mit KI bearbeitet: ' : 'Bild mit KI erstellt: ') . preg_replace('/^KI-Bild( bearbeitet)?:\s*/u', '', $b),
            $a === 'datei_geaendert'    => preg_match('/^(.+?) im Editor gespeichert/u', $b, $m) ? $pfad($m[1]) . ' bearbeitet' : ($b ?: 'Datei bearbeitet'),
            $a === 'datei_angelegt'     => preg_match('/^(.+?) als Kopie von (.+)$/u', $b, $m) ? $pfad($m[1]) . ' als Kopie angelegt' : (preg_match('/^(.+?) angelegt/u', $b, $m) ? $pfad($m[1]) . ' angelegt' : ($b ?: 'Datei angelegt')),
            $a === 'datei_geloescht'    => preg_match('/^(.+?) gelöscht/u', $b, $m) ? $pfad($m[1]) . ' gelöscht' : ($b ?: 'Datei gelöscht'),
            $a === 'umbenannt'          => preg_match('/^(.+?) → (.+)$/u', $b, $m) ? $pfad($m[1]) . ' umbenannt in ' . $pfad($m[2]) : ($b ?: 'Umbenannt'),
            $a === 'hochgeladen'        => stripos($b, 'zip') !== false ? 'Arbeitsstand aus ZIP-Datei ersetzt' : (preg_match('/^(\d+) Bild/u', $b, $m) ? ((int) $m[1] === 1 ? '1 Bild hochgeladen' : $m[1] . ' Bilder hochgeladen') : ($b ?: 'Dateien hochgeladen')),
            $a === 'stand'              => preg_match('/^Stand (\d+)(?::\s*(.*))?$/us', $b, $m) ? 'Übergabestand ' . $m[1] . (isset($m[2]) && trim($m[2]) !== '' ? ': ' . trim($m[2]) : '') : ($b ?: 'Übergabestand'),
            $a === 'angelegt'           => 'Projekt erstellt',
            $a === 'wiederhergestellt'  => preg_match('/^(Wiederhergestellt|Letzte Änderung rückgängig gemacht):/u', $b) ? $b : 'Früheren Arbeitsstand wiederhergestellt',
            $a === 'farbe_ersetzt'      => preg_match('/^(Farbe .+? ersetzt)/u', $b, $m) ? $m[1] : ($b ?: 'Farbe ersetzt'),
            $a === 'bild_abgeleitet'    => preg_match('/^(.+?) aus (.+)$/u', $b, $m) ? $pfad($m[1]) . ' aus ' . $pfad($m[2]) . ' abgeleitet' : ($b ?: 'Bild abgeleitet'),
            $a === 'arbeitsstand_gesetzt' => $b !== '' ? $b : 'Arbeitsstand durch die Verwaltung gesetzt',
            $a === 'markiert'           => $b !== '' && $b !== 'Von Hand angelegt' ? $b : 'Merkpunkt',
            default                     => $b !== '' ? $b : ucfirst(str_replace('_', ' ', $a)),
        };

        return self::kuerzen($t, $kurz ? 60 : 300);
    }

    private static function kuerzen(string $t, int $max = 60): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $t));
        $t = rtrim($t, " .:;,!-–");
        if (mb_strlen($t) > $max) {
            $t = rtrim(mb_substr($t, 0, $max - 1), " .:;,") . '…';
        }

        return $t === '' ? 'Änderung' : $t;
    }

    /**
     * Akteur in Anzeigeform (§26): Person; API „API · Bezeichnung · Person“; Verwaltung mit Anzeigename.
     * @param array<int, array> $zugaenge api_zugaenge nach id
     */
    public static function akteur(array $s, array $zugaenge = [], string $verwaltungName = 'Verwaltung'): string
    {
        $typ  = (string) ($s['akteur_typ'] ?? 'sitzung');
        $name = trim((string) ($s['akteur_name'] ?? ''));
        if ($typ === 'api_zugang') {
            $z = $zugaenge[(int) ($s['akteur_id'] ?? 0)] ?? null;
            $bez = $z['bemerkung'] ?? preg_replace('/^API-Zugang\s*„?(.*?)“?$/u', '$1', $name);
            $wer = $z['angelegt_von_name'] ?? '';

            return 'API · ' . ($bez !== '' ? $bez : 'Zugang') . ($wer !== '' ? ' · ' . $wer : '');
        }
        if ($typ === 'verwaltung') {
            return $verwaltungName . ($name !== '' && stripos($name, $verwaltungName) === false ? ' · ' . $name : '');
        }
        if ($typ === 'system') {
            return $name !== '' ? $name : 'Skaldwerk';
        }

        return $name !== '' ? $name : 'Unbekannt';
    }

    /**
     * Alle Einträge einer Webseite (neueste zuerst) mit Unterschied zum jeweils vorigen; Manifeste werden danach
     * verworfen. Höchstens 3000 Einträge.
     * @return list<array> mit Feldern diff{neu,geaendert,geloescht}, anzahl, vorher_id, typ, titel_text, stand (Nummer|null), ki (prompt|null)
     */
    /**
     * Schnappschuss-IDs, die aus einer KI-Bildbearbeitung stammen (K5 §1, zentral für Verlauf, Startseite und Verbrauch):
     * erkannt an ki_laeufe.art = bild mit parameter.aktion = bearbeiten – auch für ältere Einträge, ohne Daten zu ändern.
     *
     * @return array<int, true>
     */
    public static function bildArten(int $webseiteId): array
    {
        $arten = [];
        foreach (db_connect()->table('ki_laeufe')->select('schnappschuss_nachher, parameter')->where('webseite_id', $webseiteId)->where('art', 'bild')->where('schnappschuss_nachher IS NOT NULL')->get()->getResultArray() as $bl) {
            $bp = (array) json_decode((string) $bl['parameter'], true);
            if (($bp['aktion'] ?? '') === 'bearbeiten') {
                $arten[(int) $bl['schnappschuss_nachher']] = true;
            }
        }

        return $arten;
    }

    /** Schnappschuss-Zeilen um ki_bild_bearbeitet ergänzen, damit typ()/titel()/ikon() überall gleich entscheiden */
    public static function anreichern(array $zeilen, int $webseiteId): array
    {
        if ($zeilen === []) {
            return $zeilen;
        }
        $arten = self::bildArten($webseiteId);
        foreach ($zeilen as &$z) {
            $z['ki_bild_bearbeitet'] = isset($arten[(int) ($z['id'] ?? 0)]);
        }
        unset($z);

        return $zeilen;
    }

    public static function laden(int $webseiteId, bool $mitPrompts): array
    {
        $db = db_connect();
        $zeilen = $db->table('schnappschuesse')->where('webseite_id', $webseiteId)->orderBy('id', 'DESC')->limit(3001)->get()->getResultArray();
        $staende = array_column($db->table('staende')->select('schnappschuss_id, nummer')->where('webseite_id', $webseiteId)->get()->getResultArray(), 'nummer', 'schnappschuss_id');
        $bildArten = self::bildArten($webseiteId);
        $prompts = $mitPrompts ? array_column($db->table('ki_laeufe')->select('schnappschuss_nachher, prompt, id')->where('webseite_id', $webseiteId)->where('schnappschuss_nachher IS NOT NULL')->get()->getResultArray(), null, 'schnappschuss_nachher') : [];
        $n = count($zeilen);
        $nachher = null;
        // von alt nach neu: Unterschied zum Vorgänger
        for ($i = $n - 1; $i >= 0; $i--) {
            $m = (array) json_decode((string) $zeilen[$i]['manifest'], true);
            $vorher = isset($zeilen[$i + 1]) ? $zeilen[$i + 1]['_m'] : [];
            $d = Arbeitsstand::unterschied($vorher, $m);
            $zeilen[$i]['_m'] = $m;
            $zeilen[$i]['diff'] = $d;
            $zeilen[$i]['anzahl'] = count($d['neu']) + count($d['geaendert']) + count($d['geloescht']);
            $zeilen[$i]['vorher_id'] = isset($zeilen[$i + 1]) ? (int) $zeilen[$i + 1]['id'] : null;
            if (isset($zeilen[$i + 1])) {
                unset($zeilen[$i + 1]['_m']);
            }
        }
        if ($n > 0) {
            unset($zeilen[0]['_m']);
        }
        foreach ($zeilen as $i => &$z) {
            unset($z['manifest']);
            $z['ki_bild_bearbeitet'] = isset($bildArten[(int) $z['id']]);
            $z['typ'] = self::typ($z);
            $z['titel_text'] = self::titel($z);
            $z['titel_lang'] = self::titel($z, false);
            $z['stand'] = isset($staende[$z['id']]) ? (int) $staende[$z['id']] : null;
            $z['ki'] = isset($prompts[$z['id']]) ? ['prompt' => (string) $prompts[$z['id']]['prompt'], 'lauf' => (string) $prompts[$z['id']]['id']] : null;
            $z['aktuell'] = $i === 0;
        }
        unset($z);

        return array_slice($zeilen, 0, 3000);
    }

    /**
     * Suche und Filter (§28) auf der geladenen Liste.
     * @param array{q?: string, zeitraum?: string, von?: string, bis?: string, benutzer?: string, typ?: string, datei?: string, staende?: string, wieder?: string} $f
     */
    public static function filtern(array $zeilen, array $f): array
    {
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $zeitraum = (string) ($f['zeitraum'] ?? '');
        $ab = null;
        $bisZeit = null;
        if ($zeitraum === 'heute') {
            $ab = Time::today();
        } elseif ($zeitraum === '7' || $zeitraum === '30') {
            $ab = Time::today()->subDays((int) $zeitraum - 1);
        } elseif ($zeitraum === 'eigen') {
            try {
                $ab = ($f['von'] ?? '') !== '' ? Time::parse((string) $f['von']) : null;
                $bisZeit = ($f['bis'] ?? '') !== '' ? Time::parse((string) $f['bis'])->addDays(1) : null;
            } catch (\Throwable) {
                $ab = null;
                $bisZeit = null;
            }
        }
        $benutzer = trim((string) ($f['benutzer'] ?? ''));
        $typ = trim((string) ($f['typ'] ?? ''));
        $datei = mb_strtolower(trim((string) ($f['datei'] ?? '')));
        $nurStaende = ($f['staende'] ?? '') === '1';
        $nurWieder = ($f['wieder'] ?? '') === '1';

        return array_values(array_filter($zeilen, static function (array $z) use ($q, $ab, $bisZeit, $benutzer, $typ, $datei, $nurStaende, $nurWieder): bool {
            if ($ab !== null && Time::parse($z['zeit'])->isBefore($ab)) {
                return false;
            }
            if ($bisZeit !== null && ! Time::parse($z['zeit'])->isBefore($bisZeit)) {
                return false;
            }
            if ($benutzer !== '' && (string) $z['akteur_name'] !== $benutzer) {
                return false;
            }
            if ($typ !== '' && $z['typ'] !== $typ) {
                return false;
            }
            if ($nurStaende && $z['stand'] === null) {
                return false;
            }
            if ($nurWieder && $z['aktion'] !== 'wiederhergestellt') {
                return false;
            }
            $alle = array_merge($z['diff']['neu'], $z['diff']['geaendert'], $z['diff']['geloescht']);
            if ($datei !== '' && ! array_filter($alle, static fn ($p) => str_contains(mb_strtolower($p), $datei))) {
                return false;
            }
            if ($q !== '') {
                $heu = mb_strtolower(implode("\n", array_filter([$z['titel_text'], $z['bemerkung'], $z['zusammenfassung'], $z['kennung'], $z['akteur_name'], $z['ki']['prompt'] ?? '', implode("\n", $alle), $z['stand'] !== null ? 'stand ' . $z['stand'] : ''])));
                foreach (preg_split('/\s+/u', $q) ?: [] as $wort) {
                    if ($wort !== '' && ! str_contains($heu, $wort)) {
                        return false;
                    }
                }
            }

            return true;
        }));
    }

    /**
     * „Letzte Änderung rückgängig machen“ (§32): der neueste Eintrag mit Dateiänderung; technische Einträge ohne
     * Dateiänderung werden übersprungen. Liefert [eintrag, vorherEintrag] oder null.
     */
    public static function rueckgaengig(array $zeilen): ?array
    {
        foreach ($zeilen as $i => $z) {
            if ($z['anzahl'] > 0) {
                return isset($zeilen[$i + 1]) ? [$z, $zeilen[$i + 1]] : null;
            }
        }

        return null;
    }

    /**
     * Auswirkung einer Wiederherstellung (§33, §34) gegenüber dem aktuellen Arbeitsstand.
     * @param array<string, array{sha256: string, bytes: int}> $ziel   Manifest des wiederherzustellenden Stands
     * @param array<string, array{sha256: string, bytes: int}> $arbeit Manifest des aktuellen Arbeitsstands
     * @param string[]|null $pfade nur diese Dateien (Teilwiederherstellung) – null = alles
     */
    public static function auswirkung(array $ziel, array $arbeit, ?array $pfade = null): array
    {
        $erg = ['geaendert' => [], 'wiederhergestellt' => [], 'entfernt' => [], 'unveraendert' => [], 'hinweise' => []];
        $alle = $pfade ?? array_values(array_unique(array_merge(array_keys($ziel), array_keys($arbeit))));
        sort($alle);
        foreach ($alle as $p) {
            $z = $ziel[$p] ?? null;
            $a = $arbeit[$p] ?? null;
            if ($z !== null && $a !== null) {
                $erg[$z['sha256'] === $a['sha256'] ? 'unveraendert' : 'geaendert'][] = $p;
            } elseif ($z !== null) {
                $erg['wiederhergestellt'][] = $p;
            } elseif ($a !== null) {
                $erg['entfernt'][] = $p;
            }
        }
        // Abhängigkeiten (§34): Begleit-JSON zu Bildern, eingebundene Teile und Stylesheets, die nach der Wiederherstellung fehlen würden
        if ($pfade !== null) {
            $nachher = $arbeit;
            foreach ($pfade as $p) {
                if (isset($ziel[$p])) {
                    $nachher[$p] = $ziel[$p];
                } else {
                    unset($nachher[$p]);
                }
            }
            foreach ($pfade as $p) {
                if (Dateien::istBild($p)) {
                    $json = preg_replace('/\.[a-z0-9]+$/i', '.json', $p);
                    if ($json !== $p && isset($ziel[$json]) && ! in_array($json, $pfade, true) && (($arbeit[$json]['sha256'] ?? '') !== $ziel[$json]['sha256'])) {
                        $erg['hinweise'][] = 'Zu /' . $p . ' gehört die Begleitdatei /' . $json . ' (Bildangaben); sie wird mit wiederhergestellt, damit beide zusammenpassen.';
                        $erg['begleit'][] = $json;
                    }
                }
                if (Einbinden::istHtml($p) && isset($ziel[$p])) {
                    $inhalt = Vergleich::blob($ziel[$p]['sha256']) ?? '';
                    $ordner = str_contains($p, '/') ? substr($p, 0, strrpos($p, '/')) : '';
                    if (preg_match_all('#<!--\s*\#include\s+(?:file|virtual)\s*=\s*"([^"\n]{1,200})"\s*-->#i', $inhalt, $m)) {
                        foreach (array_unique($m[1]) as $inc) {
                            $zielPfad = Einbinden::zielPfad($inc, $ordner);
                            if ($zielPfad !== null && ! isset($nachher[$zielPfad])) {
                                $erg['hinweise'][] = '/' . $p . ' bindet /' . $zielPfad . ' ein; diese Datei gibt es nach der Wiederherstellung nicht.';
                            }
                        }
                    }
                    if (preg_match_all('#(?:href|src)\s*=\s*["\']([^"\':#?]+\.(?:css|js|png|jpe?g|webp|gif|svg|avif))["\']#i', $inhalt, $m)) {
                        foreach (array_unique($m[1]) as $ref) {
                            if (preg_match('#^(?:https?:)?//#i', $ref)) {
                                continue;
                            }
                            $r = Einbinden::zielPfad($ref, $ordner);
                            if ($r !== null && ! isset($nachher[$r])) {
                                $erg['hinweise'][] = '/' . $p . ' verweist auf /' . $r . '; diese Datei gibt es nach der Wiederherstellung nicht.';
                            }
                        }
                    }
                }
            }
        }
        $erg['hinweise'] = array_values(array_unique($erg['hinweise']));
        $erg['begleit'] = array_values(array_unique($erg['begleit'] ?? []));

        return $erg;
    }

    /** Supportinformationen (§36): keine Token, keine Adressen, keine Aufträge */
    public static function supportText(array $webseite, array $s, string $akteur, string $sprache = 'de'): string
    {
        $alle = array_merge($s['diff']['neu'] ?? [], $s['diff']['geaendert'] ?? [], $s['diff']['geloescht'] ?? []);
        $version = is_file(ROOTPATH . 'VERSION') ? trim((string) file_get_contents(ROOTPATH . 'VERSION')) : 'unbekannt';
        $zeilen = [
            'Projekt: ' . $webseite['name'],
            'Projektkennung: ' . $webseite['kennung'],
            'Versionskennung: ' . $s['kennung'],
            'Zeitpunkt: ' . Format::datum($s['zeit'], true, $sprache),
            'Bearbeiter: ' . $akteur,
            'Änderungsart: ' . self::typName($s) . ' (' . $s['aktion'] . ')',
            'Betroffene Dateien: ' . ($alle === [] ? 'keine' : implode(', ', array_map(static fn ($p) => '/' . $p, array_slice($alle, 0, 30))) . (count($alle) > 30 ? ' und ' . (count($alle) - 30) . ' weitere' : '')),
            'Skaldwerk-Version: ' . $version,
        ];

        return implode("\n", $zeilen);
    }
}
