<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * KI-Anbindung. Schlüssel und Modelle kommen aus der .env (ki.anthropic.key usw.), Preise stehen hier.
 * Preise in US-Dollar je Million Token (Stand 19.12.2026, Quelle: Anthropic-Preisliste); Umrechnung mit kurs.usd.
 */
class Ki extends BaseConfig
{
    public array $anthropic = [
        'key'              => '',
        'modellStandard'   => 'claude-sonnet-5-5',
        'modellGruendlich' => 'claude-opus-5-5',
        'modellZusammenfassung' => 'claude-haiku-5-5', // Verlaufs-Zusammenfassungen, Betreiberkosten (20.12.2026)
    ];

    public array $ionos = [
        'key'          => '',
        'baseURL'      => 'https://openai.inference.de-txl.ionos.com/v1',
        'bildStandard' => 'black-forest-labs/FLUX.2-klein-4B',
        'bildGruendlich' => '',
    ];

    /** Wechselkurs: 1 USD = kurs.usd EUR */
    public array $kurs = ['usd' => 0.92, 'stand' => '2026-12-19'];

    /** @var array<string, array{ein: float, aus: float, cache_lesen: float, cache_schreiben: float}> USD je MTok */
    public array $preise = [
        'claude-sonnet-5-5' => ['ein' => 2.0, 'aus' => 10.0, 'cache_lesen' => 0.10, 'cache_schreiben' => 2.50],
        'claude-opus-5-5'   => ['ein' => 4.0, 'aus' => 20.0, 'cache_lesen' => 0.20, 'cache_schreiben' => 5.00],
        'claude-haiku-5-5'  => ['ein' => 1.0, 'aus' => 5.0,  'cache_lesen' => 0.10, 'cache_schreiben' => 1.25],
    ];

    /**
     * Bildpreise in Euro-Cent (IONOS rechnet in Euro). FLUX.2 klein je Megapixel (erstes MP voll), FLUX.1 schnell je Bild.
     * Stand 19.12.2026 laut Vertrag 13.1; bei Änderung der IONOS-Preisliste hier nachziehen.
     */
    public array $bildPreise = [
        'black-forest-labs/FLUX.2-klein-4B' => ['cent_je_mp' => 1.3, 'cent_je_weiterem_mp' => 0.1],
        'black-forest-labs/FLUX.1-schnell'  => ['cent_je_bild' => 2.9],
    ];

    /** Grenzen je Lauf */
    /**
     * Internetzugriff des Modells (Stefan, 20.12.2026: „die ki soll vollständig auf das internet zugreifen
     * dürfen“): Websuche und Seitenabruf laufen als Server-Werkzeuge bei Anthropic, nicht auf diesem
     * Server – das Modell erreicht damit weder das System noch die Dateien anderer Webseiten.
     */
    public array $internet = ['an' => true, 'maxSuchen' => 15, 'maxAbrufe' => 15];

    /** Größte Mediendatei, die medium_herunterladen übernimmt (Bytes) */
    public int $maxMediumBytes = 30 * 1024 * 1024;

    /**
     * Website-Übernahme (webseite_uebernehmen, Stefan 22.12.2026): Grenzen je Lauf. maxBytes und maxDateien
     * entsprechen den Paketgrenzen des Arbeitsstands (Vertrag 3.2); maxSekunden liegt unter maxSekunden des Laufs.
     */
    /**
     * Browser-Sonde für vorschau_ansehen (22.12.2026): Playwright/Chromium unter /opt/skaldwerk/sonde (infra/skripte/sonde-einrichten.sh),
     * HOME muss im Sandkasten des KI-Workers schreibbar sein. maxJeLauf begrenzt die Aufnahmen je KI-Lauf (je Aufnahme etwa 1 Cent Eingabe).
     */
    public array $sonde = [
        'python'    => '/opt/skaldwerk/sonde/venv/bin/python',
        'skript'    => '/opt/skaldwerk/sonde/aufnahme.py',
        'mitschnitt' => '/opt/skaldwerk/sonde/mitschnitt.py',
        'vergleich' => '/opt/skaldwerk/sonde/vergleich.py',
        'browsers'  => '/opt/skaldwerk/sonde/browsers',
        'home'      => '/var/lib/skaldwerk/sonde',
        'sekunden'  => 40,
        'maxJeLauf' => 8,
        'desktop'   => [1366, 900],
        'mobil'     => [390, 844],
        'aufbewahrungTage' => 90, // aufbewahrte Aufnahmen im Lauf-Protokoll; danach löscht spark aufraeumen die Bilddateien, der Eintrag bleibt
    ];

    public array $uebernahme = ['maxSeiten' => 500, 'maxDateien' => 5000, 'maxBytes' => 200 * 1024 * 1024, 'maxDateiBytes' => 100 * 1024 * 1024, 'maxSekunden' => 600,
        // Browser-Mitschnitt (Stufe 2): so viele Seiten je Übernahme zusätzlich in Chromium laden, Zeit je Seite
        'mitschnittSeiten' => 10, 'mitschnittSekunden' => 60];

    /** Websuche kostet extra (USD je 1.000 Suchen); der Seitenabruf nur die Token. Stand 20.12.2026. */
    public float $suchePreisUsdJe1000 = 10.0;

    public int $maxSchritte      = 60;
    public int $maxSekunden      = 900;
    public int $maxTokensAntwort = 16000;
    public int $maxDateiZeichen  = 200000;
}
