<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/** API-Zugänge für KI-Agenten (Vertrag 11): Token, Aktivierung je Tag, Aufräumen. */
final class ApiZugaenge
{
    /** Rechte, die ein Zugang nie bekommt */
    public const NIE = ['stand_einfrieren', 'vorschau_kunde', 'api_zugang'];

    /** Wählbare Berechtigungen mit Erklärung (UI-Auftrag Phase 6, §47) – nur Rechte, die die Bearbeitungs-API tatsächlich prüft */
    public const RECHTE_TEXT = [
        'bearbeiten' => ['Bearbeiten', 'Website-Dateien erstellen und verändern'],
        'hochladen'  => ['Hochladen', 'Bilder und andere unterstützte Dateien übertragen'],
        'ki'         => ['KI verwenden', 'Kostenpflichtige KI-Funktionen nutzen; die Kosten zählen auf das Monatslimit der Website'],
    ];

    /** Unbenutzte Zugänge verschwinden nach so vielen Tagen */
    public const UNBENUTZT_TAGE = 90;

    /** @return array{0: string, 1: string} Token im Klartext (einmalig) und sein Hash */
    public static function tokenErzeugen(): array
    {
        $token = 'sw_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return [$token, hash('sha256', $token)];
    }

    public static function zuToken(string $token): ?array
    {
        if (! str_starts_with($token, 'sw_') || strlen($token) > 80) {
            return null;
        }
        $z = db_connect()->table('api_zugaenge')->where('token_hash', hash('sha256', $token))->where('geloescht_am', null)->get()->getRowArray();

        return $z ?: null;
    }

    public static function aktiv(array $zugang): bool
    {
        return $zugang['aktiv_bis'] !== null && Time::parse($zugang['aktiv_bis'])->isAfter(Time::now());
    }

    /** @return list<string> */
    public static function rechte(array $zugang): array
    {
        return array_values((array) json_decode((string) $zugang['rechte'], true));
    }

    public static function anzeigename(array $zugang): string
    {
        return 'API-Zugang „' . $zugang['bemerkung'] . '“';
    }

    /** Akteur für Logeinträge: die anlegende Person plus der Zugang */
    public static function akteur(array $zugang): array
    {
        return ['id' => $zugang['angelegt_von_id'], 'name' => $zugang['angelegt_von_name'], 'zugang_id' => (int) $zugang['id'], 'zugang_bemerkung' => $zugang['bemerkung']];
    }

    /** Akteur für Schnappschüsse */
    public static function schnappschussAkteur(array $zugang): array
    {
        return ['typ' => 'api_zugang', 'id' => (string) $zugang['id'], 'name' => self::anzeigename($zugang)];
    }

    /**
     * Für heute aktivieren (nur aus dem Editor): erwirbt die Bearbeitungssperre bis Mitternacht und
     * legt eine eigene Vorschau an. Liefert einen Grund, wenn es nicht geht.
     */
    public static function aktivieren(array $zugang, array $webseite, ?string $eigeneSitzungId): ?string
    {
        $db = db_connect();
        $sperre = new Sperre();
        $stand = $sperre->lesen((int) $webseite['id']);
        if ($stand['art'] === 'sitzung' && $stand['inhaber_id'] !== $eigeneSitzungId) {
            return $stand['inhaber'] . ' bearbeitet gerade; erst übernehmen.';
        }
        if ($stand['art'] === 'api_zugang' && $stand['inhaber_id'] !== (string) $zugang['id']) {
            return 'Ein anderer Zugang ist schon aktiv: ' . $stand['inhaber'] . '.';
        }
        if ($db->table('ki_laeufe')->where('webseite_id', $webseite['id'])->whereIn('status', ['wartet', 'laeuft'])->countAllResults() > 0) {
            return 'Ein KI-Auftrag läuft noch; bitte abwarten.';
        }
        $bis = Time::today()->addDays(1)->subSeconds(1);
        if ($eigeneSitzungId !== null) {
            $sperre->freigeben((int) $webseite['id'], 'sitzung', $eigeneSitzungId);
        }
        $sperre->erwerben((int) $webseite['id'], 'api_zugang', (string) $zugang['id'], self::anzeigename($zugang), $bis->toDateTimeString());
        $db->table('api_zugaenge')->where('id', $zugang['id'])->update(['aktiv_bis' => $bis->toDateTimeString()]);
        // Eigene Vorschau des Zugangs, gültig wie die Aktivierung
        $db->table('vorschauen')->where('zugang_id', $zugang['id'])->where('widerrufen_am', null)->update(['widerrufen_am' => Time::now()->toDateTimeString()]);
        $db->table('vorschauen')->insert([
            'webseite_id' => $webseite['id'], 'zufall' => Hostweiche::zufall(), 'art' => 'api', 'zugang_id' => $zugang['id'],
            'ausgegeben_von' => self::anzeigename($zugang), 'gueltig_bis' => $bis->toDateTimeString(), 'created_at' => Time::now()->toDateTimeString(),
        ]);

        return null;
    }

