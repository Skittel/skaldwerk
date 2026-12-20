<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Einbinden;
use App\Libraries\Format;
use App\Libraries\Hostweiche;
use App\Libraries\Protokoll;
use App\Libraries\Vergleich;
use App\Libraries\Verlauf;
use App\Models\SitzungModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use RuntimeException;

/**
 * Versionsverlauf (UI-Auftrag Phase 4, 20.12.2026, §24–§36): zweispaltige Seite, Zeitleiste mit Suche und Filtern,
 * Details mit Übersicht, historischer Vorschau und Vergleich, Wiederherstellung ganz oder je Datei, „Letzte Änderung
 * rückgängig machen“. Alles auf Basis der Schnappschüsse; Rechte und Sperren wie bisher (schreibenErlaubt).
 */
class VerlaufSeite extends Editor
{
    public function index(): string
    {
        $zeilen = Verlauf::laden((int) $this->webseite['id'], $this->darf('ki'));
        $filter = $this->filter();
        $gefiltert = Verlauf::filtern($zeilen, $filter);
        $gewaehlt = (int) $this->request->getGet('s');
        $eintrag = null;
        foreach ($zeilen as $z) {
            if ((int) $z['id'] === $gewaehlt) {
                $eintrag = $z;
                break;
            }
        }
        $eintrag ??= $zeilen[0] ?? null; // beim Öffnen den aktuellen Stand auswählen (§25)
        $rueck = Verlauf::rueckgaengig($zeilen);
        $benutzer = array_values(array_unique(array_filter(array_map(static fn ($z) => (string) $z['akteur_name'], $zeilen))));
        sort($benutzer, SORT_NATURAL | SORT_FLAG_CASE);

        return view('editor/verlauf', $this->ansicht() + [
            'zeilen'      => array_slice($gefiltert, 0, Verlauf::SEITE),
            'weitere'     => count($gefiltert) > Verlauf::SEITE,
            'gesamt'      => count($zeilen),
            'treffer'     => count($gefiltert),
            'filter'      => $filter,
            'benutzer'    => $benutzer,
            'eintrag'     => $eintrag,
            'detailHtml'  => $eintrag === null ? '' : $this->detailHtml($eintrag, $zeilen),
            'rueckgaengig' => $rueck === null ? null : ['id' => (int) $rueck[0]['id'], 'vorher' => (int) $rueck[1]['id'], 'titel' => $rueck[0]['titel_text']],
            'zugaenge'    => $this->zugaenge(),
        ]);
    }

    /** Weitere Einträge oder gefilterte Liste als HTML-Stück (§26 Nachladen, §28 Suche) */
    public function liste(): ResponseInterface
    {
        $zeilen = Verlauf::laden((int) $this->webseite['id'], $this->darf('ki'));
        $gefiltert = Verlauf::filtern($zeilen, $this->filter());
        $vor = (int) $this->request->getGet('vor');
        if ($vor > 0) {
            $gefiltert = array_values(array_filter($gefiltert, static fn ($z) => (int) $z['id'] < $vor));
        }
        $seite = array_slice($gefiltert, 0, Verlauf::SEITE);
        $html = view('editor/_verlauf_liste', ['zeilen' => $seite, 'zugaenge' => $this->zugaenge(), 'verwaltungName' => $this->verwaltungName(), 'sprache' => $this->webseite['sprache'] ?? 'de', 'gewaehlt' => (int) $this->request->getGet('s')]);

        return $this->response->setHeader('Cache-Control', 'no-store')->setHeader('X-Weitere', count($gefiltert) > Verlauf::SEITE ? '1' : '0')->setHeader('X-Treffer', (string) count($gefiltert))->setBody($html);
    }

