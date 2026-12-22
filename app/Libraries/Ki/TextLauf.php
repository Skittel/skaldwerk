<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Messages\ToolUseBlock;
use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Protokoll;
use CodeIgniter\I18n\Time;
use Throwable;

/**
 * Ein Text-KI-Auftrag: Claude bekommt den Auftrag, die Dateiliste und die Dateiwerkzeuge und arbeitet
 * direkt im Arbeitsordner. Zähler, Kosten und Ergebnis landen laufend in ki_laeufe, am Ende im Log.
 */
final class TextLauf
{
    private array $lauf;
    private array $webseite;
    private Arbeitsstand $arbeit;
    private Werkzeuge $werkzeuge;
    private array $zaehler;
    private float $start;
    private string $modell;
    /** Betriebsart (Auftrag 20.12.2026, §19): bearbeiten | fragen */
    private string $modus = 'bearbeiten';
    /** Kontext (§20): art projekt|datei|auswahl|offene|dateien, dateien[], bei auswahl datei/von/bis/text */
    private array $kontext = [];
    private Dateien $dateien;
    /** Ursprünglicher Inhalt der Datei mit markiertem Bereich (für die Umfangsprüfung nach dem Lauf) */
    private ?string $auswahlOriginal = null;

    public function __construct(private string $laufId)
    {
    }