    public static function deaktivieren(array $zugang, array $webseite): void
    {
        $db = db_connect();
        (new Sperre())->freigeben((int) $webseite['id'], 'api_zugang', (string) $zugang['id']);
        $db->table('api_zugaenge')->where('id', $zugang['id'])->update(['aktiv_bis' => null]);
        $db->table('vorschauen')->where('zugang_id', $zugang['id'])->where('widerrufen_am', null)->update(['widerrufen_am' => Time::now()->toDateTimeString()]);
    }

    /** Zugang löschen (Editor oder Verwaltung): deaktivieren, Hash unbrauchbar machen, Logeintrag. */
    public static function loeschen(array $zugang, array $webseite, array $akteur, string $durch): void
    {
        self::deaktivieren($zugang, $webseite);
        db_connect()->table('api_zugaenge')->where('id', $zugang['id'])->update(['geloescht_am' => Time::now()->toDateTimeString(), 'token_hash' => 'geloescht-' . bin2hex(random_bytes(20))]);
        Protokoll::schreiben((int) $webseite['id'], 'api_zugang_geloescht', $akteur, ['zugang_id' => (int) $zugang['id'], 'bemerkung' => $zugang['bemerkung'], 'durch' => $durch]);
    }

    /** Bezeichnung, Berechtigungen und IP-Beschränkung ändern (§49); Token bleibt */
    public static function aendern(array $zugang, array $webseite, array $neu, array $akteur): void
    {
        db_connect()->table('api_zugaenge')->where('id', $zugang['id'])->update(['bemerkung' => $neu['bemerkung'], 'ip_liste' => json_encode($neu['ips']), 'rechte' => json_encode($neu['rechte'])]);
        Protokoll::schreiben((int) $webseite['id'], 'api_zugang_geaendert', $akteur + ['zugang_id' => (int) $zugang['id'], 'zugang_bemerkung' => $neu['bemerkung']], [
            'vorher' => ['bemerkung' => $zugang['bemerkung'], 'rechte' => self::rechte($zugang), 'ip_liste' => (array) json_decode((string) ($zugang['ip_liste'] ?? '[]'), true)],
            'nachher' => ['bemerkung' => $neu['bemerkung'], 'rechte' => $neu['rechte'], 'ip_liste' => $neu['ips']],
        ]);
    }

    /** Token erneuern (§49): altes sofort ungültig; liefert das neue Token im Klartext (einmalig) */
    public static function tokenErneuern(array $zugang, array $webseite, array $akteur): string
    {
        [$token, $hash] = self::tokenErzeugen();
        db_connect()->table('api_zugaenge')->where('id', $zugang['id'])->update(['token_hash' => $hash]);
        Protokoll::schreiben((int) $webseite['id'], 'api_zugang_token_neu', $akteur + ['zugang_id' => (int) $zugang['id'], 'zugang_bemerkung' => $zugang['bemerkung']]);

        return $token;
    }

    /** Anleitung der Bearbeitungs-API (ohne Token abrufbar) – Dokumentationsadresse, sofern keine eigene konfiguriert ist */
    public static function anleitungUrl(): string
    {
        $eigene = (string) (config('Skaldwerk')->dokuUrl ?? '');

        return $eigene !== '' ? $eigene : Hostweiche::url('/api/bearbeitung/v1/anleitung');
    }

