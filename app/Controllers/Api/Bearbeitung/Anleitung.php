<?php

declare(strict_types=1);

namespace App\Controllers\Api\Bearbeitung;

use App\Libraries\Hostweiche;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/** GET /api/bearbeitung/v1/anleitung – ohne Token, Markdown für eine KI, die die API noch nie gesehen hat. */
class Anleitung extends Controller
{
    /** 404 auf dem API-Host: JSON statt HTML */
    public function unbekannt(): ResponseInterface
    {
        return \App\Libraries\ApiFehler::antwort($this->response, 404, 'nicht_gefunden', 'Unbekannter Aufruf. Bearbeitungs-API: /api/bearbeitung/v1/ (Anleitung: /api/bearbeitung/v1/anleitung), Verwaltungs-API: /api/v1/.');
    }

    public function index(): ResponseInterface
    {
        $basis = Hostweiche::apiUrl('/api/bearbeitung/v1');
        $text = <<<MD
# Skaldwerk Bearbeitungs-API v1

Du bearbeitest eine kleine statische Webseite (HTML, CSS, JS, Bilder) direkt in ihren Dateien.
Basis-URL: `{$basis}/` · Kopfzeile bei jedem Aufruf außer dieser Anleitung: `Authorization: Bearer sw_…` (das Token hat dir ein Mensch gegeben; nie in URLs, nur HTTPS).
Gemeinsame Seitenteile: Kopf und Fuß liegen in `teile/kopf.html` und `teile/fuss.html` und stehen in jeder Seite als `<!--#include virtual="/teile/kopf.html" -->` (SSI-Schreibweise). Skaldwerk setzt das in Vorschau und Besucherversion zusammen; `teile/` wird nicht veröffentlicht. Nutze das bei mehreren Seiten, ändere Kopf und Fuß nur dort.
Antworten sind JSON (außer Dateiinhalte). Fehler: `{"fehler":{"code":"…","meldung":"…"}}`. Pfade sind relativ zur Wurzel der Webseite, ohne führenden Schrägstrich, kein `..`.

## Erst lesen, dann ändern
1. `GET /webseite` – Name, Sprache, Stilprofil, ob du die Bearbeitung hältst (`bearbeitung.eigene`), Monatslimit und Verbrauch, `vorschau_url`.
2. `GET /dateien` – alle Dateien mit Pfad, Bytes, SHA-256, `text` (ja/nein).
3. `GET /dateien/{pfad}` – Inhalt roh (Content-Type passend).

## Ändern (braucht Recht `bearbeiten` und die Bearbeitung)
| Aufruf | Body | Wirkung |
|---|---|---|
| `PUT /dateien/{pfad}` | Dateiinhalt roh (auch binär, ≤ 50 MB) | anlegen oder ganz ersetzen; Ordner entstehen von selbst. 201 neu / 200 geändert |
| `POST /dateien/{pfad}/ersetzen` | `{"alt":"…","neu":"…","alle":false}` | ersetzt genau eine Fundstelle; 409 `mehrdeutig`, wenn `alt` mehrfach vorkommt (dann mehr Kontext oder `"alle":true`); 404, wenn gar nicht |
| `POST /dateien/{pfad}/umbenennen` | `{"neu":"neuer/pfad.html"}` | umbenennen oder verschieben |
| `DELETE /dateien/{pfad}` | – | löschen (im Verlauf wiederherstellbar) |
| `POST /dateien` | ZIP roh, `Content-Type: application/zip`; `?ersetzen=1` leert vorher alles | entpacken |

Nicht erlaubt sind Serverskripte (php, cgi, sh …): 422. Jede Änderung legt automatisch einen Schnappschuss an.

## Verlauf
- `GET /schnappschuesse` – Verlauf (jeder Eintrag mit `kennung` yymmdd-xxxx-xxxx) mit `geaendert` (neu/geaendert/geloescht je Schnappschuss).
- `POST /schnappschuesse` `{"bemerkung":"vor dem Umbau"}` – Schnappschuss von Hand, z. B. vor einer größeren Änderung.
- `POST /schnappschuesse/{id}/zurueck` – Arbeitsstand auf diesen Schnappschuss zurücksetzen (legt vorher selbst einen an).

## KI-Aufträge im Hintergrund (Recht `ki`)
- `POST /ki-laeufe` `{"prompt":"…","stufe":"standard|gruendlich"}` → 202 `{"lauf_id":"k_…"}`. Ein Sprachmodell in Skaldwerk arbeitet dann selbst in den Dateien. 409 `ki_lauf_aktiv`, wenn einer läuft; 429 `limit_monat`, wenn das Monatslimit erschöpft ist.
- `GET /ki-laeufe/{id}` – `status` wartet | laeuft | fertig | fehler | abgebrochen, `zaehler`, am Ende `ergebnis` (Erklärtext), `dateien`, `kosten_vk_cent`; `quellen` (Pfad → URL externer Medien) und dann `hinweis` (Nutzungsrechte und gesetzliche Bestimmungen eigenverantwortlich prüfen). Alle 2–5 s abfragen.
- `DELETE /ki-laeufe/{id}` – abbrechen.
- Bilder: `POST /bilder/erzeugen` `{"prompt":"…","format":"quer|hoch|quadrat|banner","anzahl":1,"dateiname":"titelbild"}` → 202; Ergebnis `bilder/<name>.webp` (mehrere: `bilder/entwuerfe/<name>-n.webp`). `POST /bilder/{pfad}/bearbeiten` `{"anweisung":"…","ersetzen":false,"maske":"<PNG base64, optional>"}` → 202. `POST /bilder/{pfad}/ableiten` `{"breite":480,"format":"jpg"}` → sofort, ohne KI.

## Prüfen
`GET /vorschau` → `{"url":"https://xxxx-xxxx-<kennung>.skaldwerk.site/"}`: dein eigener Vorschauhost, ohne Cookie abrufbar, zeigt den Arbeitsstand. Hol dir Seiten dort und prüfe dein Ergebnis selbst. `GET /log?seit=2026-12-19` zeigt das Protokoll.

## Regeln
- Du änderst nur, was der Auftrag verlangt; Texte in der Sprache der Webseite; keine externen Skripte oder Fonts einbinden.
- Bevor du viel änderst: `POST /schnappschuesse` mit Bemerkung.
- 401 `zugang_inaktiv` heißt: Ein Mensch muss den Zugang in Skaldwerk unter „Zugänge“ für heute aktivieren – sag ihm das mit der `meldung` aus der Antwort. 409 `gesperrt`: jemand anderes hält gerade die Bearbeitung.
- Höchstens 300 Aufrufe je Minute. Stände einfrieren, Besucherversionen veröffentlichen und Zugänge verwalten können nur Menschen in der Verwaltung.
MD;

        return $this->response->setHeader('Content-Type', 'text/markdown; charset=utf-8')->setHeader('Cache-Control', 'no-store')->setHeader('X-Robots-Tag', 'noindex')->setBody($text . "\n");
    }
}