    /** Details eines Eintrags als HTML-Stück (§29) */
    public function eintrag(int $id): ResponseInterface
    {
        $zeilen = Verlauf::laden((int) $this->webseite['id'], $this->darf('ki'));
        foreach ($zeilen as $z) {
            if ((int) $z['id'] === $id) {
                return $this->response->setHeader('Cache-Control', 'no-store')->setBody($this->detailHtml($z, $zeilen));
            }
        }

        return $this->response->setStatusCode(404)->setBody('<div class="sw-leer">Diesen Eintrag gibt es nicht.</div>');
    }

    /** Auswirkung einer Wiederherstellung (§33, §34) – nur rechnen, nichts ändern */
    public function auswirkung(): ResponseInterface
    {
        $id = (int) $this->request->getGet('s');
        $z = $this->eigener($id);
        if ($z === null) {
            return $this->json(false, ['meldung' => 'Versionsstand nicht gefunden.'], 404);
        }
        $pfade = $this->pfadliste((string) $this->request->getGet('dateien'));
        $ziel = (array) json_decode((string) $z['manifest'], true);
        $arbeit = (new Vergleich($this->arbeit, $this->dateien))->arbeitsManifest();
        $a = Verlauf::auswirkung($ziel, $arbeit, $pfade);
        $letzter = db_connect()->table('schnappschuesse')->selectMax('id')->where('webseite_id', $this->webseite['id'])->get()->getRow()->id ?? 0;

        return $this->json(true, ['auswirkung' => $a, 'zaehlung' => ['geaendert' => count($a['geaendert']), 'wiederhergestellt' => count($a['wiederhergestellt']), 'entfernt' => count($a['entfernt']), 'unveraendert' => count($a['unveraendert'])], 'aktuell' => (int) $letzter, 'zeit' => Format::datum($z['zeit'], true, $this->webseite['sprache'] ?? 'de')]);
    }

    /** Wiederherstellen – ganzer Stand oder ausgewählte Dateien (§33, §34, §32) */
    public function wiederherstellen(): ResponseInterface
    {
        if ($r = $this->schreibenErlaubt()) {
            return $r;
        }
        $id = (int) $this->request->getPost('schnappschuss');
        $z = $this->eigener($id);
        if ($z === null) {
            return $this->zurueck('Versionsstand nicht gefunden.', 'fehler', null, [], 404);
        }
        $letzter = (int) (db_connect()->table('schnappschuesse')->selectMax('id')->where('webseite_id', $this->webseite['id'])->get()->getRow()->id ?? 0);
        $erwartet = (int) $this->request->getPost('erwartet');
        if ($erwartet > 0 && $erwartet !== $letzter) {
            return $this->zurueck('Der Arbeitsstand hat sich inzwischen geändert. Bitte die Auswirkungen neu prüfen.', 'fehler', null, ['aktuell' => $letzter], 409);
        }
        $pfade = $this->pfadliste((string) $this->request->getPost('dateien'));
        $zeitText = Format::datum($z['zeit'], true, $this->webseite['sprache'] ?? 'de');
        $grund = (string) $this->request->getPost('grund') === 'rueckgaengig' ? 'Letzte Änderung rückgängig gemacht' : null;
        try {
            if ($pfade === null) {
                $neu = $this->arbeit->wiederherstellen($id, $this->akteur(), ($grund ?? 'Wiederhergestellt') . ': Stand vom ' . $zeitText . ' (' . $z['kennung'] . ')');
                $details = ['schnappschuss' => $id, 'kennung' => $z['kennung'], 'zeit' => $z['zeit'], 'art' => $grund !== null ? 'rueckgaengig' : 'ganz'];
            } else {
                $ziel = (array) json_decode((string) $z['manifest'], true);
                $arbeit = (new Vergleich($this->arbeit, $this->dateien))->arbeitsManifest();
                $a = Verlauf::auswirkung($ziel, $arbeit, $pfade);
                $pfade = array_values(array_unique(array_merge($pfade, $a['begleit']))); // Begleit-JSON konsistent halten (§34)
                $neu = $this->arbeit->dateienWiederherstellen($id, $pfade, $this->akteur(), 'Wiederhergestellt: ' . Format::anzahl(count($pfade), 'Datei', 'Dateien') . ' aus Stand vom ' . $zeitText . ' (' . $z['kennung'] . ')');
                $details = ['schnappschuss' => $id, 'kennung' => $z['kennung'], 'zeit' => $z['zeit'], 'art' => 'dateien', 'dateien' => $pfade];
            }
        } catch (RuntimeException $e) {
            return $this->zurueck($e->getMessage(), 'fehler');
        }
        Protokoll::schreiben((int) $this->webseite['id'], 'wiederhergestellt', ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], $details, ['schnappschuss_vorher' => $letzter ?: null, 'schnappschuss_nachher' => $neu]);
        if ($this->ajax()) {
            return $this->json(true, ['meldung' => $pfade === null ? 'Arbeitsstand vom ' . $zeitText . ' wiederhergestellt.' : Format::anzahl(count($pfade), 'Datei', 'Dateien') . ' wiederhergestellt.', 'id' => $neu]);
        }

