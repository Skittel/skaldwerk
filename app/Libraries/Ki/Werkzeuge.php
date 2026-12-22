<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use App\Libraries\Arbeitsstand;
use App\Libraries\Bild\Bilder;
use App\Libraries\Dateien;
use App\Libraries\Sonde;
use App\Libraries\Uebernahme;
use RuntimeException;

/** Dateiwerkzeuge für das Textmodell: arbeiten ausschließlich im Arbeitsordner der Webseite. */
final class Werkzeuge
{
    /** @var array<string, true> geänderte Pfade */
    public array $geaendert = [];
    public int $aufrufe = 0;

    private Dateien $dateien;
    private ?Bilder $bilder = null;
    /** @var callable|null fn(float $ekCent, string $was): void */
    private $kostenMelden;
    public string $bildStufe = 'standard';

    /** Herkunft heruntergeladener Medien: Pfad → URL (für das Protokoll) */
    public array $quellen = [];

    /** Lesende Werkzeuge – im Fragenmodus (Auftrag 20.12.2026, §19) die einzigen */
    public const LESEND = ['dateien_auflisten', 'datei_lesen', 'bild_ansehen', 'vorschau_ansehen', 'vorschau_vergleichen'];
    /** Fragenmodus: kein schreibendes Werkzeug wird ausgeführt, auch wenn das Modell es versucht */
    public bool $nurLesen = false;
    /** Änderungsumfang (§20): erlaubte Pfade relativ zur Wurzel, null = ganzes Projekt */
    public ?array $schreibbar = null;
    /** Abgewiesene Schreibversuche außerhalb des Umfangs: Pfad → Werkzeug */
    public array $abgewiesen = [];

    /** Wer den Lauf ausgelöst hat (für Schnappschüsse der Website-Übernahme) */
    public array $akteur = ['typ' => 'system', 'id' => '', 'name' => 'KI'];

    /** @var callable|null fn(string $meldung): void – Zwischenstand lang laufender Werkzeuge */
    public $fortschrittMelden;

    /** @var callable|null fn(): bool – true, wenn der Lauf abgebrochen werden soll */
    public $abbruchPruefen;

    /** Kennung des KI-Laufs (für die KI-Vorschau und das Protokoll) */
    public ?string $laufId = null;
    /** Bildschirmaufnahmen in diesem Lauf (vorschau_ansehen, vorschau_vergleichen) */
    public int $aufnahmen = 0;

    /** Aufbewahrte Aufnahmen für das Lauf-Protokoll (22.12.2026): nummer, art, seite, ansicht, scroll, original, abweichung, bytes */
    public array $aufnahmenListe = [];
    /** Vorschaueintrag (art ki) für die Sonde – wird am Laufende widerrufen */
    private ?array $kiVorschau = null;

    public function __construct(private Arbeitsstand $arbeit, private array $webseite = [], ?callable $kostenMelden = null)
    {
        $this->dateien = new Dateien($arbeit);
        $this->kostenMelden = $kostenMelden;
        if ($webseite !== []) {
            $this->bilder = new Bilder($arbeit, $webseite);
        }
    }

