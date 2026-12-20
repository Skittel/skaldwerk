<?php

declare(strict_types=1);

namespace App\Libraries\Ki;

use App\Libraries\Arbeitsstand;
use App\Libraries\Bild\Bilder;
use App\Libraries\Protokoll;
use CodeIgniter\I18n\Time;
use Throwable;

/**
 * Ein Bild-KI-Auftrag (art = bild): parameter.aktion = erzeugen | bearbeiten.
 * erzeugen: prompt, format, anzahl, dateiname → bilder/entwuerfe/<name>-<n>.webp (1 Variante: bilder/<name>.webp)
 * bearbeiten: pfad, anweisung, ersetzen → ersetzt das Bild oder legt <name>-bearbeitet.webp daneben
 */
final class BildLauf
{
    public function __construct(private string $laufId)
    {
    }

    public function ausfuehren(): void
    {
        $db   = db_connect();
        $lauf = (array) $db->table('ki_laeufe')->where('id', $this->laufId)->get()->getRowArray();
        if ($lauf === [] || $lauf['status'] !== 'laeuft') {
            return;
        }
        $webseite = (array) $db->table('webseiten')->where('id', $lauf['webseite_id'])->get()->getRowArray();
        $arbeit   = new Arbeitsstand($webseite);
        $bilder   = new Bilder($arbeit, $webseite);
        $p        = (array) json_decode((string) $lauf['parameter'], true);
        $start    = microtime(true);
        $vorher   = (int) ($db->table('schnappschuesse')->selectMax('id')->where('webseite_id', $webseite['id'])->get()->getRow()->id ?? 0);
        $zaehler  = ['schritte' => 0, 'werkzeuge' => 0, 'bilder' => 0, 'megapixel' => 0.0, 'kosten_ek_cent' => 0.0, 'kosten_vk_cent' => 0.0, 'dateien' => [], 'letzte_aktion' => 'Bild-Anbieter wird angesprochen …'];
        $fort = static function (string $aktion) use ($db, &$zaehler, $lauf): void {
            $zaehler['letzte_aktion'] = $aktion;
            $zaehler['aktualisiert']  = Time::now()->format(DATE_ATOM);
            $db->table('ki_laeufe')->where('id', $lauf['id'])->update(['zaehler' => json_encode($zaehler, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'kosten_ek_cent' => $zaehler['kosten_ek_cent'], 'kosten_vk_cent' => $zaehler['kosten_vk_cent']]);
        };
        $ergebnis = 'ok';
        $text     = '';
        $dateien  = [];
        $modell   = null;

        try {
            $anbieter = Bilder::anbieter((string) $lauf['stufe']);
            $modell   = $anbieter->modell();
            $db->table('ki_laeufe')->where('id', $this->laufId)->update(['modell' => $modell]);
            $faktor = (float) $webseite['faktor'];
            $buchen = static function (int $b, int $h) use ($anbieter, $faktor, &$zaehler): void {
                $ek = $anbieter->ekCent($b, $h);
                $zaehler['bilder']++;
                $zaehler['megapixel'] = round($zaehler['megapixel'] + $b * $h / 1_000_000, 3);
                $zaehler['kosten_ek_cent'] = round($zaehler['kosten_ek_cent'] + $ek, 4);
                $zaehler['kosten_vk_cent'] = Kosten::vkCent($zaehler['kosten_ek_cent'], $faktor);
            };
            $stand = Kosten::limitStand($webseite);
            if ($stand['erschoepft']) {
                throw new \RuntimeException('Monatslimit erschöpft (' . Kosten::euro($stand['verbraucht']) . ' von ' . Kosten::euro((float) $stand['limit']) . ').');
            }

            if (($p['aktion'] ?? '') === 'erzeugen') {
                $format = Bilder::FORMATE[$p['format'] ?? 'quer'] ?? Bilder::FORMATE['quer'];
                $anzahl = max(1, min(4, (int) ($p['anzahl'] ?? 1)));
                $name   = Bilder::name((string) ($p['dateiname'] ?? ''));
                $stil   = isset(Bilder::STILE[$p['stil'] ?? '']) ? (string) $p['stil'] : 'auto';
                $prompt = $bilder->promptMitStil((string) $lauf['prompt'], $stil, (string) ($p['stilvorgabe'] ?? ''));
                for ($i = 1; $i <= $anzahl; $i++) {
                    $zaehler['schritte'] = $i;
                    $fort('Erzeugt Bild ' . $i . ' von ' . $anzahl . ' (' . $format[0] . '×' . $format[1] . ') …');
                    [$bytes] = $anbieter->erzeugen($prompt, $format[0], $format[1], 1);
                    $buchen($format[0], $format[1]);
                    $ziel = $anzahl === 1 ? 'bilder/' . $name . '.webp' : 'bilder/entwuerfe/' . $name . '-' . $i . '.webp';
                    if (empty($p['ueberschreiben'])) { // nie ungefragt überschreiben (Stefan, 20.12.2026)
                        $ziel = $bilder->freierPfad($ziel);
                    }
                    $bilder->speichern($bytes, $ziel, ['prompt' => $lauf['prompt'], 'stil' => $stil, 'stilvorgabe' => trim((string) ($p['stilvorgabe'] ?? '')) ?: null, 'stilprofil' => trim((string) ($p['stilvorgabe'] ?? '')) === '' ? (trim((string) ($webseite['stilprofil'] ?? '')) ?: null) : null, 'modell' => $modell, 'format' => $p['format'] ?? 'quer', 'lauf' => $this->laufId]);
                    $dateien[] = $ziel;
                    $zaehler['dateien'] = $dateien;
                    $fort('Bild ' . $i . ' gespeichert: ' . $ziel);
                }
                $text = $anzahl === 1 ? 'Bild gespeichert als ' . $dateien[0] . '.' : $anzahl . ' Entwürfe unter bilder/entwuerfe/ abgelegt. Den passenden übernehmen (umbenennen nach bilder/' . $name . '.webp), die anderen löschen.';
            } elseif (($p['aktion'] ?? '') === 'bearbeiten') {
                $pfad = (string) ($p['pfad'] ?? '');
                $fort('Lädt ' . $pfad . ' …');
                $quelle = $bilder->alsPng($pfad);
                $fort('Bearbeitet ' . $pfad . ' …');
                $maske = ! empty($p['maske']) ? base64_decode((string) $p['maske'], true) ?: null : null;
                $neu   = $anbieter->bearbeiten($quelle['bytes'], $bilder->promptMitStil((string) $lauf['prompt']), $maske);
                $buchen($quelle['breite'], $quelle['hoehe']);
                $ziel = ! empty($p['ersetzen']) ? (preg_replace('/\.[a-z0-9]+$/i', '', $pfad) . '.webp') : $bilder->freierPfad(preg_replace('/\.[a-z0-9]+$/i', '', $pfad) . '-bearbeitet.webp');
                $bilder->speichern($neu, $ziel, ['anweisung' => $lauf['prompt'], 'quelle' => $pfad, 'modell' => $modell, 'lauf' => $this->laufId]);
                $dateien[] = $ziel;
                $zaehler['dateien'] = $dateien;
                $zaehler['schritte'] = 1;
                $text = 'Bearbeitetes Bild gespeichert als ' . $ziel . '.';
            } else {
                throw new \RuntimeException('Unbekannte Bildaktion.');
            }
        } catch (Throwable $e) {
            $ergebnis = 'fehler';
            $text     = 'Fehler: ' . mb_substr($e->getMessage(), 0, 300);
            log_message('error', 'Bild-Lauf ' . $this->laufId . ': ' . $e->getMessage());
        }

        $nachher = null;
        if ($dateien !== []) {
            $nachher = $arbeit->schnappschuss(['typ' => $lauf['akteur_typ'], 'id' => (string) $lauf['akteur_id'], 'name' => (string) $lauf['akteur_name']], 'ki_bild', (($p['aktion'] ?? '') === 'bearbeiten' ? 'KI-Bild bearbeitet: ' : 'KI-Bild: ') . mb_substr($lauf['prompt'], 0, 120));
        }
        $zaehler['letzte_aktion'] = 'Fertig';
        $db->table('ki_laeufe')->where('id', $this->laufId)->update([
            'status' => $ergebnis === 'ok' ? 'fertig' : 'fehler', 'ergebnis' => $text, 'dateien' => json_encode($dateien, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'kosten_ek_cent' => $zaehler['kosten_ek_cent'], 'kosten_vk_cent' => $zaehler['kosten_vk_cent'], 'schnappschuss_nachher' => $nachher,
            'beendet_am' => Time::now()->toDateTimeString(), 'zaehler' => json_encode($zaehler, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        Protokoll::schreiben((int) $webseite['id'], 'ki_bild', ['id' => $lauf['akteur_id'], 'name' => $lauf['akteur_name'], 'zugang_id' => $lauf['zugang_id']], [
            'aktion' => $p['aktion'] ?? null, 'bilder' => $zaehler['bilder'], 'megapixel' => $zaehler['megapixel'], 'format' => $p['format'] ?? null, 'quelle' => $p['pfad'] ?? null, 'text' => $text,
        ], [
            'lauf_id' => $this->laufId, 'modell_stufe' => $lauf['stufe'], 'modell' => $modell, 'kosten_ek_cent' => $zaehler['kosten_ek_cent'], 'kosten_vk_cent' => $zaehler['kosten_vk_cent'], 'faktor' => $webseite['faktor'],
            'dauer_s' => (int) round(microtime(true) - $start), 'dateien' => json_encode($dateien, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'ergebnis' => $ergebnis, 'prompt' => mb_substr($lauf['prompt'], 0, 10000),
            'schnappschuss_vorher' => $vorher ?: null, 'schnappschuss_nachher' => $nachher,
        ]);
    }
}