    /**
     * „KI-Anweisung kopieren“ (§51): lokal erzeugter Text mit echten Angaben – Projekt, Kennung, Dokumentation,
     * Endpunkt, Authentifizierung (Token getrennt), Berechtigungen, Ziel, Vorgehen. Kein Token, keine erfundenen Funktionen.
     */
    public static function anweisung(array $zugang, array $webseite): string
    {
        $basis  = Hostweiche::url('/api/bearbeitung/v1');
        $rechte = self::rechte($zugang);
        $namen  = array_map(static fn ($r) => self::RECHTE_TEXT[$r][0] ?? $r, $rechte);
        $z = [
            'Projekt: ' . $webseite['name'] . ' (Kennung ' . $webseite['kennung'] . ')',
            'Du bearbeitest die Website „' . $webseite['name'] . '“ über die Skaldwerk-Bearbeitungs-API. Lies zuerst die Dokumentation, sie beschreibt alle Aufrufe und Regeln:',
            'Dokumentation: ' . self::anleitungUrl(),
            'API-Endpunkt: ' . $basis . '/',
            'Authentifizierung: Kopfzeile „Authorization: Bearer <Token>“ bei jedem Aufruf. Das Token erhältst du getrennt von dieser Anweisung; lege es nie in Dateien, URLs oder Antworten ab.',
            'Berechtigungen dieses Zugangs („' . $zugang['bemerkung'] . '“): ' . implode(', ', $namen) . '.',
            'Ziel: [Hier beschreiben, was an der Website geändert werden soll.]',
            'Vorgehen: 1. GET /webseite lesen (Name, Sprache, ob du die Bearbeitung hältst). 2. GET /dateien und die betroffenen Dateien mit GET /dateien/{pfad} lesen. 3. Vor größeren Änderungen POST /schnappschuesse mit Bemerkung. 4. Ändern mit PUT /dateien/{pfad}, POST /dateien/{pfad}/ersetzen, POST /dateien/{pfad}/umbenennen oder DELETE /dateien/{pfad}'
                . (in_array('ki', $rechte, true) ? '; für größere Aufgaben kann POST /ki-laeufe einen KI-Auftrag in Skaldwerk starten' : '') . '. 5. Ergebnis über die Adresse aus GET /vorschau prüfen.',
            'Hinweise: Der Zugang ist nur an Tagen nutzbar, an denen ihn eine Person in Skaldwerk für heute aktiviert hat (Antwort 401 zugang_inaktiv: die Person bitten, den Zugang zu aktivieren). Solange er aktiv ist, hält er die Bearbeitung exklusiv. Jede Änderung wird automatisch im Verlauf festgehalten.',
            'Die Veröffentlichung erfolgt separat durch Menschen über das angebundene Verwaltungssystem.',
        ];

        return implode("\n", $z);
    }

    /** 90 Tage unbenutzt → weg (Vertrag 11.1); läuft im Worker und beim Öffnen der Zugangsseite. */
    public static function aufraeumen(): int
    {
        $db = db_connect();
        $grenze = Time::now()->subDays(self::UNBENUTZT_TAGE)->toDateTimeString();
        $alte = $db->table('api_zugaenge')->where('geloescht_am', null)
            ->groupStart()->where('zuletzt_benutzt <', $grenze)->orGroupStart()->where('zuletzt_benutzt', null)->where('created_at <', $grenze)->groupEnd()->groupEnd()
            ->get()->getResultArray();
        foreach ($alte as $z) {
            $w = $db->table('webseiten')->where('id', $z['webseite_id'])->get()->getRowArray();
            if ($w !== null) {
                self::loeschen($z, $w, ['id' => null, 'name' => 'Skaldwerk'], 'unbenutzt_' . self::UNBENUTZT_TAGE . '_tage');
            }
        }

        return count($alte);
    }

    /** Für Listen in Editor und Verwaltungs-API */
    public static function darstellen(array $z): array
    {
        return [
            'id'            => (int) $z['id'],
            'bemerkung'     => $z['bemerkung'],
            'ip_liste'      => (array) json_decode((string) ($z['ip_liste'] ?? '[]'), true),
            'rechte'        => self::rechte($z),
            'angelegt_von'  => ['id' => $z['angelegt_von_id'], 'name' => $z['angelegt_von_name']],
            'angelegt_am'   => $z['created_at'] === null ? null : Time::parse($z['created_at'])->format(DATE_ATOM),
            'zuletzt_benutzt' => $z['zuletzt_benutzt'] === null ? null : Time::parse($z['zuletzt_benutzt'])->format(DATE_ATOM),
            'aktiv'         => self::aktiv($z),
            'aktiv_bis'     => self::aktiv($z) ? Time::parse($z['aktiv_bis'])->format(DATE_ATOM) : null,
        ];
    }
}
