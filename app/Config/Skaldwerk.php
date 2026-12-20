<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Skaldwerk-Einstellungen. Werte kommen aus der .env (skaldwerk.*), hier stehen nur Standardwerte.
 */
class Skaldwerk extends BaseConfig
{
    /** Domain, unter der Editor- und Vorschauhosts liegen: <kennung>.domain, <zufall>-<kennung>.domain */
    public string $domain = 'skaldwerk.site';

    /** Öffentliche Dokumentation der Bearbeitungs-API für „KI-Anweisung kopieren“ (UI-Auftrag Phase 6, §51); leer = Anleitung des Editor-Hosts */
    public ?string $dokuUrl = 'https://wiki.skit.center/books/skaldwerkpub/page/bearbeitungs-api-fur-ki-agenten';

    /** Eigener Host für beide APIs (Verwaltungs- und Bearbeitungs-API); leer = nur Apex bzw. Editorhost */
    public string $apiHost = 'api.eu01.skaldwerk.online';

    /** Wurzel für Arbeitsstände, Blobs und Pakete (außerhalb von public/) */
    public string $ablage = '/var/lib/skaldwerk';

    /** Toleranz der Signaturzeit in Sekunden (Vertrag 2.2) */
    public int $signaturToleranzS = 60;

    /** Wie lange Nonces gemerkt werden (Vertrag 2.2) */
    public int $nonceMerkenS = 600;

    /** Gültigkeit einer Anmelde-URL in Sekunden (Vertrag 4.1) */
    public int $anmeldeUrlS = 300;

    /** Standard- und Höchstdauer einer Sitzung in Minuten (Vertrag 4.1) */
    public int $sitzungStandardMin = 480;
    public int $sitzungMaxMin = 1440;

    /** Frist nach dem Löschen einer Webseite in Tagen (Vertrag 3) */
    public int $loeschfristTage = 30;

    /** Stände bleiben so lange abrufbar (Vertrag 5.1) */
    public int $staendeTage = 30;

    /** Idempotenz-Antworten werden so lange aufbewahrt (Vertrag 2.3) */
    public int $idempotenzS = 86400;

    /** Höchstzahl API-Aufrufe je Minute je Kid (Vertrag 7) */
    public int $aufrufeJeMinute = 600;
}