        return redirect()->to(Hostweiche::url('/verlauf') . '?s=' . $neu)->with('meldung', 'Arbeitsstand wiederhergestellt.')->with('meldung_art', 'ok');
    }

    /**
     * Historische Vorschau (§30): befristeter Vorschaueintrag, der die Dateien des Schnappschusses ausliefert –
     * ohne Wiederherstellen, ohne Kopie, ohne Skripte. Je Sitzung höchstens ein aktiver Eintrag; abgelaufene werden entfernt.
     */
    public function historisch(): ResponseInterface
    {
        $id = (int) $this->request->getPost('s');
        $z = $this->eigener($id);
        if ($z === null) {
            return $this->json(false, ['meldung' => 'Versionsstand nicht gefunden.'], 404);
        }
        $db = db_connect();
        $jetzt = Time::now();
        // aufräumen: abgelaufene oder widerrufene historische Vorschauen dieser Webseite
        $db->table('vorschauen')->where('webseite_id', $this->webseite['id'])->where('art', 'historisch')->groupStart()->where('gueltig_bis <', $jetzt->toDateTimeString())->orWhere('widerrufen_am IS NOT NULL')->groupEnd()->delete();
        $v = $db->table('vorschauen')->where('webseite_id', $this->webseite['id'])->where('art', 'historisch')->where('sitzung_id', $this->sitzung['id'])->where('schnappschuss_id', $id)->where('gueltig_bis >', $jetzt->addMinutes(5)->toDateTimeString())->get()->getRowArray();
        if ($v === null) {
            $db->table('vorschauen')->where('webseite_id', $this->webseite['id'])->where('art', 'historisch')->where('sitzung_id', $this->sitzung['id'])->delete();
            $v = ['webseite_id' => $this->webseite['id'], 'zufall' => Hostweiche::zufall(), 'art' => 'historisch', 'sitzung_id' => $this->sitzung['id'], 'schnappschuss_id' => $id,
                'ausgegeben_von' => $this->sitzung['benutzer_name'], 'gueltig_bis' => $jetzt->addHours(2)->toDateTimeString(), 'created_at' => $jetzt->toDateTimeString()];
            $db->table('vorschauen')->insert($v);
        }

        return $this->json(true, ['url' => 'https://' . $v['zufall'] . '-' . $this->webseite['kennung'] . '.' . config('Skaldwerk')->domain . '/', 'gueltig_bis' => $v['gueltig_bis'], 'zeit' => Format::datum($z['zeit'], true, $this->webseite['sprache'] ?? 'de')]);
    }

    /** Seiten eines Schnappschusses für die Seitenauswahl der historischen Vorschau */
    public function seiten(): ResponseInterface
    {
        $z = $this->eigener((int) $this->request->getGet('s'));
        if ($z === null) {
            return $this->response->setStatusCode(404)->setJSON(['seiten' => []]);
        }
        $m = (array) json_decode((string) $z['manifest'], true);
        $seiten = [];
        foreach ($m as $pfad => $e) {
            if (! Einbinden::istHtml($pfad) || Einbinden::istTeil($pfad) || str_starts_with($pfad, '.')) {
                continue;
            }
            $blob = Vergleich::blobPfad($e['sha256']);
            $seiten[] = ['pfad' => $pfad === 'index.html' ? '' : $pfad, 'titel' => $blob === null ? $pfad : (Vorschauseite::titel($blob) ?: $pfad)];
            if (count($seiten) >= 500) {
                break;
            }
        }
        usort($seiten, static fn ($a, $b) => ($a['pfad'] === '' ? -1 : ($b['pfad'] === '' ? 1 : strcmp($a['pfad'], $b['pfad']))));

        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['seiten' => $seiten]);
    }

    // ---- Hilfen ----

    private function filter(): array
    {
        $g = $this->request->getGet();
        $f = [];
        foreach (['q', 'zeitraum', 'von', 'bis', 'benutzer', 'typ', 'datei', 'staende', 'wieder'] as $k) {
            $f[$k] = mb_substr(trim((string) ($g[$k] ?? '')), 0, 200);
        }

        return $f;
    }

    private function eigener(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return db_connect()->table('schnappschuesse')->where('id', $id)->where('webseite_id', $this->webseite['id'])->get()->getRowArray();
    }

    /** @return string[]|null */
    private function pfadliste(string $roh): ?array
    {
        if (trim($roh) === '') {
            return null;
        }
        $liste = json_decode($roh, true);
        if (! is_array($liste)) {
            $liste = explode(',', $roh);
        }
        $erg = [];
        foreach (array_slice($liste, 0, 500) as $p) {
            $n = Dateien::normalisieren((string) $p);
            if ($n !== null && $n !== '') {
                $erg[] = $n;
            }
        }

        return $erg === [] ? null : array_values(array_unique($erg));
    }

    private function zugaenge(): array
    {
        return array_column(db_connect()->table('api_zugaenge')->select('id, bemerkung, angelegt_von_name')->where('webseite_id', $this->webseite['id'])->get()->getResultArray(), null, 'id');
    }

    private function verwaltungName(): string
    {
        $v = db_connect()->table('verwaltungen')->select('name, anzeigename')->where('id', $this->webseite['verwaltung_id'])->get()->getRowArray();

        return (string) ($v['anzeigename'] ?? '') !== '' ? $v['anzeigename'] : ((string) ($v['name'] ?? '') !== '' ? $v['name'] : 'Verwaltung');
    }

    private function detailHtml(array $z, array $zeilen): string
    {
        $rechte = SitzungModel::rechte($this->sitzung);
        $sperre = $this->ansicht()['sperre'] ?? null;
        $rueck = Verlauf::rueckgaengig($zeilen);
        $lauf = null;
        if ($z['aktion'] === 'ki' || $z['aktion'] === 'ki_bild') {
            $lauf = db_connect()->table('ki_laeufe')->select('id, status, prompt, ergebnis, kosten_vk_cent, stufe')->where('webseite_id', $this->webseite['id'])->where('schnappschuss_nachher', $z['id'])->get()->getRowArray();
        }

        return view('editor/_verlauf_detail', [
            'z'            => $z,
            'webseite'     => $this->webseite,
            'rechte'       => $rechte,
            'schreiben'    => $this->haeltSperre() && ! $this->arbeit->kiLaufAktiv() && in_array('bearbeiten', $rechte, true),
            'darfKi'       => in_array('ki', $rechte, true),
            'lauf'         => $lauf,
            'zugaenge'     => $this->zugaenge(),
            'verwaltungName' => $this->verwaltungName(),
            'sprache'      => $this->webseite['sprache'] ?? 'de',
            'rueckgaengig' => $rueck !== null && (int) $rueck[0]['id'] === (int) $z['id'] ? (int) $rueck[1]['id'] : null,
            'aktuellId'    => isset($zeilen[0]) ? (int) $zeilen[0]['id'] : 0,
        ]);
    }
}
