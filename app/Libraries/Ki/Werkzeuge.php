<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use RuntimeException;

/** Dateiwerkzeuge für das Textmodell: arbeiten ausschließlich im Arbeitsordner der Webseite. */
final class Werkzeuge
{
    /** @var array<string, true> geänderte Pfade */
    public array $geaendert = [];
    public int $aufrufe = 0;

    private Dateien $dateien;

    public function __construct(private Arbeitsstand $arbeit)
    {
        $this->dateien = new Dateien($arbeit);
    }

    /** Werkzeugdefinitionen im SDK-Format (camelCase inputSchema) */
    public static function definitionen(): array
    {
        $pfad = ['type' => 'string', 'description' => 'Pfad relativ zur Wurzel der Webseite, z. B. "index.html" oder "css/stil.css". Kein führender Schrägstrich, kein "..".'];

        return [
            ['name' => 'dateien_auflisten', 'description' => 'Listet alle Dateien der Webseite mit Größe in Bytes.', 'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'required' => []]],
            ['name' => 'datei_lesen', 'description' => 'Liest eine Textdatei vollständig. Für Bilder und andere Binärdateien kommt nur Typ und Größe zurück.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad], 'required' => ['pfad']]],
            ['name' => 'datei_schreiben', 'description' => 'Legt eine Textdatei an oder ersetzt ihren gesamten Inhalt. Für kleine Änderungen an großen Dateien lieber datei_ersetzen verwenden.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad, 'inhalt' => ['type' => 'string', 'description' => 'Vollständiger neuer Inhalt']], 'required' => ['pfad', 'inhalt']]],
            ['name' => 'datei_ersetzen', 'description' => 'Ersetzt in einer Textdatei genau ein Vorkommen von "alt" durch "neu". "alt" muss exakt und eindeutig vorkommen (mit Einrückung).', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad, 'alt' => ['type' => 'string'], 'neu' => ['type' => 'string']], 'required' => ['pfad', 'alt', 'neu']]],
            ['name' => 'datei_umbenennen', 'description' => 'Benennt eine Datei oder einen Ordner um oder verschiebt sie.', 'inputSchema' => ['type' => 'object', 'properties' => ['von' => $pfad, 'nach' => $pfad], 'required' => ['von', 'nach']]],
            ['name' => 'datei_loeschen', 'description' => 'Löscht eine Datei oder einen Ordner samt Inhalt.', 'inputSchema' => ['type' => 'object', 'properties' => ['pfad' => $pfad], 'required' => ['pfad']]],
        ];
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

    /** @return array{0: string, 1: bool} Ergebnistext, Fehler? */
    public function ausfuehren(string $name, array $input): array
    {
        $this->aufrufe++;

        try {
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

                    return [$von . ' → ' . $nach, false];

                case 'datei_loeschen':
                    $pfad = $this->pfad($input['pfad'] ?? '');
                    $n = $this->dateien->loeschen($pfad);
                    $this->geaendert[$pfad] = true;

                    return [$pfad . ' gelöscht (' . $n . ' Datei(en)).', false];

                default:
                    return ['FEHLER: unbekanntes Werkzeug ' . $name, true];
            }
        } catch (RuntimeException $e) {
            return ['FEHLER: ' . $e->getMessage(), true];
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