    /** Werkzeugdefinitionen im SDK-Format (camelCase inputSchema) */
    public static function definitionen(bool $nurLesen = false): array
    {
        $pfad = ['type' => 'string', 'description' => 'Pfad relativ zur Wurzel der Webseite, z. B. "index.html" oder "css/stil.css". Kein führender Schrägstrich, kein "..".'];

        $alle = [
            ['name' => 'dateien_auflisten', 'description' => 'Listet alle Dateien der Webseite mit Größe in Bytes.', 'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'required' => []]],
            ['name' => 'datei_lesen', 'description' => 'Liest eine Textdatei vollständig. Für Bilder und andere Binärdateien kommt nur Typ und Größe zurück.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad], 'required' => ['pfad']]],
            ['name' => 'datei_schreiben', 'description' => 'Legt eine Textdatei an oder ersetzt ihren gesamten Inhalt. Für kleine Änderungen an großen Dateien lieber datei_ersetzen verwenden.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad, 'inhalt' => ['type' => 'string', 'description' => 'Vollständiger neuer Inhalt']], 'required' => ['pfad', 'inhalt']]],
            ['name' => 'datei_ersetzen', 'description' => 'Ersetzt in einer Textdatei genau ein Vorkommen von "alt" durch "neu". "alt" muss exakt und eindeutig vorkommen (mit Einrückung).', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad, 'alt' => ['type' => 'string'], 'neu' => ['type' => 'string']], 'required' => ['pfad', 'alt', 'neu']]],
            ['name' => 'datei_umbenennen', 'description' => 'Benennt eine Datei oder einen Ordner um oder verschiebt sie.', 'inputSchema' => ['type' => 'object', 'properties' => ['von' => $pfad, 'nach' => $pfad], 'required' => ['von', 'nach']]],
            ['name' => 'datei_loeschen', 'description' => 'Löscht eine Datei oder einen Ordner samt Inhalt.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad], 'required' => ['pfad']]],
            ['name' => 'bild_erzeugen', 'description' => 'Erzeugt ein Foto oder eine Grafik mit einem Bildmodell und speichert es als WebP unter bilder/<dateiname>.webp. Der Prompt beschreibt Motiv, Stil, Licht und Stimmung auf Englisch oder Deutsch; kein Text im Bild verlangen. Kostet etwa 1–2 Cent je Bild.', 'inputSchema' => ['type' => 'object', 'properties' => ['prompt' => ['type' => 'string'], 'format' => ['type' => 'string', 'enum' => ['quer', 'hoch', 'quadrat', 'banner'], 'description' => 'quer 16:9 (1280×720), hoch 3:4 (768×1024), quadrat (1024×1024), banner 3:1 (1536×512)'], 'dateiname' => ['type' => 'string', 'description' => 'Name ohne Endung, z. B. "titelbild-cafe"']], 'required' => ['prompt', 'format', 'dateiname']]],
            ['name' => 'bild_bearbeiten', 'description' => 'Verändert ein vorhandenes Bild nach einer Anweisung (z. B. "Himmel blauer", "Person entfernen"). Ergebnis ersetzt das Bild als WebP.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad, 'anweisung' => ['type' => 'string']], 'required' => ['pfad', 'anweisung']]],
            ['name' => 'medium_herunterladen', 'description' => 'Lädt ein öffentlich erreichbares Bild, Video, Audio, PDF oder eine Schriftdatei von einer http(s)-Adresse in die Webseite – etwa von der bisherigen Webseite des Kunden. Keine HTML-Seiten (dafür web_fetch). Ob ein Medium verwendet werden darf, entscheidet die Person, die den Auftrag gibt.', 'inputSchema' => ['type' => 'object', 'properties' => ['url' => ['type' => 'string', 'description' => 'Vollständige Adresse der Datei'], 'pfad' => ['type' => 'string', 'description' => 'Zielpfad in der Webseite, z. B. bilder/logo.png; fehlt die Endung, wird sie aus dem Dateityp ergänzt']], 'required' => ['url', 'pfad']]],
            ['name' => 'bild_ansehen', 'description' => 'Zeigt dir ein Bild der Webseite, damit du es beschreiben (Alt-Text) oder prüfen kannst.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad], 'required' => ['pfad']]],
            ['name' => 'vorschau_ansehen', 'description' => 'Zeigt dir eine Seite der Webseite so, wie der Browser sie gerade darstellt (Bildschirmaufnahme des aktuellen Arbeitsstands, mit CSS, Schriften, Bildern und JavaScript). Damit prüfst du dein Ergebnis selbst: Desktop oder Mobil, oben oder an einer Scrollposition. Du bekommst dazu Titel, Seitenhöhe und Fehler der Browserkonsole. Kostet etwa 1 Cent je Aufnahme; begrenzt je Lauf.', 'inputSchema' => ['type' => 'object', 'properties' => [
                'seite'   => ['type' => 'string', 'description' => 'HTML-Seite relativ zur Wurzel, Standard index.html'],
                'ansicht' => ['type' => 'string', 'enum' => ['desktop', 'mobil'], 'description' => 'desktop (1366×900, Standard) oder mobil (390×844, Smartphone)'],
                'scroll'  => ['type' => 'integer', 'description' => 'Scrollposition in Pixeln von oben, Standard 0; für weiter unten liegende Bereiche (die Seitenhöhe steht in der Antwort)'],
            ], 'required' => []]],
            ['name' => 'vorschau_vergleichen', 'description' => 'Vergleicht eine Seite der Kopie mit ihrem Original im Browser: Kennzahlen (Titel, Schriften, Bilder, Stylesheets, CSS-Regeln, Webfonts, Seitenhöhe) und Pixelvergleich, dazu ein Bild (links Original, rechts Kopie, Abweichungen rot). Nach einer Website-Übernahme damit prüfen, ob die Kopie dem Original gleicht. Abweichungen durch Video, Karussell oder Animation sind normal; große Flächen, andere Schriften oder fehlende Bilder nicht. Kostet etwa 1–2 Cent; zählt zu den Aufnahmen je Lauf.', 'inputSchema' => ['type' => 'object', 'properties' => [
                'original' => ['type' => 'string', 'description' => 'Adresse der Originalseite, z. B. https://www.beispiel.de/ueber-uns/'],
                'seite'    => ['type' => 'string', 'description' => 'Zugehörige Seite der Kopie relativ zur Wurzel, Standard index.html'],
                'ansicht'  => ['type' => 'string', 'enum' => ['desktop', 'mobil'], 'description' => 'desktop (Standard) oder mobil'],
                'scroll'   => ['type' => 'integer', 'description' => 'Scrollposition in Pixeln von oben, Standard 0'],
            ], 'required' => ['original']]],
            ['name' => 'webseite_uebernehmen', 'description' => 'Kopiert eine bestehende Website (beliebiges CMS) so, wie der Browser sie bekommt: HTML, CSS, JavaScript, Bilder, Schriften und Dokumente, unverändert und vollständig – die einzige richtige Methode, wenn eine Kopie, Übernahme oder ein Umzug einer vorhandenen Website verlangt ist. Verweise auf übernommene Dateien werden auf die Kopie umgeschrieben, absolute Adressen der eigenen Website in JavaScript werden wurzelrelativ (/pfad), alles andere bleibt wörtlich. Formulare und andere Server-Funktionen bleiben Anzeige ohne Funktion (statische Kopie). Fremde CSS, Schriften und Bilder landen unter extern/<host>/, fremde Skripte bleiben extern. Läuft ohne Modellaufrufe und ohne Abruflimit; „website“ kann Minuten dauern. Ergebnis ist ein Bericht mit Zahlen, nicht übernommenen Adressen und Fehlern. Ob die Website übernommen werden darf, entscheidet die Person, die den Auftrag gibt (meist ihre eigene Website beim Umzug); die Quelle wird im Protokoll vermerkt.', 'inputSchema' => ['type' => 'object', 'properties' => [
                'url'        => ['type' => 'string', 'description' => 'Adresse der Startseite, z. B. https://www.beispiel.de/'],
                'umfang'     => ['type' => 'string', 'enum' => ['seite', 'website'], 'description' => 'seite: nur diese eine Seite mit allem, was sie braucht (Standard); website: alle verlinkten Seiten derselben Website bis max_seiten'],
                'max_seiten' => ['type' => 'integer', 'description' => 'Höchstzahl Seiten bei umfang=website (Standard 200)'],
                'ersetzen'   => ['type' => 'boolean', 'description' => 'true (Standard): bisherigen Arbeitsstand vorher sichern und leeren, damit die Kopie exakt ist; false: Dateien hinzufügen'],
                'browser'    => ['type' => 'boolean', 'description' => 'true (Standard): jede Seite zusätzlich in einem echten Browser laden und durchscrollen, damit auch Dateien mitkommen, die erst JavaScript nachlädt (Lazy-Loading, per Skript eingebundene Stylesheets, Schriften, Bilder); false: nur, was im HTML und CSS steht'],
            ], 'required' => ['url']]],
        ];

        return $nurLesen ? array_values(array_filter($alle, static fn (array $d): bool => in_array($d['name'], self::LESEND, true))) : $alle;
    }

    /**
     * Pfade, die ein schreibendes Werkzeug anlegen, ändern oder löschen würde (für die Umfangsprüfung).
     * @return string[]
     */
    private function schreibziele(string $name, array $input): array
    {
        return match ($name) {
            'datei_schreiben', 'datei_ersetzen', 'datei_loeschen', 'bild_bearbeiten', 'medium_herunterladen' => [$this->pfad((string) ($input['pfad'] ?? ''))],
            'datei_umbenennen' => [$this->pfad((string) ($input['von'] ?? '')), $this->pfad((string) ($input['nach'] ?? ''))],
            'bild_erzeugen'    => ['bilder/' . Bilder::name((string) ($input['dateiname'] ?? '')) . '.webp'],
            default             => [],
        };
    }

    /** Schreibschutz und Änderungsumfang prüfen; liefert die Fehlerantwort für das Modell oder null */
    private function schreibenErlaubt(string $name, array $input): ?array
    {
        if (in_array($name, self::LESEND, true)) {
            return null;
        }
        if ($this->nurLesen) {
            return ['FEHLER: Im Fragenmodus sind keine Änderungen möglich (' . $name . ' steht nicht zur Verfügung). Beschreibe die nötige Änderung in deiner Antwort.', true];
        }
        if ($this->schreibbar === null) {
            return null;
        }
        foreach ($this->schreibziele($name, $input) as $ziel) {
            if (! in_array($ziel, $this->schreibbar, true)) {
                $this->abgewiesen[$ziel] = $name;

                return ['FEHLER: ' . $ziel . ' liegt außerhalb des gewählten Kontexts und darf in diesem Auftrag nicht geändert oder angelegt werden. Änderbar sind nur: ' . implode(', ', $this->schreibbar) . '. Führe die Änderung nicht aus; nenne sie am Ende deiner Antwort und schlage vor, den Kontext zu erweitern.', true];
            }
        }

        return null;
    }

    /** Textliche Dateiliste für den Startkontext */
    public function liste(): string
    {
        $zeilen = [];
        $this->sammeln($this->dateien->baum(), $zeilen);

        return $zeilen === [] ? '(noch keine Dateien)' : implode("\n", $zeilen);
    }

    private function sammeln(array $knoten, array &$zeilen): void
    {
        foreach ($knoten as $k) {
            if ($k['typ'] === 'ordner') {
                $this->sammeln($k['kinder'], $zeilen);
            } else {
                $zeilen[] = $k['pfad'] . ' (' . $k['bytes'] . ' B)';
            }
        }
    }

    /** @return array{0: string|array, 1: bool} Ergebnis (Text oder Inhaltsblöcke), Fehler? */
    public function ausfuehren(string $name, array $input): array
    {
        $this->aufrufe++;

        try {
            if (($sperre = $this->schreibenErlaubt($name, $input)) !== null) {
                return $sperre;
            }
            switch ($name) {
                case 'dateien_auflisten':
                    return [$this->liste(), false];

                case 'datei_lesen':
                    $pfad = $this->pfad($input['pfad'] ?? '');
                    if (! is_file($this->dateien->voll($pfad))) {
                        return ['FEHLER: Datei nicht gefunden: ' . $pfad, true];
                    }
                    $bytes = filesize($this->dateien->voll($pfad));
                    if (! Dateien::istTextEndung($pfad) && ! in_array(Dateien::endung($pfad), ['htaccess'], true)) {
                        return ['Binärdatei ' . $pfad . ', Typ ' . Dateien::mime($pfad) . ', ' . $bytes . ' Bytes. Inhalt wird nicht angezeigt.', false];
                    }
                    $inhalt = $this->dateien->lesen($pfad);
                    if (! mb_check_encoding($inhalt, 'UTF-8')) {
                        return ['Datei ' . $pfad . ' ist kein UTF-8-Text (' . $bytes . ' Bytes).', false];
                    }
                    $max = config('Ki')->maxDateiZeichen;
                    if (mb_strlen($inhalt) > $max) {
                        return [mb_substr($inhalt, 0, $max) . "\n\n[… gekürzt, Datei hat " . mb_strlen($inhalt) . ' Zeichen]', false];
                    }

                    return [$inhalt === '' ? '(leere Datei)' : $inhalt, false];

                case 'datei_schreiben':
                    $pfad = $this->pfad($input['pfad'] ?? '');
                    $inhalt = (string) ($input['inhalt'] ?? '');
                    $this->dateien->schreiben($pfad, $inhalt);
                    $this->geaendert[$pfad] = true;

                    return [$pfad . ' geschrieben (' . strlen($inhalt) . ' Bytes).', false];

                case 'datei_ersetzen':
                    $pfad = $this->pfad($input['pfad'] ?? '');
                    if (! is_file($this->dateien->voll($pfad))) {
                        return ['FEHLER: Datei nicht gefunden: ' . $pfad, true];
                    }
                    $alt = (string) ($input['alt'] ?? '');
                    $neu = (string) ($input['neu'] ?? '');
                    if ($alt === '') {
                        return ['FEHLER: "alt" darf nicht leer sein.', true];
                    }
                    $inhalt = $this->dateien->lesen($pfad);
                    $n = substr_count($inhalt, $alt);
                    if ($n === 0) {
                        return ['FEHLER: "alt" kommt in ' . $pfad . ' nicht vor. Datei erneut lesen und exakt zitieren.', true];
                    }
                    if ($n > 1) {
                        return ['FEHLER: "alt" kommt ' . $n . '-mal vor; mehr Kontext angeben, damit es eindeutig ist.', true];
                    }
                    $this->dateien->schreiben($pfad, str_replace($alt, $neu, $inhalt));
                    $this->geaendert[$pfad] = true;

                    return [$pfad . ' geändert.', false];

                case 'datei_umbenennen':
                    $von = $this->pfad($input['von'] ?? '');
                    $nach = $this->pfad($input['nach'] ?? '');
                    $this->dateien->umbenennen($von, $nach);
                    $this->geaendert[$von] = true;
                    $this->geaendert[$nach] = true;
                    // Herkunft heruntergeladener Medien wandert mit (Test 20.12.2026: Umbenennung nach dem Abruf)
                    foreach ($this->quellen as $pfadQ => $urlQ) {
                        if ($pfadQ === $von || str_starts_with($pfadQ, $von . '/')) {
                            unset($this->quellen[$pfadQ]);
                            $this->quellen[$nach . substr($pfadQ, strlen($von))] = $urlQ;
                        }
                    }

                    return [$von . ' → ' . $nach, false];

                case 'datei_loeschen':
                    $pfad = $this->pfad($input['pfad'] ?? '');
                    $n = $this->dateien->loeschen($pfad);
                    $this->geaendert[$pfad] = true;

                    return [$pfad . ' gelöscht (' . $n . ' Datei(en)).', false];

                case 'bild_erzeugen':
                    if ($this->bilder === null) {
                        return ['FEHLER: Bildwerkzeuge hier nicht verfügbar.', true];
                    }
                    $format = Bilder::FORMATE[(string) ($input['format'] ?? 'quer')] ?? Bilder::FORMATE['quer'];
                    $nameB  = Bilder::name((string) ($input['dateiname'] ?? ''));
                    $anb    = Bilder::anbieter($this->bildStufe);
                    [$bytes] = $anb->erzeugen($this->bilder->promptMitStil((string) ($input['prompt'] ?? '')), $format[0], $format[1], 1);
                    $this->kosten($anb->ekCent($format[0], $format[1]), 'Bild ' . $nameB);
                    $ziel = 'bilder/' . $nameB . '.webp';
                    $this->bilder->speichern($bytes, $ziel, ['prompt' => (string) ($input['prompt'] ?? ''), 'modell' => $anb->modell(), 'format' => $input['format'] ?? 'quer', 'quelle' => 'textlauf']);
                    $this->geaendert[$ziel] = true;

                    return [$ziel . ' erzeugt (' . $format[0] . '×' . $format[1] . ', WebP). Im HTML mit <img src="' . $ziel . '" width="' . $format[0] . '" height="' . $format[1] . '" alt="…" loading="lazy"> einbinden; die Begleitdatei ' . preg_replace('/\.webp$/', '.json', $ziel) . ' nicht verlinken.', false];

                case 'bild_bearbeiten':
                    if ($this->bilder === null) {
                        return ['FEHLER: Bildwerkzeuge hier nicht verfügbar.', true];
                    }
                    $pfad   = $this->pfad($input['pfad'] ?? '');
                    $quelle = $this->bilder->alsPng($pfad);
                    $anb    = Bilder::anbieter($this->bildStufe);
                    $neu    = $anb->bearbeiten($quelle['bytes'], $this->bilder->promptMitStil((string) ($input['anweisung'] ?? '')));
                    $this->kosten($anb->ekCent($quelle['breite'], $quelle['hoehe']), 'Bild ' . $pfad . ' bearbeitet');
                    $ziel = preg_replace('/\.[a-z0-9]+$/i', '', $pfad) . '.webp';
                    $this->bilder->speichern($neu, $ziel, ['anweisung' => (string) ($input['anweisung'] ?? ''), 'quelle' => $pfad, 'modell' => $anb->modell()]);
                    if ($ziel !== $pfad) {
                        $this->dateien->loeschen($pfad);
                        $this->geaendert[$pfad] = true;
                    }
                    $this->geaendert[$ziel] = true;

                    return [$ziel . ' bearbeitet' . ($ziel !== $pfad ? ' (vorher ' . $pfad . ', Verweise im HTML anpassen)' : '') . '.', false];

                case 'medium_herunterladen':
                    $url  = (string) ($input['url'] ?? '');
                    $pfad = $this->pfad($input['pfad'] ?? '');
                    $erg  = Abruf::holen($url, (int) config('Ki')->maxMediumBytes);
                    if (Dateien::endung($pfad) === '' && $erg['endung'] !== '') {
                        $pfad .= '.' . $erg['endung'];
                    }
                    if (! Dateien::erlaubt($pfad) || Dateien::istTextEndung($pfad) && Dateien::endung($pfad) !== 'svg') {
                        return ['FEHLER: ' . $pfad . ' ist kein Medienpfad; Bilder, Video, Audio, PDF oder Schriften mit passender Endung angeben.', true];
                    }
                    $this->dateien->schreiben($pfad, $erg['bytes']);
                    $this->geaendert[$pfad] = true;
                    $this->quellen[$pfad]   = $erg['url'];
                    $masse = '';
                    if (Dateien::istBild($pfad) && Dateien::endung($pfad) !== 'svg') {
                        try {
                            $im = new \Imagick($this->dateien->voll($pfad));
                            $masse = ', ' . $im->getImageWidth() . '×' . $im->getImageHeight() . ' px';
                            $im->clear();
                        } catch (\Throwable) {
                            $masse = '';
                        }
                    }

                    return [$pfad . ' gespeichert (' . $erg['typ'] . ', ' . Dateien::groesse(strlen($erg['bytes'])) . $masse . ') aus ' . $erg['url'] . '. Quelle wird im Protokoll des Laufs vermerkt.', false];

                case 'webseite_uebernehmen':
                    return $this->webseiteUebernehmen($input);

                case 'vorschau_ansehen':
                    return $this->vorschauAnsehen($input);

                case 'vorschau_vergleichen':
                    return $this->vorschauVergleichen($input);

                case 'bild_ansehen':
                    $pfad = $this->pfad($input['pfad'] ?? '');
                    if (! is_file($this->dateien->voll($pfad)) || ! Dateien::istBild($pfad)) {
                        return ['FEHLER: Kein Bild: ' . $pfad, true];
                    }
                    $im = new \Imagick($this->dateien->voll($pfad));
                    $b = $im->getImageWidth();
                    $h = $im->getImageHeight();
                    if (max($b, $h) > 1024) {
                        $im->resizeImage($b > $h ? 1024 : 0, $h >= $b ? 1024 : 0, \Imagick::FILTER_LANCZOS, 1);
                    }
                    $im->setImageFormat('jpeg');
                    $im->setImageCompressionQuality(80);
                    $daten = base64_encode($im->getImageBlob());
                    $im->clear();

                    return [[['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => $daten]], ['type' => 'text', 'text' => $pfad . ' – ' . $b . '×' . $h . ' px']], false];

                default:
                    return ['FEHLER: unbekanntes Werkzeug ' . $name, true];
            }
        } catch (RuntimeException $e) {
            return ['FEHLER: ' . $e->getMessage(), true];
        }
    }

    /**
     * Website-Übernahme (Stefan, 22.12.2026): ganze Kopie ohne Modellaufrufe je Seite. Nur im ganzen Projekt
     * erlaubt (kein eingeschränkter Kontext), weil sie viele Dateien anlegt und bei ersetzen=true alles leert.
     *
     * @return array{0: string, 1: bool}
     */
    // ---------------------------------------------------------------- Browser-Sonde: Vorschau ansehen und Kopie prüfen (22.12.2026)

    /** Eingaben von vorschau_ansehen / vorschau_vergleichen prüfen und auf Standardwerte bringen: [seite, ansicht, scroll] */
    public static function vorschauParameter(array $input): array
    {
        $seite = trim((string) ($input['seite'] ?? ''), " /");
        if ($seite === '') {
            $seite = 'index.html';
        }
        $ansicht = ($input['ansicht'] ?? 'desktop') === 'mobil' ? 'mobil' : 'desktop';
        $scroll  = max(0, min(100000, (int) ($input['scroll'] ?? 0)));

        return [$seite, $ansicht, $scroll];
    }

    /** Textteil der Antwort an das Modell aus dem Sondenergebnis */
    public static function vorschauText(array $erg, string $seite, string $ansicht, int $scroll): string
    {
        $z = ['Vorschau /' . $seite . ' (' . $ansicht . ', ' . (int) $erg['breite'] . '×' . (int) $erg['hoehe'] . ' px' . ($scroll > 0 ? ', ab ' . (int) $erg['scroll'] . ' px von oben' : ', Seitenanfang') . ')'];
        $z[] = 'Titel: ' . (trim((string) ($erg['titel'] ?? '')) !== '' ? (string) $erg['titel'] : '(leer)') . ' · Seitenhöhe ' . (int) ($erg['seitenhoehe'] ?? 0) . ' px · Bilder geladen ' . (int) ($erg['bilder_geladen'] ?? 0) . ' von ' . (int) ($erg['bilder'] ?? 0);
        if ((int) ($erg['seitenhoehe'] ?? 0) > (int) $erg['hoehe'] + $scroll) {
            $z[] = 'Die Seite geht unterhalb der Aufnahme weiter (bis ' . (int) $erg['seitenhoehe'] . ' px); mit scroll kannst du dir weitere Ausschnitte ansehen.';
        }
        foreach (['konsole' => 'Konsolenfehler', 'fehlgeschlagen' => 'Fehlgeschlagene Anfragen', 'http_fehler' => 'HTTP-Fehler', 'blockiert' => 'Blockierte Anfragen an nicht öffentliche Adressen'] as $k => $t) {
            if (! empty($erg[$k])) {
                $z[] = $t . ' (' . count($erg[$k]) . '): ' . implode(' | ', array_slice(array_map('strval', $erg[$k]), 0, 6));
            }
        }

        return implode("\n", $z);
    }

    /** Textbefund von vorschau_vergleichen: Kennzahlen Original/Kopie, Pixelabweichung, Fehler beider Seiten */
    public static function vergleichText(array $erg, string $original, string $seite, string $ansicht, int $scroll): string
    {
        $o = (array) ($erg['original'] ?? []);
        $k = (array) ($erg['kopie'] ?? []);
        $z = ['Vergleich Original ' . $original . ' mit Kopie /' . $seite . ' (' . $ansicht . ', ' . (int) ($erg['breite'] ?? 0) . '×' . (int) ($erg['hoehe'] ?? 0) . ' px' . ($scroll > 0 ? ', ab ' . $scroll . ' px von oben' : ', Seitenanfang') . ')'];
        $felder = ['titel' => 'Titel', 'schrift' => 'Schrift (body)', 'textfarbe' => 'Textfarbe (body)', 'hintergrund' => 'Hintergrund (body)', 'h1' => 'erste Überschrift', 'bilder' => 'Bilder', 'bilder_geladen' => 'Bilder geladen', 'hintergrundbilder' => 'Hintergrundbilder', 'stylesheets' => 'Stylesheets', 'css_regeln' => 'CSS-Regeln', 'fonts_geladen' => 'Webfonts geladen', 'fonts_fehler' => 'Webfonts fehlerhaft', 'seitenhoehe' => 'Seitenhöhe', 'elemente' => 'Elemente'];
        $gleich = [];
        $anders = [];
        foreach ($felder as $f => $name) {
            if (($o[$f] ?? null) === ($k[$f] ?? null)) {
                $gleich[] = $name;
            } else {
                $anders[] = $name . ': Original ' . self::kurz($o[$f] ?? null) . ' / Kopie ' . self::kurz($k[$f] ?? null);
            }
        }
        $z[] = $anders === [] ? 'Alle Kennzahlen stimmen überein (' . implode(', ', $gleich) . ').' : 'Abweichende Kennzahlen (' . count($anders) . '): ' . implode(' | ', $anders) . '. Gleich: ' . ($gleich === [] ? 'keine' : implode(', ', $gleich)) . '.';
        $p = $erg['pixel'] ?? null;
        if (is_array($p)) {
            $bbox = is_array($p['bbox'] ?? null) && count($p['bbox']) === 4 ? ' (Bereich x ' . (int) $p['bbox'][0] . '–' . (int) $p['bbox'][2] . ', y ' . (int) $p['bbox'][1] . '–' . (int) $p['bbox'][3] . ')' : '';
            $z[] = 'Pixelvergleich: ' . $p['abweichend_prozent'] . ' % der Bildfläche weichen ab' . $bbox . '. Kleine Abweichungen durch Video, Karussell, Animation oder Cookie-Hinweis sind normal; große Flächen, andere Schriften oder fehlende Bilder deuten auf fehlende Stylesheets, Schriften oder Dateien.';
        } elseif (is_string($p) && $p !== '') {
            $z[] = 'Pixelvergleich: ' . $p;
        }
        foreach (['Original' => $o, 'Kopie' => $k] as $n => $d) {
            foreach (['konsole' => 'Konsolenfehler', 'fehlgeschlagen' => 'fehlgeschlagene Anfragen', 'http_fehler' => 'HTTP-Fehler'] as $kk => $t) {
                if (! empty($d[$kk])) {
                    $z[] = $n . ' – ' . $t . ' (' . count($d[$kk]) . '): ' . implode(' | ', array_slice(array_map('strval', $d[$kk]), 0, 5));
                }
            }
        }
        $z[] = 'Bild: links Original, rechts Kopie; abweichende Pixel sind in der Kopie rot markiert.';

        return implode("\n", $z);
    }

    private static function kurz(mixed $v): string
    {
        if ($v === null) {
            return '–';
        }
        if (is_bool($v)) {
            return $v ? 'ja' : 'nein';
        }
        if (is_array($v)) {
            $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $v = trim((string) $v);

        return $v === '' ? '(leer)' : (mb_strlen($v) > 60 ? mb_substr($v, 0, 57) . '…' : $v);
    }

    /** Vorschaueintrag (art ki) für diesen Lauf – ein Host, über den die Sonde den Arbeitsstand ohne Editor-Skripte sieht */
    private function kiVorschau(): array
    {
        return $this->kiVorschau ??= Sonde::kiVorschauAnlegen($this->webseite, $this->laufId);
    }

    /** Am Laufende: KI-Vorschau widerrufen */
    public function aufraeumen(): void
    {
        Sonde::kiVorschauWiderrufen($this->kiVorschau);
        $this->kiVorschau = null;
    }

    /** Gemeinsame Vorprüfung der Sondenwerkzeuge: [pfad, ansicht, scroll, breite, hoehe, ausgabe] oder Fehlerantwort */
    private function sondeVorbereiten(array $input, string $skript): array
    {
        [$seite, $ansicht, $scroll] = self::vorschauParameter($input);
        $pfad = Dateien::normalisieren($seite);
        if ($pfad === null || ! is_file($this->dateien->voll($pfad)) || ! in_array(strtolower(pathinfo($pfad, PATHINFO_EXTENSION)), ['html', 'htm'], true)) {
            return ['fehler' => 'FEHLER: Keine HTML-Seite der Webseite: ' . $seite];
        }
        $cfg = Sonde::konfig();
        if ($this->aufnahmen >= (int) $cfg['maxJeLauf']) {
            return ['fehler' => 'FEHLER: Höchstzahl von ' . (int) $cfg['maxJeLauf'] . ' Aufnahmen in diesem Lauf erreicht. Arbeite mit dem bereits Gesehenen weiter.'];
        }
        if (empty($this->webseite['kennung']) || ! Sonde::eingerichtet($skript)) {
            return ['fehler' => 'FEHLER: Die Browser-Sonde ist auf diesem Server nicht eingerichtet.'];
        }
        $ablage = Sonde::ablage('aufnahmen');
        if ($ablage === null) {
            return ['fehler' => 'FEHLER: Ablageordner der Sonde nicht beschreibbar.'];
        }
        [$b, $h] = (array) ($cfg[$ansicht] ?? [1366, 900]);

        return ['pfad' => $pfad, 'ansicht' => $ansicht, 'scroll' => $scroll, 'breite' => (int) $b, 'hoehe' => (int) $h, 'ausgabe' => $ablage . '/' . bin2hex(random_bytes(8)) . '.jpg', 'sekunden' => (int) $cfg['sekunden']];
    }

    /** Ordner der aufbewahrten Aufnahmen eines Laufs: <ablage>/webseiten/<id>/aufnahmen/<lauf> (außerhalb des Arbeitsstands, geht mit der Webseite) */
    public static function aufnahmenOrdner(array $webseite, string $laufId): ?string
    {
        if (empty($webseite['id']) || ! preg_match('/^[A-Za-z0-9_-]{4,64}$/', $laufId)) {
            return null;
        }

        return rtrim((string) config('Skaldwerk')->ablage, '/') . '/webseiten/' . (int) $webseite['id'] . '/aufnahmen/' . $laufId;
    }

    /** Beschriftung einer aufbewahrten Aufnahme im Protokoll */
    public static function aufnahmeTitel(array $a): string
    {
        $ort = '/' . ltrim((string) ($a['seite'] ?? 'index.html'), '/') . (($a['ansicht'] ?? 'desktop') === 'mobil' ? ' · mobil' : '') . ((int) ($a['scroll'] ?? 0) > 0 ? ' · ab ' . (int) $a['scroll'] . ' px' : '');
        if (($a['art'] ?? '') === 'vergleich') {
            $host = (string) parse_url((string) ($a['original'] ?? ''), PHP_URL_HOST);
            $abw  = $a['abweichung'] ?? null;

            return 'Vergleich ' . $ort . ' mit ' . ($host !== '' ? $host : 'Original') . ($abw !== null ? ' · ' . str_replace('.', ',', (string) $abw) . ' % abweichend' : '');
        }

        return 'Vorschau ' . $ort;
    }

    /**
     * Bild an das Modell geben und – wenn ein Lauf bekannt ist – für das Protokoll aufbewahren (Stufe 2, 22.12.2026).
     * Ohne Lauf (z. B. Tests) wird die Datei gelöscht wie bisher.
     */
    private function bildAntwort(string $ausgabe, string $text, array $meta = []): array
    {
        $bild = is_file($ausgabe) ? (string) file_get_contents($ausgabe) : '';
        $behalten = false;
        if ($bild !== '' && $this->laufId !== null && ($ordner = self::aufnahmenOrdner($this->webseite, $this->laufId)) !== null) {
            $nummer = count($this->aufnahmenListe) + 1;
            if ((is_dir($ordner) || @mkdir($ordner, 0750, true)) && @rename($ausgabe, $ordner . '/' . $nummer . '.jpg')) {
                $behalten = true;
                $this->aufnahmenListe[] = ['nummer' => $nummer, 'bytes' => strlen($bild)] + $meta;
            }
        }
        if (! $behalten) {
            @unlink($ausgabe);
        }
        if ($bild === '') {
            return ['FEHLER: Aufnahme fehlgeschlagen: keine Bilddatei.', true];
        }

        return [[['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($bild)]], ['type' => 'text', 'text' => $text]], false];
    }

    private function vorschauAnsehen(array $input): array
    {
        $v = $this->sondeVorbereiten($input, 'skript');
        if (isset($v['fehler'])) {
            return [$v['fehler'], true];
        }
        $this->aufnahmen++;
        if ($this->fortschrittMelden !== null) {
            ($this->fortschrittMelden)('Sieht sich die Vorschau an: /' . $v['pfad'] . ($v['ansicht'] === 'mobil' ? ' (mobil)' : ''));
        }
        $url = Sonde::vorschauUrl($this->kiVorschau(), $this->webseite, $v['pfad']);
        $erg = Sonde::laufen('skript', ['url' => $url, 'breite' => $v['breite'], 'hoehe' => $v['hoehe'], 'scroll' => $v['scroll'], 'ausgabe' => $v['ausgabe'], 'sekunden' => $v['sekunden']], $v['sekunden'], $fehler);
        if ($erg === null) {
            @unlink($v['ausgabe']);

            return ['FEHLER: Aufnahme fehlgeschlagen: ' . $fehler, true];
        }

        return $this->bildAntwort($v['ausgabe'], self::vorschauText($erg, $v['pfad'], $v['ansicht'], $v['scroll']), ['art' => 'vorschau', 'seite' => $v['pfad'], 'ansicht' => $v['ansicht'], 'scroll' => $v['scroll']]);
    }

    private function vorschauVergleichen(array $input): array
    {
        $original = trim((string) ($input['original'] ?? ''));
        if (! preg_match('#^https?://[^\s/]+#i', $original)) {
            return ['FEHLER: original muss eine http(s)-Adresse der Originalseite sein.', true];
        }
        $v = $this->sondeVorbereiten($input, 'vergleich');
        if (isset($v['fehler'])) {
            return [$v['fehler'], true];
        }
        $this->aufnahmen++;
        if ($this->fortschrittMelden !== null) {
            ($this->fortschrittMelden)('Vergleicht /' . $v['pfad'] . ' mit ' . mb_substr($original, 0, 80));
        }
        $kopie = Sonde::vorschauUrl($this->kiVorschau(), $this->webseite, $v['pfad']);
        $erg   = Sonde::laufen('vergleich', ['original' => $original, 'kopie' => $kopie, 'breite' => $v['breite'], 'hoehe' => $v['hoehe'], 'scroll' => $v['scroll'], 'ausgabe' => $v['ausgabe'], 'sekunden' => 2 * $v['sekunden']], 2 * $v['sekunden'], $fehler);
        if ($erg === null) {
            @unlink($v['ausgabe']);

            return ['FEHLER: Vergleich fehlgeschlagen: ' . $fehler, true];
        }

        $abw = is_array($erg['pixel'] ?? null) ? (float) ($erg['pixel']['abweichend_prozent'] ?? 0) : null;

        return $this->bildAntwort($v['ausgabe'], self::vergleichText($erg, $original, $v['pfad'], $v['ansicht'], $v['scroll']), ['art' => 'vergleich', 'seite' => $v['pfad'], 'ansicht' => $v['ansicht'], 'scroll' => $v['scroll'], 'original' => $original, 'abweichung' => $abw]);
    }

    private function webseiteUebernehmen(array $input): array
    {
        if ($this->schreibbar !== null) {
            return ['FEHLER: Die Website-Übernahme ist nur im Kontext „ganzes Projekt“ möglich, nicht bei eingeschränktem Änderungsumfang.', true];
        }
        $url      = trim((string) ($input['url'] ?? ''));
        $umfang   = ($input['umfang'] ?? 'seite') === 'website' ? Uebernahme::UMFANG_WEBSITE : Uebernahme::UMFANG_SEITE;
        $ersetzen = ! isset($input['ersetzen']) || filter_var($input['ersetzen'], FILTER_VALIDATE_BOOLEAN);
        $maxSeiten = isset($input['max_seiten']) ? (int) $input['max_seiten'] : null;
        $browser   = ! isset($input['browser']) || filter_var($input['browser'], FILTER_VALIDATE_BOOLEAN);
        if ($url === '') {
            return ['FEHLER: url fehlt.', true];
        }
        $grenzen = (array) config('Ki')->uebernahme;
        $host    = strtolower((string) parse_url(preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) ? $url : 'https://' . $url, PHP_URL_HOST));

        $u = new Uebernahme($this->dateien, $grenzen, function (string $m): void {
            if ($this->fortschrittMelden !== null) {
                ($this->fortschrittMelden)($m);
            }
        }, fn (): bool => $this->abbruchPruefen !== null && ($this->abbruchPruefen)());
        $u->sonde = (array) config('Ki')->sonde;

        $vorher = null;
        if ($ersetzen) {
            // Vorher-Zustand sichern und leeren – auch die Dateien, die dadurch verschwinden, zählen als geändert
            foreach ($this->alleDateien($this->dateien->baum()) as $p) {
                $this->geaendert[$p] = true;
            }
            $vorher = Uebernahme::leeren($this->arbeit, $this->dateien, $this->akteur, 'Vor Übernahme von ' . $host);
        }
        $bericht = $u->ausfuehren($url, $umfang, $maxSeiten, $browser);
        foreach ($u->geschrieben as $p) {
            $this->geaendert[$p] = true;
        }
        $this->quellen['uebernahme:' . $host] = (string) $bericht['url'];
        $text = Uebernahme::berichtText($bericht);
        if ($vorher !== null) {
            $text .= "\nDer vorherige Arbeitsstand ist als Schnappschuss gesichert und im Verlauf wiederherstellbar.";
        }
        $text .= "\nPrüfe das Ergebnis mit dateien_auflisten; die Startseite liegt in index.html. Berichte der Person die Zahlen und die Hinweise aus diesem Bericht.";

        return [$text, false];
    }

    /** @return string[] alle Dateipfade eines Baums von Dateien::baum() */
    private function alleDateien(array $knoten): array
    {
        $aus = [];
        foreach ($knoten as $k) {
            if ($k['typ'] === 'ordner') {
                array_push($aus, ...$this->alleDateien($k['kinder']));
            } else {
                $aus[] = $k['pfad'];
            }
        }

        return $aus;
    }

    private function kosten(float $ekCent, string $was): void
    {
        if ($this->kostenMelden !== null) {
            ($this->kostenMelden)($ekCent, $was);
        }
    }

    private function pfad(string $roh): string
    {
        $p = Dateien::normalisieren($roh);
        if ($p === null || $p === '') {
            throw new RuntimeException('Unzulässiger Pfad: ' . $roh);
        }

        return $p;
    }
}
