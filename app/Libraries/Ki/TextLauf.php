<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Messages\ToolUseBlock;
use App\Libraries\Arbeitsstand;
use App\Libraries\Protokoll;
use CodeIgniter\I18n\Time;
use Throwable;

/**
 * Ein Text-KI-Lauf: Claude bekommt den Auftrag, die Dateiliste und die Dateiwerkzeuge und arbeitet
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
            log_message('error', 'KI-Lauf ' . $this->laufId . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        }

        // Schnappschuss, wenn sich etwas geändert hat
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
            'schritte' => $this->zaehler['schritte'], 'werkzeuge' => $this->zaehler['werkzeuge'], 'bilder' => $this->zaehler['bilder'] ?? 0, 'cache_geschrieben' => $this->zaehler['cache_geschrieben'], 'internet' => $this->zaehler['internet'] ?? 0, 'suchen' => $this->zaehler['suchen'] ?? 0, 'quellen' => $this->werkzeuge->quellen, 'zusammenfassung' => mb_substr(trim($antwort), 0, 1000), 'hinweis' => $hinweis,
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
                ['type' => 'text', 'text' => "Auftrag:\n" . $this->lauf['prompt']],
            ],
        ]];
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
        $tools   = Werkzeuge::definitionen();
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
            . "- Gemeinsame Teile: Kopf (Header mit Navigation) und Fuß (Footer), die auf mehreren Seiten gleich sind, liegen als Dateien im Ordner teile/ (teile/kopf.html, teile/fuss.html) und stehen in jeder Seite nur als eine Zeile: <!--#include virtual=\"/teile/kopf.html\" --> (SSI-Schreibweise; virtual zählt von der Wurzel). Skaldwerk setzt das beim Ausliefern zusammen; teile/ wird nicht veröffentlicht. Bei Webseiten mit mehreren Seiten arbeite von Anfang an so, ändere Kopf oder Fuß dann nur in teile/, und schreibe Links in den Teilen mit führendem / (z. B. /kontakt.html). Eine bestehende Seite ohne Teile baust du nur auf Auftrag um.\n"
            . "- Erfinde keine Fakten: keine ausgedachten Telefonnummern, Adressen, Preise, Öffnungszeiten, Namen oder Zitate. Was du weder aus dem Auftrag noch aus der Recherche weißt, bekommt einen klar erkennbaren Platzhalter wie [Telefonnummer], den du am Ende nennst.\n"
            . "- Binde keine fremden Skripte, Tracker oder Fonts ein, wenn der Auftrag es nicht ausdrücklich verlangt.\n"
            . "- Bewahre bestehende Inhalte, Gestaltung und Struktur, soweit der Auftrag nichts anderes sagt. Lösche nichts ohne Auftrag.\n"
            . "- Bilder: bild_erzeugen für neue Fotos und Grafiken, medium_herunterladen für vorhandene aus dem Netz (immer bild_ansehen danach, um einen treffenden Alt-Text zu schreiben), bild_bearbeiten für Änderungen an vorhandenen Bildern. Nicht mehr Bilder als der Auftrag braucht.\n"
            . "- Arbeite zügig: nicht mehr Dateien lesen als nötig, keine Zwischenberichte.\n\n"
            . "Antworte am Ende auf Deutsch in wenigen Sätzen: was geändert wurde, welche Dateien betroffen sind, offene Platzhalter oder Fragen. Kein Markdown, keine Codeblöcke in der Antwort.";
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
            'bild_bearbeiten'   => 'Bearbeitet Bild ' . $p,
            'bild_ansehen'      => 'Sieht sich ' . $p . ' an',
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