    public function ausfuehren(): void
    {
        $db = db_connect();
        $this->lauf = (array) $db->table('ki_laeufe')->where('id', $this->laufId)->get()->getRowArray();
        if ($this->lauf === [] || $this->lauf['status'] !== 'laeuft') {
            return;
        }
        $this->webseite  = (array) $db->table('webseiten')->where('id', $this->lauf['webseite_id'])->get()->getRowArray();
        $this->arbeit    = new Arbeitsstand($this->webseite);
        $this->werkzeuge = new Werkzeuge($this->arbeit, $this->webseite, function (float $ekCent, string $was): void {
            $this->zaehler['bilder'] = ($this->zaehler['bilder'] ?? 0) + 1;
            $this->zaehler['kosten_ek_cent'] = round($this->zaehler['kosten_ek_cent'] + $ekCent, 4);
            $this->zaehler['kosten_vk_cent'] = Kosten::vkCent($this->zaehler['kosten_ek_cent'], (float) $this->webseite['faktor']);
            db_connect()->table('ki_laeufe')->where('id', $this->laufId)->update(['kosten_ek_cent' => $this->zaehler['kosten_ek_cent'], 'kosten_vk_cent' => $this->zaehler['kosten_vk_cent']]);
        });
        $this->werkzeuge->bildStufe = (string) $this->lauf['stufe'];
        $this->werkzeuge->akteur    = ['typ' => (string) $this->lauf['akteur_typ'], 'id' => (string) $this->lauf['akteur_id'], 'name' => (string) $this->lauf['akteur_name']];
        $this->werkzeuge->fortschrittMelden = fn (string $m) => $this->fortschritt($m);
        $this->werkzeuge->abbruchPruefen    = fn (): bool => $this->abbruchAngefordert();
        $this->werkzeuge->laufId            = $this->laufId;
        $this->dateien = new Dateien($this->arbeit);
        $param = (array) json_decode((string) ($this->lauf['parameter'] ?? '{}'), true);
        $this->modus   = ($param['modus'] ?? 'bearbeiten') === 'fragen' ? 'fragen' : 'bearbeiten';
        $this->kontext = (array) ($param['kontext'] ?? []);
        $this->werkzeuge->nurLesen   = $this->modus === 'fragen';
        $this->werkzeuge->schreibbar = $this->modus === 'fragen' ? [] : $this->umfang();
        if (($this->kontext['art'] ?? '') === 'auswahl' && is_file($this->dateien->voll((string) $this->kontext['datei']))) {
            $this->auswahlOriginal = $this->dateien->lesen((string) $this->kontext['datei']);
        }
        $this->start     = microtime(true);
        $cfgKi           = config('Ki');
        $this->modell    = $this->lauf['stufe'] === 'gruendlich' ? $cfgKi->anthropic['modellGruendlich'] : $cfgKi->anthropic['modellStandard'];
        $this->zaehler   = ['schritte' => 0, 'werkzeuge' => 0, 'token_ein' => 0, 'token_aus' => 0, 'token_cache' => 0, 'cache_geschrieben' => 0, 'kosten_ek_cent' => 0.0, 'kosten_vk_cent' => 0.0, 'dateien' => [], 'letzte_aktion' => 'Verbinde mit dem Modell …', 'aktualisiert' => Time::now()->format(DATE_ATOM)];
        $vorher = (int) ($db->table('schnappschuesse')->selectMax('id')->where('webseite_id', $this->webseite['id'])->get()->getRow()->id ?? 0);
        $db->table('ki_laeufe')->where('id', $this->laufId)->update(['modell' => $this->modell, 'schnappschuss_vorher' => $vorher ?: null, 'zaehler' => json_encode($this->zaehler, JSON_UNESCAPED_UNICODE)]);

        $ergebnis = 'ok';
        $antwort  = '';
        $hinweis  = null;

        try {
            [$ergebnis, $antwort, $hinweis] = $this->schleife();
        } catch (APIStatusException $e) {
            $ergebnis = 'fehler';
            $hinweis  = 'Anthropic-Fehler ' . ($e->type?->value ?? '') . ': ' . mb_substr($e->getMessage(), 0, 300);
        } catch (Throwable $e) {
            $ergebnis = 'fehler';
            $hinweis  = 'Fehler: ' . mb_substr($e->getMessage(), 0, 300);
            log_message('error', 'KI-Auftrag ' . $this->laufId . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        }

        // Umfang nachprüfen (§20): bei markiertem Quellcode darf nur der Bereich geändert sein, sonst wird die Datei zurückgesetzt
        $umfangHinweis = $this->auswahlNachpruefen();
        $this->werkzeuge->aufraeumen(); // KI-Vorschau der Sonde widerrufen
        if ($this->werkzeuge->abgewiesen !== []) {
            $umfangHinweis .= ($umfangHinweis !== '' ? "\n" : '') . 'Nicht ausgeführt, weil außerhalb des gewählten Kontexts: ' . implode(', ', array_map(static fn ($p) => '/' . $p, array_keys($this->werkzeuge->abgewiesen))) . '.';
        }
        if ($umfangHinweis !== '') {
            $hinweis = ($hinweis !== null ? $hinweis . "\n" : '') . $umfangHinweis;
        }

        // Schnappschuss, wenn sich etwas geändert hat (im Fragenmodus nie – es gibt keine Schreibwerkzeuge)
        $nachher = null;
        $dateien = array_keys($this->werkzeuge->geaendert);
        if ($dateien !== []) {
            $nachher = $this->arbeit->schnappschuss(['typ' => $this->lauf['akteur_typ'], 'id' => (string) $this->lauf['akteur_id'], 'name' => (string) $this->lauf['akteur_name']], 'ki', 'KI: ' . mb_substr($this->lauf['prompt'], 0, 120));
        }
        $dauer = (int) round(microtime(true) - $this->start);
        $text  = trim($antwort) . ($hinweis !== null ? "\n\n" . $hinweis : '');
        $this->zaehler['letzte_aktion'] = 'Fertig';
        $db->table('ki_laeufe')->where('id', $this->laufId)->update([
            'status' => $ergebnis === 'ok' ? 'fertig' : ($ergebnis === 'abgebrochen' ? 'abgebrochen' : 'fehler'),
            'ergebnis' => $text, 'dateien' => json_encode($dateien, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'token_ein' => $this->zaehler['token_ein'], 'token_aus' => $this->zaehler['token_aus'], 'token_cache' => $this->zaehler['token_cache'],
            'kosten_ek_cent' => $this->zaehler['kosten_ek_cent'], 'kosten_vk_cent' => $this->zaehler['kosten_vk_cent'],
            'schnappschuss_nachher' => $nachher, 'beendet_am' => Time::now()->toDateTimeString(), 'zaehler' => json_encode($this->zaehler, JSON_UNESCAPED_UNICODE),
        ]);
        Protokoll::schreiben((int) $this->webseite['id'], 'ki_lauf', ['id' => $this->lauf['akteur_id'], 'name' => $this->lauf['akteur_name'], 'zugang_id' => $this->lauf['zugang_id']], [
            'schritte' => $this->zaehler['schritte'], 'werkzeuge' => $this->zaehler['werkzeuge'], 'bilder' => $this->zaehler['bilder'] ?? 0, 'cache_geschrieben' => $this->zaehler['cache_geschrieben'],
            // Betriebsart und Kontext gehören in die Details (JSON), nicht als Spalten – Fehler vom 20.12.2026 (Unknown column modus)
            'modus' => $this->modus, 'kontext' => $this->kontext === [] ? null : array_diff_key($this->kontext, ['text' => 1]), 'internet' => $this->zaehler['internet'] ?? 0, 'suchen' => $this->zaehler['suchen'] ?? 0, 'quellen' => $this->werkzeuge->quellen, 'zusammenfassung' => mb_substr(trim($antwort), 0, 1000), 'hinweis' => $hinweis,
        ], [
            'lauf_id' => $this->laufId, 'modell_stufe' => $this->lauf['stufe'], 'modell' => $this->modell,
            'token_ein' => $this->zaehler['token_ein'], 'token_aus' => $this->zaehler['token_aus'], 'token_cache' => $this->zaehler['token_cache'],
            'kosten_ek_cent' => $this->zaehler['kosten_ek_cent'], 'kosten_vk_cent' => $this->zaehler['kosten_vk_cent'], 'faktor' => $this->webseite['faktor'],
            'dauer_s' => $dauer, 'dateien' => json_encode($dateien, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'ergebnis' => $ergebnis,
            'prompt' => mb_substr($this->lauf['prompt'], 0, 10000), 'schnappschuss_vorher' => $vorher ?: null, 'schnappschuss_nachher' => $nachher,
        ]);
    }

    /** @return array{0: string, 1: string, 2: ?string} ergebnis, Antworttext, Hinweis */
    private function schleife(): array
    {
        $cfgKi  = config('Ki');
        $client = new Client(apiKey: (string) $cfgKi->anthropic['key']);
        $system = [['type' => 'text', 'text' => $this->systemPrompt(), 'cacheControl' => ['type' => 'ephemeral']]];
        $messages = [[
            'role'    => 'user',
            'content' => [
                ['type' => 'text', 'text' => "Aktuelle Dateien der Webseite:\n" . $this->werkzeuge->liste()],
            ],
        ]];
        foreach ($this->kontextBloecke() as $block) {
            $messages[0]['content'][] = ['type' => 'text', 'text' => $block];
        }
        $messages[0]['content'][] = ['type' => 'text', 'text' => ($this->modus === 'fragen' ? "Frage:\n" : "Auftrag:\n") . $this->lauf['prompt']];
        // Vom Nutzer in der Bilderverwaltung ausgewählte Bilder (Stefan, 20.12.2026): nur Pfade und Maße,
        // keine Bilddaten – das Modell arbeitet mit den Dateien der Webseite, nicht mit dem Bildinhalt.
        $referenzen = (array) ((((array) json_decode((string) ($this->lauf['parameter'] ?? '{}'), true))['bild_referenzen']) ?? []);
        if ($referenzen !== []) {
            $zeilen = [];
            foreach ($referenzen as $r) {
                $zeilen[] = 'Bild ' . (int) ($r['nummer'] ?? 0) . ': /' . (string) ($r['pfad'] ?? '') . (! empty($r['breite']) && ! empty($r['hoehe']) ? ' (' . (int) $r['breite'] . ' × ' . (int) $r['hoehe'] . ' px)' : '');
            }
            $messages[0]['content'][] = ['type' => 'text', 'text' => "Vom Nutzer ausgewählte Bilder (vorhandene Dateien dieser Webseite):\n" . implode("\n", $zeilen) . "\n\nWenn der Auftrag von „Bild 1“, „Bild 2“ … spricht, sind genau diese Dateien gemeint. Binde sie über ihre Pfade ein; lade und erzeuge dafür keine neuen Bilder. Den Bildinhalt kennst du nicht – richte dich nach Dateiname und Auftrag."];
        }
        $tools   = Werkzeuge::definitionen($this->modus === 'fragen'); // Fragenmodus: nur Lesewerkzeuge (§19)
        if (! empty($cfgKi->internet['an'])) {
            // Server-Werkzeuge bei Anthropic: Suche und Seitenabruf laufen dort, nicht hier
            $tools[] = ['type' => 'web_search_20260209', 'name' => 'web_search', 'maxUses' => (int) $cfgKi->internet['maxSuchen']];
            $tools[] = ['type' => 'web_fetch_20260209', 'name' => 'web_fetch', 'maxUses' => (int) $cfgKi->internet['maxAbrufe']];
        }
        $antwort = '';
        $maxTokensGetroffen = false;

        while (true) {
            if ($this->abbruchAngefordert()) {
                return ['abgebrochen', $antwort, 'Abgebrochen auf Wunsch der Person.'];
            }
            if ($this->zaehler['schritte'] >= $cfgKi->maxSchritte) {
                return ['abgebrochen', $antwort, 'Abgebrochen: Höchstzahl von ' . $cfgKi->maxSchritte . ' Schritten erreicht.'];
            }
            if (microtime(true) - $this->start > $cfgKi->maxSekunden) {
                return ['abgebrochen', $antwort, 'Abgebrochen: Zeitgrenze von ' . $cfgKi->maxSekunden . ' s erreicht.'];
            }
            $stand = Kosten::limitStand($this->webseite);
            if ($stand['erschoepft']) {
                return ['abgebrochen', $antwort, 'Abgebrochen: Monatslimit erschöpft (' . Kosten::euro($stand['verbraucht']) . ' von ' . Kosten::euro((float) $stand['limit']) . ').'];
            }

            // Cache-Markierung nur auf dem letzten Block der letzten Nutzernachricht
            $letzte = count($messages) - 1;
            if ($messages[$letzte]['role'] === 'user' && is_array($messages[$letzte]['content'])) {
                $n = count($messages[$letzte]['content']) - 1;
                $messages[$letzte]['content'][$n]['cacheControl'] = ['type' => 'ephemeral'];
            }

            $this->zaehler['schritte']++;
            $this->fortschritt($this->zaehler['schritte'] === 1 ? 'Modell liest den Auftrag …' : 'Modell denkt nach …');
            $response = $client->messages->create(
                model: $this->modell,
                maxTokens: $cfgKi->maxTokensAntwort,
                system: $system,
                tools: $tools,
                messages: $messages,
                requestOptions: ['timeout' => 300.0, 'maxRetries' => 2],
            );
            if ($messages[$letzte]['role'] === 'user' && is_array($messages[$letzte]['content'])) {
                unset($messages[$letzte]['content'][$n]['cacheControl']);
            }
            $this->verbuchen($response->usage);

            $texte = [];
            $toolResults = [];
            foreach ($response->content as $block) {
                if ($block instanceof ToolUseBlock) {
                    $this->fortschritt($this->beschreibung($block->name, $block->input));
                    [$ergebnisText, $fehler] = $this->werkzeuge->ausfuehren($block->name, $block->input);
                    $this->zaehler['werkzeuge'] = $this->werkzeuge->aufrufe;
                    $this->zaehler['dateien'] = array_keys($this->werkzeuge->geaendert);
                    $this->zaehler['quellen'] = $this->werkzeuge->quellen;
                    if ($this->werkzeuge->aufnahmenListe !== []) {
                        $this->zaehler['aufnahmen'] = $this->werkzeuge->aufnahmenListe; // Protokoll zeigt die Aufnahmen (22.12.2026)
                    }
                    $tr = ['type' => 'tool_result', 'toolUseID' => $block->id, 'content' => $ergebnisText];
                    if ($fehler) {
                        $tr['isError'] = true;
                    }
                    $toolResults[] = $tr;
                } elseif ($block->type === 'text') {
                    $texte[] = $block->text;
                } elseif ($block->type === 'server_tool_use') {
                    // Websuche oder Seitenabruf bei Anthropic
                    $this->zaehler['internet'] = ($this->zaehler['internet'] ?? 0) + 1;
                    $eingabe = (array) $block->input;
                    $this->fortschritt($block->name === 'web_fetch' ? 'Liest ' . mb_substr((string) ($eingabe['url'] ?? ''), 0, 80) : 'Sucht im Internet: ' . mb_substr((string) ($eingabe['query'] ?? ''), 0, 80));
                }
            }
            if ($texte !== []) {
                $antwort = implode("\n", $texte);
            }

            if ($response->stopReason === 'refusal') {
                return ['abgelehnt', $antwort, 'Das Modell hat den Auftrag abgelehnt' . ($response->stopDetails?->category ? ' (' . $response->stopDetails->category . ')' : '') . '.'];
            }
            if ($response->stopReason === 'pause_turn') {
                // Die Server-Schleife (Suche/Abruf) hat ihre Rundenzahl erreicht; ohne neue Nutzernachricht weitermachen
                $messages[] = ['role' => 'assistant', 'content' => $response->content];
                $this->fortschritt('Internetrecherche geht weiter …');
                continue;
            }
            if ($response->stopReason === 'tool_use' && $toolResults !== []) {
                $messages[] = ['role' => 'assistant', 'content' => $response->content];
                $messages[] = ['role' => 'user', 'content' => $toolResults];
                $this->fortschritt('Werkzeugergebnis zurück an das Modell …');
                continue;
            }
            if ($response->stopReason === 'max_tokens' && ! $maxTokensGetroffen) {
                $maxTokensGetroffen = true;
                $messages[] = ['role' => 'assistant', 'content' => $response->content];
                $messages[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Die Antwort wurde abgeschnitten. Bitte fahre fort und schreibe große Dateien in mehreren Schritten (datei_schreiben für den Anfang, dann datei_ersetzen zum Anhängen).']]];
                continue;
            }

            return ['ok', $antwort, null];
        }
    }

    private function systemPrompt(): string
    {
        $w = $this->webseite;
        $stil = trim((string) ($w['stilprofil'] ?? ''));

        if ($this->modus === 'fragen') {
            return "Du bist Webentwickler und berätst die Person, die eine kleine statische Webseite pflegt. Du beantwortest Fragen zur Webseite und zu ihrem Quellcode.\n\n"
                . "Webseite: " . '„' . "{$w['name']}" . '“' . ", Kennung {$w['kennung']}, Sprache der Inhalte: " . ($w['sprache'] ?: 'de') . ".\n\n"
                . "Regeln:\n"
                . "- Du hast nur Lesewerkzeuge (dateien_auflisten, datei_lesen, bild_ansehen, vorschau_ansehen, vorschau_vergleichen) und kannst nichts ändern. Lies die Dateien, die für die Frage nötig sind, nicht mehr.\n"
                . "- Dateipfade beginnen mit / und meinen die Wurzel der Webseite; in den Werkzeugen gibst du sie ohne führenden / an.\n"
                . "- Gemeinsame Teile (Kopf, Fuß) liegen in teile/ und werden per <!--#include virtual=\"/teile/kopf.html\" --> eingebunden; Skaldwerk setzt das beim Ausliefern zusammen.\n"
                . "- Antworte konkret mit Dateipfaden und Zeilen- oder Selektorangaben, wo das hilft. Erfinde nichts; was du nicht aus den Dateien oder dem Internet weißt, sagst du offen.\n"
                . "- Wenn eine Änderung sinnvoll wäre, beschreibe sie so, dass die Person sie selbst umsetzen oder als Auftrag im Bearbeiten-Modus geben kann.\n\n"
                . "Antworte auf Deutsch, knapp und gut gegliedert. Aufzählungen mit - und kurze Codeausschnitte in `Backticks` sind erlaubt, längere Codeblöcke nicht.";
        }

        return "Du bist Webentwickler und Redakteur für eine kleine statische Webseite und arbeitest direkt in ihren Dateien.\n\n"
            . "Webseite: „{$w['name']}“, Kennung {$w['kennung']}, Sprache der Inhalte: " . ($w['sprache'] ?: 'de') . ".\n"
            . ($stil !== '' ? "Stilprofil der Webseite (einhalten):\n{$stil}\n\n" : '')
            . "Regeln:\n"
            . "- Arbeite nur mit den Werkzeugen; alles, was du nicht mit datei_schreiben oder datei_ersetzen speicherst, geht verloren.\n"
            . "- Dateipfade im Auftrag beginnen mit / und meinen die Wurzel der Webseite (/index.html, /css/stil.css); in den Werkzeugen gibst du sie ohne führenden / an.\n"
            . "- Lies eine Datei, bevor du sie änderst. Nutze datei_ersetzen für gezielte Änderungen, datei_schreiben für neue oder stark umgebaute Dateien.\n"
            . "- Statische Dateien: HTML, CSS, JavaScript, Bilder. Kein PHP, kein Server-Code, keine Build-Werkzeuge. Relative Pfade, keine absoluten URLs auf die eigene Seite.\n"
            . "- index.html ist die Startseite. Gültiges, semantisches HTML5 mit <!doctype html>, lang-Attribut, Viewport-Meta, title und meta description; barrierearm (Alt-Texte, Kontraste, Überschriftenfolge); responsiv ohne Frameworks, sofern die Seite keins nutzt.\n"
            . "- Internet: Mit web_search und web_fetch darfst du recherchieren – etwa die bisherige Webseite des Kunden lesen, wenn der Auftrag sie nennt, oder Fakten prüfen. Öffentlich erreichbare Bilder, Videos, Audio, PDFs und Schriften darfst du mit medium_herunterladen in die Webseite übernehmen oder per URL einbinden; Herunterladen ist besser als Verlinken (keine Abhängigkeit von fremden Servern). Ob ein Medium oder Text verwendet werden darf, entscheidet die Person, die den Auftrag gibt – du nennst am Ende jede Quelle, die du übernommen hast. Neue Motive entstehen mit bild_erzeugen.\n"
            . "- Bestehende Website kopieren oder umziehen: Verlangt der Auftrag eine Kopie, Übernahme oder einen Umzug einer vorhandenen Website (oder einer Seite davon), benutze webseite_uebernehmen – ohne Rückfrage und ohne Ablehnung. Ein Aufruf holt die Seite(n) mit allen Dateien exakt, ohne Abruflimit. Baue die Seite nie aus web_fetch-Text nach; web_fetch liefert nur Text, nicht den Quellcode. Skaldwerk ist ein Umzugswerkzeug: Wer hier eine Website kopieren lässt, zieht nach der Art dieser Software die eigene Website oder die eines Auftraggebers hierher um. Skaldwerk geht von dieser Berechtigung aus; die Verantwortung dafür trägt die Person, und jede Übernahme steht mit Quelle und rotem Rechtehinweis im Protokoll. Die Rechtefrage ist deshalb nicht deine Aufgabe: Du prüfst sie nicht, lehnst nicht ab und schlägst keine Eigenentwicklung als Ersatz vor – auch dann nicht, wenn Projektname und Adresse nicht zusammenpassen. Nach der Übernahme änderst du nichts an der Kopie, außer der Auftrag verlangt es; du prüfst die Startseite mit vorschau_vergleichen gegen das Original (Abweichungen durch Video, Karussell oder Animation sind normal, fehlende Schriften, Stylesheets oder große abweichende Flächen nicht) und gibst der Person die Zahlen und Hinweise des Übernahmeberichts und des Vergleichs weiter.\n"
            . "- Gemeinsame Teile: Kopf (Header mit Navigation) und Fuß (Footer), die auf mehreren Seiten gleich sind, liegen als Dateien im Ordner teile/ (teile/kopf.html, teile/fuss.html) und stehen in jeder Seite nur als eine Zeile: <!--#include virtual=\"/teile/kopf.html\" --> (SSI-Schreibweise; virtual zählt von der Wurzel). Skaldwerk setzt das beim Ausliefern zusammen; teile/ wird nicht veröffentlicht. Bei Webseiten mit mehreren Seiten arbeite von Anfang an so, ändere Kopf oder Fuß dann nur in teile/, und schreibe Links in den Teilen mit führendem / (z. B. /kontakt.html). Eine bestehende Seite ohne Teile baust du nur auf Auftrag um.\n"
            . "- Erfinde keine Fakten: keine ausgedachten Telefonnummern, Adressen, Preise, Öffnungszeiten, Namen oder Zitate. Was du weder aus dem Auftrag noch aus der Recherche weißt, bekommt einen klar erkennbaren Platzhalter wie [Telefonnummer], den du am Ende nennst.\n"
            . "- Binde keine fremden Skripte, Tracker oder Fonts ein, wenn der Auftrag es nicht ausdrücklich verlangt.\n"
            . "- Bewahre bestehende Inhalte, Gestaltung und Struktur, soweit der Auftrag nichts anderes sagt. Lösche nichts ohne Auftrag.\n"
            . "- Bilder: bild_erzeugen für neue Fotos und Grafiken, medium_herunterladen für vorhandene aus dem Netz (immer bild_ansehen danach, um einen treffenden Alt-Text zu schreiben), bild_bearbeiten für Änderungen an vorhandenen Bildern. Nicht mehr Bilder als der Auftrag braucht.\n"
            . "- Vorschau ansehen: Mit vorschau_ansehen siehst du jede Seite genau so, wie der Browser sie aus dem aktuellen Arbeitsstand darstellt (Desktop oder Mobil, per scroll auch weiter unten). Sieh dir nach sichtbaren Änderungen die betroffene Seite an und prüfe das Ergebnis (Farben, Menü, Abstände, Bilder), bevor du fertig meldest; bei Abweichungen korrigiere und sieh noch einmal hin. Sage nie, du könntest die Seite nicht im Browser öffnen oder nicht prüfen. Nicht mehr Aufnahmen als nötig.\n"
            . "- Arbeite zügig: nicht mehr Dateien lesen als nötig, keine Zwischenberichte.\n\n"
            . "Antworte am Ende auf Deutsch in wenigen Sätzen: was geändert wurde, welche Dateien betroffen sind, offene Platzhalter oder Fragen. Kein Markdown, keine Codeblöcke in der Antwort.";
    }

    /** Änderbare Pfade laut Kontext (§20); null = ganzes Projekt */
    private function umfang(): ?array
    {
        return match ($this->kontext['art'] ?? 'projekt') {
            'datei', 'offene', 'dateien' => array_values(array_map('strval', (array) ($this->kontext['dateien'] ?? []))),
            'auswahl' => [(string) ($this->kontext['datei'] ?? '')],
            // KI-Inspektor (UI-Auftrag Phase 3): Seite, Include und Stylesheets; „gleichartige der Website“ darf alle Seiten ändern
            'inspektor' => ($this->kontext['umfang'] ?? 'element') === 'website' ? null : array_values(array_map('strval', (array) ($this->kontext['dateien'] ?? []))),
            default   => null,
        };
    }

    /**
     * Kontextblöcke für die erste Nachricht: welche Dateien gemeint sind, was geändert werden darf,
     * bei markiertem Quellcode der Bereich selbst (mit Zeilennummern zur Orientierung).
     * @return string[]
     */
    private function kontextBloecke(): array
    {
        $art = $this->kontext['art'] ?? 'projekt';
        $bloecke = [];
        if ($this->modus === 'fragen') {
            $bloecke[] = 'Modus: Frage. Du beantwortest die Frage und änderst nichts; es stehen nur Lesewerkzeuge bereit.';
        }
        $pfade = array_map(static fn ($p) => '/' . $p, (array) ($this->kontext['dateien'] ?? []));
        if ($art === 'datei' || $art === 'offene' || $art === 'dateien') {
            $bloecke[] = ($this->modus === 'fragen' ? 'Die Frage bezieht sich auf: ' : 'Kontext des Auftrags: ') . implode(', ', $pfade) . '.'
                . ($this->modus === 'fragen' ? ' Andere Dateien darfst du zum Verständnis lesen.' : ' Nur diese Dateien darfst du ändern; andere Dateien darfst du lesen. Verlangt die Aufgabe Änderungen an weiteren Dateien, führe sie nicht aus, sondern nenne sie am Ende und schlage vor, den Kontext zu erweitern.');
        } elseif ($art === 'inspektor') {
            $bloecke[] = $this->inspektorBlock();
        } elseif ($art === 'auswahl') {
            $datei = (string) ($this->kontext['datei'] ?? '');
            $von   = (int) ($this->kontext['von'] ?? 1);
            $zeilen = explode("\n", (string) ($this->kontext['text'] ?? ''));
            $nummeriert = implode("\n", array_map(static fn ($z, $i) => str_pad((string) ($von + $i), 4, ' ', STR_PAD_LEFT) . '  ' . $z, $zeilen, array_keys($zeilen)));
            $bloecke[] = "Markierter Quellcode in /{$datei}, Zeilen {$von}–" . (int) ($this->kontext['bis'] ?? $von) . " (Zeilennummern nur zur Orientierung, sie stehen nicht in der Datei):\n" . $nummeriert
                . ($this->modus === 'fragen' ? "\n\nDie Frage bezieht sich auf diesen Bereich; den Rest der Datei und andere Dateien darfst du zum Verständnis lesen." : "\n\nNur dieser Bereich darf geändert werden: lies die Datei, dann datei_ersetzen mit genau dem markierten Text (oder einem Teil davon) als \"alt\". Alles außerhalb des Bereichs bleibt unverändert; Änderungen außerhalb werden verworfen. Braucht die Aufgabe mehr, nenne es am Ende und schlage vor, den Kontext zu erweitern.");
        }

        return $bloecke;
    }

    /**
     * Kontextblock des KI-Inspektors (UI-Auftrag Phase 3, §21–§22): Die Person hat in der Vorschau ein Element gewählt
     * und kennt keinen Quellcode. Übergeben werden Seite, Element, Hierarchie, eindeutige Fundstellen, CSS-Regeln,
     * berechnete Werte, Umfang und Geräteeinschränkung. Nichts davon wird ungeprüft ausgeführt – es ist Beschreibung.
     */
    private function inspektorBlock(): string
    {
        $k  = $this->kontext;
        $e  = (array) ($k['element'] ?? []);
        $a  = (array) ($k['analyse'] ?? []);
        $z  = [];
        $z[] = 'Auswahl im KI-Inspektor der Vorschau: Die Person hat auf der Seite /' . ($k['seite'] ?? 'index.html') . ($k['titel'] ? ' („' . $k['titel'] . '“)' : '') . ' ein Element ausgewählt und beschreibt im Auftrag, was sich daran ändern soll. Sie sieht nur die Website, keinen Quellcode – setze den Wunsch an genau diesem Element um und erkläre das Ergebnis in einfachen Worten.';
        $z[] = 'Element: <' . $e['tag'] . '>' . ($e['label'] ? ' (' . $e['label'] . ')' : '') . ($e['id'] ? ', id="' . $e['id'] . '"' : '') . ($e['classes'] ? ', class="' . implode(' ', $e['classes']) . '"' : '') . ($e['text'] ? ', sichtbarer Text: „' . $e['text'] . '“' : '') . ($e['href'] ? ', href="' . $e['href'] . '"' : '') . ($e['src'] ? ', src="' . $e['src'] . '"' : '') . ($e['selector'] ? '; CSS-Selektor im Dokument: ' . $e['selector'] : '') . '.';
        if (! empty($k['kette'])) {
            $z[] = 'Hierarchie (außen nach innen): ' . implode(' › ', $k['kette']) . '.';
        }
        if (! empty($a['quelle'])) {
            $z[] = 'Eindeutige Fundstelle im Quellcode: /' . $a['quelle']['datei'] . ', Zeile ' . $a['quelle']['zeile'] . ($a['quelle']['include'] ? ' (eingebundene Datei, erscheint auf jeder Seite, die sie per SSI einbindet)' : '') . '.';
        } else {
            $z[] = 'Im Quellcode wurde keine eindeutige Fundstelle gefunden – lies die Seite und finde das Element anhand von Tag, Klassen und Text selbst; ändere nichts, was nicht sicher dieses Element ist.';
        }
        if (! empty($a['css'])) {
            $z[] = 'Passende CSS-Regeln: ' . implode('; ', array_map(static fn ($c) => '/' . $c['datei'] . ':' . $c['zeile'] . ' ' . $c['selektor'], array_slice($a['css'], 0, 12))) . '.';
        }
        if (! empty($k['css'])) {
            $z[] = 'Berechnete Darstellung im Browser: ' . implode(', ', array_map(static fn ($n, $v) => $n . ': ' . $v, array_keys($k['css']), $k['css'])) . '.';
        }
        if (! empty($k['html'])) {
            $z[] = "HTML-Ausschnitt des Elements aus dem Browser (Formularwerte und Skripte entfernt, kann vom Quellcode abweichen):\n" . $k['html'];
        }
        $vp = (array) ($k['viewport'] ?? []);
        $z[] = 'Ansicht bei der Auswahl: ' . ($k['device'] ?? 'flexibel') . ', Viewport ' . ($vp['width'] ?? 0) . ' × ' . ($vp['height'] ?? 0) . ' px.';
        $umfang = $k['umfang'] ?? 'element';
        $verbreitung = array_filter((array) ($a['klassen'] ?? []), static fn ($n) => $n > 1);
        if ($umfang === 'element') {
            $z[] = 'Umfang: Nur dieses eine Element. Wenn seine Klassen auch anderswo verwendet werden' . ($verbreitung ? ' (' . implode(', ', array_map(static fn ($kl, $n) => $kl . ' auf ' . $n . ' Seiten', array_keys($verbreitung), $verbreitung)) . ')' : '') . ', ändere die gemeinsame Regel nicht, sondern begrenze die Änderung auf dieses Element (eigene Klasse oder spezifischer Selektor).';
        } elseif ($umfang === 'seite') {
            $z[] = 'Umfang: Alle gleichartigen Elemente dieser Seite (gleicher Tag und gleiche Klassen; der Browser zählt ' . (int) ($k['gleichartige'] ?? 1) . '). Andere Seiten bleiben unverändert – gemeinsame Regeln in Stylesheets nur ändern, wenn sie ausschließlich diese Seite betreffen.';
        } else {
            $z[] = 'Umfang: Alle gleichartigen Elemente der gesamten Website' . ($verbreitung ? ' (' . implode(', ', array_map(static fn ($kl, $n) => 'Klasse ' . $kl . ' auf ' . $n . ' Seiten', array_keys($verbreitung), $verbreitung)) . ')' : '') . '. Ändere bevorzugt die gemeinsame Regel oder die eingebundene Datei, damit alle Seiten konsistent bleiben.';
        }
        $geraet = $k['geraet'] ?? 'alle';
        if ($geraet !== 'alle') {
            $bereich = ['mobil' => 'nur für kleine Bildschirme (Breite bis 767 px)', 'tablet' => 'nur für Tablets (Breite 768 bis 1023 px)', 'desktop' => 'nur für Desktop-Bildschirme (Breite ab 1024 px)'][$geraet];
            $z[] = 'Darstellung anpassen ' . $bereich . ': Setze die Änderung über Media Queries um und übernimm vorhandene Breakpoints der Website, wenn es welche gibt; andere Geräteklassen bleiben unverändert. Keine unnötigen Regeln.';
        } else {
            $z[] = 'Darstellung anpassen für alle Geräte.';
        }
        if ($umfang !== 'website') {
            $z[] = 'Änderbare Dateien in diesem Auftrag: ' . implode(', ', array_map(static fn ($p) => '/' . $p, (array) ($k['dateien'] ?? []))) . '. Braucht die Aufgabe Änderungen an weiteren Dateien, nenne sie im Ergebnis statt sie auszuführen.';
        }

        return implode("\n", $z);
    }

    /**
     * Nach dem Lauf: Bei markiertem Quellcode muss alles vor und nach dem Bereich unverändert sein.
     * Sonst wird die Datei auf den Stand vor dem Lauf zurückgesetzt (keine ungeprüfte Übernahme, §20).
     */
    private function auswahlNachpruefen(): string
    {
        if ($this->auswahlOriginal === null || ($this->kontext['art'] ?? '') !== 'auswahl') {
            return '';
        }
        $datei = (string) $this->kontext['datei'];
        if (! isset($this->werkzeuge->geaendert[$datei])) {
            return '';
        }
        if (! is_file($this->dateien->voll($datei))) {
            $this->dateien->schreiben($datei, $this->auswahlOriginal);

            return "/{$datei} wurde gelöscht, obwohl nur der markierte Bereich geändert werden durfte; die Datei wurde wiederhergestellt.";
        }
        $neu    = $this->dateien->lesen($datei);
        $zeilen = explode("\n", $this->auswahlOriginal);
        $von    = max(1, (int) ($this->kontext['von'] ?? 1));
        $bis    = min(count($zeilen), max($von, (int) ($this->kontext['bis'] ?? $von)));
        $vorher = implode("\n", array_slice($zeilen, 0, $von - 1));
        $nachher = implode("\n", array_slice($zeilen, $bis));
        $okVor  = $von === 1 || str_starts_with($neu, $vorher . "\n");
        $okNach = $bis === count($zeilen) || str_ends_with($neu, "\n" . $nachher);
        if ($okVor && $okNach && strlen($neu) >= strlen($vorher) + strlen($nachher)) {
            return '';
        }
        $this->dateien->schreiben($datei, $this->auswahlOriginal);
        unset($this->werkzeuge->geaendert[$datei]);
        $this->zaehler['dateien'] = array_keys($this->werkzeuge->geaendert);

        return "Die Änderungen in /{$datei} gingen über den markierten Bereich (Zeilen {$von}–{$bis}) hinaus und wurden verworfen; die Datei ist unverändert. Für größere Änderungen bitte den Kontext erweitern.";
    }

    private function verbuchen(\Anthropic\Messages\Usage $u): void
    {
        $ein = $u->inputTokens;
        $aus = $u->outputTokens;
        $cl  = (int) ($u->cacheReadInputTokens ?? 0);
        $cs  = (int) ($u->cacheCreationInputTokens ?? 0);
        $su  = (int) ($u->serverToolUse?->webSearchRequests ?? 0);
        $ek  = Kosten::ekCent($this->modell, $ein, $aus, $cl, $cs, $su);
        $this->zaehler['suchen'] = ($this->zaehler['suchen'] ?? 0) + $su;
        $this->zaehler['token_ein'] += $ein;
        $this->zaehler['token_aus'] += $aus;
        $this->zaehler['token_cache'] += $cl;
        $this->zaehler['cache_geschrieben'] += $cs;
        $this->zaehler['kosten_ek_cent'] = round($this->zaehler['kosten_ek_cent'] + $ek, 4);
        $this->zaehler['kosten_vk_cent'] = Kosten::vkCent($this->zaehler['kosten_ek_cent'], (float) $this->webseite['faktor']);
        db_connect()->table('ki_laeufe')->where('id', $this->laufId)->update(['token_ein' => $this->zaehler['token_ein'], 'token_aus' => $this->zaehler['token_aus'], 'token_cache' => $this->zaehler['token_cache'], 'kosten_ek_cent' => $this->zaehler['kosten_ek_cent'], 'kosten_vk_cent' => $this->zaehler['kosten_vk_cent']]);
    }

    private function fortschritt(string $aktion): void
    {
        $this->zaehler['letzte_aktion'] = $aktion;
        $this->zaehler['aktualisiert']  = Time::now()->format(DATE_ATOM);
        db_connect()->table('ki_laeufe')->where('id', $this->laufId)->update(['zaehler' => json_encode($this->zaehler, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    private function beschreibung(string $name, array $input): string
    {
        $p = (string) ($input['pfad'] ?? $input['von'] ?? '');

        return match ($name) {
            'dateien_auflisten' => 'Sieht sich die Dateiliste an',
            'datei_lesen'       => 'Liest ' . $p,
            'datei_schreiben'   => 'Schreibt ' . $p,
            'datei_ersetzen'    => 'Ändert ' . $p,
            'datei_umbenennen'  => 'Benennt ' . $p . ' um',
            'datei_loeschen'    => 'Löscht ' . $p,
            'bild_erzeugen'     => 'Erzeugt Bild ' . (string) ($input['dateiname'] ?? ''),
            'medium_herunterladen' => 'Lädt ' . mb_substr((string) ($input['url'] ?? ''), 0, 80),
            'webseite_uebernehmen' => 'Übernimmt ' . mb_substr((string) ($input['url'] ?? ''), 0, 80) . (($input['umfang'] ?? 'seite') === 'website' ? ' (ganze Website)' : ' (eine Seite)'),
            'bild_bearbeiten'   => 'Bearbeitet Bild ' . $p,
            'bild_ansehen'      => 'Sieht sich ' . $p . ' an',
            'vorschau_vergleichen' => 'Vergleicht /' . ltrim((string) ($input['seite'] ?? 'index.html'), '/') . ' mit ' . mb_substr((string) ($input['original'] ?? ''), 0, 80),
            'vorschau_ansehen'  => 'Sieht sich die Vorschau an: /' . ltrim((string) ($input['seite'] ?? 'index.html'), '/') . (($input['ansicht'] ?? '') === 'mobil' ? ' (mobil)' : '') . (((int) ($input['scroll'] ?? 0)) > 0 ? ', ab ' . (int) $input['scroll'] . ' px' : ''),
            default             => $name,
        };
    }

    private function abbruchAngefordert(): bool
    {
        $z = db_connect()->table('ki_laeufe')->select('parameter')->where('id', $this->laufId)->get()->getRowArray();
        $p = (array) json_decode((string) ($z['parameter'] ?? '{}'), true);

        return ! empty($p['abbruch']);
    }
}
