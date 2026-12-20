*Version 1, Stand 19.12.2026. Dieser Vertrag beschreibt die Schnittstelle zwischen einer Verwaltung (Referenz: Kuratoron Static) und Skaldwerk. Er wurde vor dem Code festgelegt.*

## 1. Grundsätze

- **Nur eine Richtung.** Die Verwaltung ruft Skaldwerk auf. Skaldwerk ruft nie zurück, kennt keine URL der Verwaltung und braucht keinen Zugang zu ihr. Was die Verwaltung wissen will, holt sie per Abfrage (Pull). Rückwege zur Verwaltung laufen allein über den Browser der Person (externe Knöpfe, siehe 4.2).
- **Skaldwerk verwaltet nichts.** Keine Benutzer, Rechte, Kunden oder Tarife. Was eine Person darf, steht in der Sitzung, die die Verwaltung anlegt.
- **Mehrere Verwaltungen möglich.** Jede Verwaltung ist in Skaldwerk mit Schlüsselkennung, öffentlichem Schlüssel, erlaubten IP-Adressen und Name hinterlegt (Einrichtung per Kommandozeile, nicht per API). Eine Webseite gehört genau einer Verwaltung; eine Verwaltung sieht nur ihre Webseiten.
- **Versioniert.** Basis `https://skaldwerk.site/api/v1/` (gleichwertig `https://api.eu01.skaldwerk.online/api/v1/`). Innerhalb von v1 kommen nur Felder hinzu, nie weg; die Verwaltung ignoriert unbekannte Felder.
- **JSON, UTF-8, deutsche Feldnamen, Zeiten als ISO 8601 mit Zeitzone** (`2026-12-19T14:05:00+01:00`). Zähler sind ganze Zahlen. Geld in Cent; Einzelkosten mit bis zu vier Nachkommastellen, Limits und Summen als ganze Cent. **EK** = Einkaufspreis beim KI-Anbieter laut Skaldwerk-Preistabelle, **VK** = EK × Faktor der Webseite (3); Limits gelten immer in VK.

## 2. Absicherung

### 2.1 IP-Filter

Skaldwerk nimmt API-Aufrufe nur von den IP-Adressen (IPv4 und IPv6) an, die zur Schlüsselkennung hinterlegt sind. Andere Absender bekommen 403, noch vor der Signaturprüfung.

### 2.2 Signatur (Ed25519)

Die Verwaltung signiert jeden Aufruf mit ihrem privaten Schlüssel; Skaldwerk prüft mit dem öffentlichen. Skaldwerk kann damit keine Aufrufe fälschen, auch nicht, wenn es kompromittiert ist. Kopfzeilen:

- `X-Skaldwerk-Kid` – Schlüsselkennung der Verwaltung (z. B. `kuratoron-2026-12`); erlaubt den Schlüsselwechsel, indem zwei Kids parallel gültig sind.
- `X-Skaldwerk-Zeit` – Unix-Sekunden des Absenders; höchstens 60 s Abweichung.
- `X-Skaldwerk-Nonce` – 16 Zufallsbytes, hex; Skaldwerk merkt sich Nonces 10 Minuten und lehnt Wiederholungen mit 401 ab.
- `X-Skaldwerk-Signatur` – Base64 der Ed25519-Signatur über die kanonische Zeichenkette.

Kanonische Zeichenkette, Zeilen mit `\n` getrennt, ohne abschließenden Umbruch:

```
METHODE                 z. B. POST
PFAD+QUERY              z. B. /api/v1/webseiten/myen/sitzungen   (Query unverändert, wie gesendet)
ZEIT                    Inhalt von X-Skaldwerk-Zeit
NONCE                   Inhalt von X-Skaldwerk-Nonce
SHA256(BODY) hex        bei leerem Body der Hash der leeren Zeichenkette
```

PHP-Seite: `sodium_crypto_sign_detached()` und `sodium_crypto_sign_verify_detached()`, keine Zusatzbibliothek. Antworten laufen über TLS; Pakete tragen zusätzlich ihre SHA-256 (siehe 5.2).

### 2.3 Idempotenz

POST-Aufrufe dürfen `X-Skaldwerk-Idempotenz` (bis 64 Zeichen) mitsenden. Dieselbe Kennung innerhalb von 24 h liefert die gespeicherte erste Antwort, statt die Aktion zu wiederholen.

## 3. Webseiten

**Kennung:** `[a-z][a-z0-9]{2,11}`, wird Hostname-Label (`myen.skaldwerk.site`). Kuratoron nimmt seine Webseiten-Kennung. Kein Unterstrich, kein Punkt.

| Aufruf | Zweck |
|----|----|
| `POST /webseiten` | Webseite anlegen. Body: `kennung`, `name` (Anzeige), `sprache` (BCP 47, z. B. `de`, für die KI), `startstand` = `coming-soon` (Standard) \| `leer` \| `paket` (danach 3.1), `limit_monat_cent` (Monatslimit in VK-Cent je Kalendermonat für die ganze Webseite, Text und Bilder, alle Personen und API-Zugänge zusammen; null = unbegrenzt), `faktor` (VK = EK × Faktor; 1 = EK gleich VK, 2 = 100 % Aufschlag; Dezimalzahl \> 0, Standard 1), `verlauf_tage` (Schnappschüsse aufbewahren; null = unbegrenzt). Antwort 201 mit dem Webseiten-Objekt. Steht unter der Kennung eine eigene Webseite in der Löschfrist, wird sie wiederhergestellt (Arbeitsstand, Schnappschüsse, Log bleiben): Antwort 200 mit `wiederhergestellt: true`; Name, Sprache und Optionen werden übernommen, der Startstand nicht. Fremde oder aktive Kennung: 409 `kennung_vergeben`. |
| `GET /webseiten` | Liste der eigenen Webseiten (Kennung, Name, angelegt, Arbeitsstand geändert am, letzter Stand). |
| `GET /webseiten/{kennung}` | Eine Webseite samt Arbeitsstand-Kennzahlen (Dateien, Bytes, geändert am, `geaendert_seit_stand` wahr/falsch, laufender KI-Lauf ja/nein, `bearbeitung` = wer gerade die Bearbeitungssperre hält, siehe 10). |
| `PATCH /webseiten/{kennung}` | Name, Sprache, Monatslimit, Faktor, Verlaufstage ändern. Ein neuer Faktor gilt ab dem nächsten Logeintrag; alte Einträge behalten ihren VK. |
| `DELETE /webseiten/{kennung}` | Webseite löschen: Sitzungen enden sofort, Hosts liefern 410. Arbeitsstand, Schnappschüsse und Log bleiben 30 Tage abrufbar (3.2 und 6), dann endgültig weg. `?sofort=1` löscht ohne Frist. |

### 3.1 Arbeitsstand setzen

`PUT /webseiten/{kennung}/arbeitsstand` mit Body `application/zip` ersetzt den Arbeitsstand durch den Inhalt des ZIP (Dateien ab Wurzel, `index.html` erwartet) und legt dafür einen Schnappschuss an. Damit wird z. B. eine gegrabbte Besucherversion aus Kuratoron zur bearbeitbaren Seite. Grenzen: 200 MB je Paket, 5.000 Dateien; Pfade werden normalisiert, `..` und absolute Pfade führen zu 422. 409, wenn gerade ein KI-Lauf läuft.

### 3.2 Arbeitsstand abholen

`GET /webseiten/{kennung}/arbeitsstand` liefert den aktuellen Arbeitsstand als ZIP (Export, Sicherung). Schnappschüsse bleiben in Skaldwerk und werden nicht exportiert; ein Umzug zwischen Verwaltungen ist nicht vorgesehen. Kopfzeile `X-Skaldwerk-Sha256`.

## 4. Sitzungen (Anmeldung)

Eine Sitzung ist die einzige Art, wie eine Person in den Editor kommt. Die Verwaltung legt sie an und bekommt eine Einmal-URL; der Browser der Person wird dorthin geschickt.

### 4.1 Anlegen

`POST /webseiten/{kennung}/sitzungen`

```
{
  "benutzer":   { "id": "benutzer-4711", "name": "Erika Muster" },
  "rechte":     ["bearbeiten", "hochladen", "ki", "stand_einfrieren", "vorschau_kunde"],
  "limit_monat_cent": 500,
  "ki":         { "modelle": ["standard", "gruendlich"] },
  "dauer_min":  480,
  "knoepfe":    [ … siehe 4.2 … ],
  "rueckkehr_url": "https://verwaltung.example/webseiten/myen"
}
```

- `benutzer.id` und `benutzer.name` landen in jedem Logeintrag dieser Sitzung (der Betreiber: „id und name des users erhalten wir mit der anmeldung“). Die ID ist für Skaldwerk eine undurchsichtige Zeichenkette (bis 64 Zeichen).
- `rechte`: `bearbeiten` (Editor, umbenennen, löschen), `hochladen`, `ki` (Prompts auslösen), `stand_einfrieren` (darf in Skaldwerk einen Stand markieren, siehe 5.1), `vorschau_kunde` (Kundenvorschau-Links ausgeben), `api_zugang` (API-Zugänge anlegen und aktivieren, siehe 11). Ohne `bearbeiten` ist die Sitzung nur lesend. Weitere Rechte werden ergänzt, unbekannte lehnt Skaldwerk mit 422 ab.
- `limit_monat_cent` (optional): aktuelles Monatslimit der *Webseite* in VK-Cent je Kalendermonat Europe/Berlin, für Text- und Bildläufe aller Personen und API-Zugänge zusammen. Wird es mitgesendet, überschreibt es den in 3 gesetzten Wert. Es gibt bewusst kein Limit je Person (Entscheidung 19.12.2026: der Kunde zahlt als Vertragsinhaber; eine Agentur mit vier Kunden und je vier Webseiten könnte ein Personenlimit nicht sinnvoll aufteilen). Ist das Limit erschöpft, nimmt der Editor keinen Prompt an und nennt Stand und Rücksetzzeit. Der Editor zeigt der Person nur VK-Beträge.
- `ki.modelle`: welche Stufen die Person wählen darf; `standard` (Sonnet-Klasse) und `gruendlich` (Opus-Klasse). Skaldwerk bildet die Stufen auf konkrete Modelle ab, die Verwaltung kennt keine Modellnamen.
- `dauer_min`: Sitzungsdauer ab Anmeldung, Standard 480, höchstens 1440.
- `rueckkehr_url`: wohin „Abmelden“ und ein Ablauf der Sitzung führen. Nur https.

Antwort 201:

```
{
  "sitzung_id":  "s_7f3a…",
  "anmelde_url": "https://myen.skaldwerk.site/anmelden/k9Xf…(32 Zufallsbytes, base64url)",
  "gueltig_bis": "2026-12-19T14:10:00+01:00"
}
```

Die Anmelde-URL ist 5 Minuten gültig und genau einmal einlösbar. Die Verwaltung leitet den Browser per 302 dorthin; Skaldwerk setzt das Cookie `__Host-skaldwerk` (Secure, HttpOnly, SameSite=Lax, ohne Domain) und öffnet den Editor. Ein zweiter Aufruf der URL zeigt „Link verbraucht“ und den Weg zurück zur `rueckkehr_url`. Wurde der Link nicht eingelöst, verfällt die Sitzung ohne Spuren.

### 4.2 Externe Knöpfe

Skaldwerk kennt keine Verwaltung, zeigt aber je Sitzung die Knöpfe an, die die Verwaltung mitgibt. Jeder Eintrag:

```
{
  "text":      "Neue Besucherversion erstellen",
  "optik":     "primaer",            // primaer | sekundaer | neutral | warnung
  "symbol":    "cloud-upload",       // Tabler-Icon-Name, optional
  "stelle":    "kopf",               // kopf (Leiste oben) | menue (Menü „Mehr“)
  "url":       "https://verwaltung.example/webseiten/myen/kopie-aus-skaldwerk",
  "parameter": { "quelle": "skaldwerk" },   // wird als Query angehängt
  "ziel":      "_self",              // _self | _blank
  "bestaetigung": "Den aktuellen Arbeitsstand als Besucherversion übergeben?"   // optional
}
```

Skaldwerk hängt beim Klick `sitzung_id` und `kennung` als Query an, damit die Verwaltung den Aufruf zuordnen kann. Es führt keine Aktion selbst aus; der Browser geht zur URL, und die Verwaltung entscheidet dort (z. B. ruft Kuratoron dann 5.1 und 5.2 auf). Höchstens 8 Knöpfe. `PATCH /sitzungen/{id}` kann `knoepfe` und `rechte` einer laufenden Sitzung ändern.

### 4.3 Sitzungen beenden und einsehen

|  |  |
|----|----|
| `GET /webseiten/{kennung}/sitzungen` | Laufende Sitzungen: ID, Benutzer, angemeldet seit, zuletzt aktiv, IP, Browser. |
| `DELETE /sitzungen/{id}` | Eine Sitzung beenden (z. B. Person aus der Zugangsliste entfernt). Der Editor zeigt beim nächsten Aufruf „Sitzung beendet“ und die Rückkehr-URL. |
| `DELETE /webseiten/{kennung}/sitzungen` | Alle Sitzungen der Webseite beenden. |

## 5. Stände und Pakete (Besucherversion)

Skaldwerk kennt nur Schnappschüsse (Rückgängig) und **Stände**: ein Stand ist ein eingefrorener, nummerierter Schnappschuss, den die Verwaltung abholt und daraus ihre Besucherversion macht. Was danach mit dem Paket geschieht, ist Sache der Verwaltung.

### 5.1 Stand einfrieren

`POST /webseiten/{kennung}/staende` mit `benutzer` (id, name – wer es ausgelöst hat) und optional `bemerkung`. Skaldwerk wartet bis 30 s auf das Ende eines laufenden KI-Laufs, sonst 409 `ki_lauf_aktiv`. Antwort 201:

```
{
  "nummer":      12,
  "schnappschuss_kennung": "261220-k7mq-x3hd",
  "erstellt_am": "2026-12-19T14:07:31+01:00",
  "dateien":     38,
  "bytes":       1843211,
  "sha256":      "9c1f…",
  "warnungen":   ["index.html fehlt"],
  "paket_url":   "/api/v1/webseiten/myen/staende/12/paket",
  "gueltig_bis": "2027-01-18T14:07:31+01:00"
}
```

Ins Skaldwerk-Log kommt „Stand 12 eingefroren und übergeben an \<Verwaltung\>“ mit dem Benutzer. Eine Person mit Recht `stand_einfrieren` kann im Editor denselben Stand vorab markieren; eingefroren wird trotzdem erst durch diesen Aufruf. Stände sind unveränderlich und 30 Tage abrufbar, danach bleibt nur der Logeintrag.

### 5.2 Paket abholen

`GET /webseiten/{kennung}/staende/{nummer}/paket` liefert `application/zip`, Dateien ab Wurzel, Kopfzeile `X-Skaldwerk-Sha256`. Das Paket ist die fertige Besucherversion: SSI-Markierungen `<!--#include virtual="/teile/…" -->` in HTML-Dateien sind durch den Inhalt der Teildatei ersetzt, der Ordner `teile/` fehlt im Paket (seit 20.12.2026). Der Arbeitsstand (3.2) und die Schnappschüsse bleiben Quelle mit Markierungen. Die Verwaltung prüft die Summe gegen 5.1, bevor sie das Paket verwendet. `GET /webseiten/{kennung}/staende` listet die Stände.

### 5.3 Hinweis auf ungesicherte Arbeit

Damit Kuratoron auf seiner Webseitenseite „Arbeitsstand seit Stand 12 geändert“ zeigen kann, pollt es `GET /webseiten/{kennung}` (3); das Feld `geaendert_seit_stand` genügt dafür. Kein Rückruf.

## 6. Log und Verbrauch

|  |  |
|----|----|
| `GET /webseiten/{kennung}/log?seit=…&bis=…&seite=…` | Logeinträge, neueste zuerst, 200 je Seite: `zeit`, `benutzer` {id, name}, `aktion` (datei_geaendert, datei_hochgeladen, datei_geloescht, umbenannt, ki_lauf, rueckgaengig, stand_eingefroren, vorschau_ausgegeben, anmeldung, abmeldung), `details`, bei KI-Läufen zusätzlich `modell_stufe`, `modell`, `token_ein`, `token_aus`, `token_cache`, `kosten_ek_cent`, `kosten_vk_cent`, `faktor`, `dauer_s`, `dateien_geaendert`, `ergebnis` (ok \| abgelehnt \| abgebrochen \| fehler), `schnappschuss_vorher`, `schnappschuss_nachher`. Der Prompttext selbst ist dabei (bis 10.000 Zeichen). |
| `GET /webseiten/{kennung}/verbrauch?von=2026-12-01&bis=2026-12-31` | Summen je Tag und je Benutzer: Läufe, `token_ein`, `token_aus`, Bilder (Anzahl, Megapixel), `kosten_ek_cent`, `kosten_vk_cent`; dazu heutiger VK-Verbrauch gegen das Monatslimit. |
| `GET /verbrauch?von&bis` | Dasselbe über alle Webseiten der Verwaltung, je Webseite eine Zeile – für Abrechnung und Kontrolle. |

EK rechnet Skaldwerk aus einer hinterlegten Preistabelle je Modell (Token-Preise, Bildpreise je Megapixel oder Bild, Wechselkurs für Dollar-Preise als Konstante mit Datum); VK = EK × Faktor der Webseite zum Zeitpunkt des Laufs. Die Verwaltung rechnet mit VK ab und sieht am EK ihre Marge.

## 7. Prüfen und Fehler

|  |  |
|----|----|
| `GET /ping` | Prüft IP-Filter und Signatur in einem Schritt. Antwort: `verwaltung` (Name zur Kid), `zeit` (Serverzeit), `version` (Skaldwerk-Version), `abweichung_s` (Uhrenabstand). |
| `GET /status` | Zustand des Servers für die Serverübersicht der Verwaltung (20.12.2026): `gesund` (bool) und `stoerungen` (Liste), `version` {skaldwerk, commit, php, datenbank}, `system` (CPU, Last 1/5/15, RAM, Speicher, Laufzeit, Adressen, Software – Felder wie `tools/systemwerte.sh`), `dienste` {ki_worker, aufraeumen_timer, apache2, mysql, aufraeumen_naechster, aufraeumen_letzter}, `zertifikate` [{host, gueltig_bis, tage}], `zahlen.gesamt` und `zahlen.eigene` (Webseiten, in Löschfrist, aktive Sitzungen, KI-Läufe wartend/laufend/heute, Kosten heute EK/VK, Stände, Schnappschüsse; gesamt zusätzlich Blobs und Verwaltungen), `protokoll_heute` {critical, error, letzter_fehler}, `ablage` {pfad, frei_bytes, gesamt_bytes}. Dauert etwa eine Sekunde (CPU-Messung). |

Fehler kommen als `{ "fehler": { "code": "…", "meldung": "…" } }`:

| HTTP | code | Bedeutung |
|----|----|----|
| 401 | `signatur`, `zeit`, `nonce_wiederholt` | Signatur falsch, Zeit außerhalb 60 s, Nonce schon gesehen |
| 403 | `ip`, `kid`, `fremde_webseite` | Absender nicht erlaubt, Kid unbekannt oder gesperrt, Webseite gehört einer anderen Verwaltung |
| 404 | `nicht_gefunden` | Webseite, Sitzung, Stand |
| 409 | `kennung_vergeben`, `ki_lauf_aktiv`, `geloescht` | Konflikt mit dem Zustand |
| 413 | `zu_gross` | Paket oder Datei über der Grenze |
| 422 | `ungueltig` | Feldfehler; `felder` nennt sie einzeln |
| 429 | `zu_viele_aufrufe` | Mehr als 600 Aufrufe je Minute je Kid |

## 8. Ablauf aus Sicht von Kuratoron

1.  **Webseite auf Betriebsart Skaldwerk stellen:** `POST /webseiten` mit der Kuratoron-Kennung; wahlweise `PUT …/arbeitsstand` mit der letzten Besucherversion als Startstand.
2.  **Knopf „In Skaldwerk bearbeiten“:** Kuratoron prüft die Zugangsliste, ruft `POST …/sitzungen` mit Benutzer, Rechten, Monatslimit und Knöpfen auf und leitet den Browser auf die Anmelde-URL (neuer Tab).
3.  **Arbeiten in Skaldwerk** ohne jeden Kontakt zu Kuratoron. Der mitgegebene Knopf „Neue Besucherversion erstellen“ führt zurück auf die Kuratoron-Seite.
4.  **Besucherversion:** Kuratoron ruft `POST …/staende` auf, lädt das Paket über `GET …/paket`, prüft die SHA-256 und legt daraus wie bei der Zwischenseite aus Vorlage eine Version an (Anstoßer = Benutzer, Bemerkung „Skaldwerk Stand 12“). Freigabe und Verteilung wie bisher.
5.  **Rechte entzogen:** `DELETE /sitzungen/{id}`. **Webseite gelöscht:** `DELETE /webseiten/{kennung}`.
6.  **Abrechnung und Anzeige:** `GET …/verbrauch` monatlich, `GET /webseiten/{kennung}` im 5-Sekunden-Poller der Webseitenseite für den Hinweis auf ungesicherte Änderungen.

## 10. Bearbeitungssperre: eine Hand zur Zeit

*Entscheidung Entscheidung 19.12.2026: „das mit der parallelität überlassen wir dem user. sobald ein token aktiv ist, ist die ganze oberfläche read only. auch kann nur ein nutzer zur zeit eine seite bearbeiten.“*

- Je Webseite gibt es genau eine **Bearbeitungssperre**. Inhaber ist entweder eine Sitzung (Person im Editor) oder ein aktiver API-Zugang (11). Wer sie nicht hält, sieht alles, kann aber nichts ändern; der Editor zeigt oben „Nur lesen – \<Name\> bearbeitet seit 14:02“ bzw. „Nur lesen – API-Zugang ‚Projekt X‘ ist bis 23:59 aktiv“.
- **Erwerb durch eine Person:** beim Betreten des Editors mit Recht `bearbeiten`, wenn die Sperre frei ist. **Freigabe:** Abmelden, Sitzungsende, 30 Minuten ohne Aktion, oder Übernahme.
- **Übernahme:** Eine zweite Person mit Recht `bearbeiten` kann „Bearbeitung übernehmen“ drücken; die bisherige Inhaberin wird sofort nur-lesend und sieht, wer übernommen hat. Keine Rückfrage beim Inhaber, das regeln die Menschen untereinander. Nicht möglich, solange ein KI-Lauf läuft (erst abwarten oder abbrechen) oder ein API-Zugang aktiv ist (erst deaktivieren).
- **API-Zugang:** „Heute aktivieren“ erwirbt die Sperre bis 23:59:59 Europe/Berlin; geht nur, wenn sie frei ist oder die aktivierende Person sie selbst hält. Während der Aktivität ist die Oberfläche für alle nur lesend, auch für die Person, die aktiviert hat. „Jetzt deaktivieren“ im Editor gibt die Sperre frei. Je Webseite höchstens ein aktiver API-Zugang.
- **Verwaltungs-API:** `GET /webseiten/{kennung}` liefert `bearbeitung` = { `art`: frei \| sitzung \| api_zugang, `inhaber` (Name bzw. Bemerkung), `seit`, `zuletzt_aktiv`, `bis` }. `DELETE /webseiten/{kennung}/bearbeitung` löst die Sperre im Notfall (API-Zugang wird dabei deaktiviert, Sitzung wird nur-lesend).

## 11. Bearbeitungs-API (für KI-Agenten auf Projektservern)

*Entscheidung 19.12.2026: Projekte, in denen die KI das Fachwissen hat, sollen Skaldwerk-Seiten direkt ändern können, ohne Daten hin- und herzukopieren – „genau als wenn ein user das gemacht hätte“.*

### 11.1 Zugang anlegen und aktivieren (im Editor)

- Eine Person mit Recht `api_zugang` legt im Editor einen Zugang an: **Bemerkung** (Pflicht, z. B. „Claude auf projekt-de03“), optional **IP-Liste** des Projektservers, **Rechte** als Teilmenge der eigenen ohne `stand_einfrieren`, `vorschau_kunde` und `api_zugang`.
- Das Token (`sw_` + 32 Zufallsbytes base64url) wird **genau einmal** angezeigt; Skaldwerk speichert nur den SHA-256. Es verfällt nicht von selbst, ist aber nur an aktivierten Tagen benutzbar.
- **Aktivieren** geht nur im Editor („Heute aktivieren“), nie über die API, und gilt bis 23:59:59 Europe/Berlin; es erwirbt die Bearbeitungssperre (10). Am nächsten Tag wird derselbe Zugang wieder aktiviert, ohne neues Token. „Jetzt deaktivieren“ beendet den Tag vorzeitig.
- Liste im Editor: Bemerkung, angelegt von, zuletzt benutzt, aktiv bis, Knöpfe Aktivieren/Deaktivieren/Löschen. Zugänge bleiben bestehen, bis eine Person sie löscht – keine automatische Löschung wegen Inaktivität (Stefan, 20.12.2026). Zur Laufzeit gelten höchstens die aktuellen Rechte der zugeordneten Person (Schnitt mit der jüngsten Sitzung dieser Person für die Webseite).
- **Verwaltungs-API:** `GET /webseiten/{kennung}/api-zugaenge` (Liste wie oben, ohne Token) und `DELETE /api-zugaenge/{id}`. Wer aus der Zugangsliste fliegt, darf keinen aktiven Zugang hinterlassen; Kuratoron löscht beim Entfernen einer Person deren Zugänge.
- **Log:** Jede Aktion erscheint mit Akteur „API-Zugang ‚Bemerkung‘“ und der anlegenden Person (`benutzer` = Anlegerin, zusätzlich `zugang` = Bemerkung) – auch im Log der Verwaltungs-API (6). Kosten zählen in VK-Cent auf das Monatslimit der Webseite; ein eigenes Limit hat der Zugang nicht.

### 11.2 Aufrufe

Basis `https://api.eu01.skaldwerk.online/api/bearbeitung/v1/` (seit 21.12.2026 eigener API-Host, die Webseite ergibt sich aus dem Token; weiterhin auch `https://<kennung>.skaldwerk.site/api/bearbeitung/v1/`), Kopfzeile `Authorization: Bearer sw_…`, nie Token in der URL. Nur HTTPS. Pfade sind relativ zur Wurzel des Arbeitsstands; `..`, absolute Pfade und Steuerzeichen → 422.

| Aufruf | Zweck |
|----|----|
| `GET /anleitung` | **Ohne Token abrufbar.** Klartext (Markdown) mit dieser Tabelle, Feldern und Beispielen, geschrieben für eine KI, die die API noch nie gesehen hat. Dem Agenten auf dem Projektserver genügen diese URL und das Token. |
| `GET /webseite` | Kennung, Name, Sprache, Bearbeitungssperre, Zugang (Bemerkung, aktiv bis), Monatslimit der Webseite in VK-Cent und im laufenden Monat verbraucht, `vorschau_url`. |
| `GET /dateien` | Alle Dateien: Pfad, Bytes, geändert am, SHA-256, Texttyp ja/nein. |
| `GET /dateien/{pfad}` | Dateiinhalt roh mit passendem Content-Type. |
| `PUT /dateien/{pfad}` | Datei anlegen oder ganz ersetzen (Body = Inhalt, auch binär; bis 50 MB). Fehlende Ordner entstehen. |
| `POST /dateien/{pfad}/ersetzen` | Body { `alt`, `neu`, `alle`: false }: ersetzt genau eine Fundstelle, 409 `mehrdeutig` bzw. 404 `nicht_gefunden`, wenn `alt` mehrfach oder gar nicht vorkommt. Mit `alle` = true alle Fundstellen. |
| `POST /dateien/{pfad}/umbenennen` | Body { `neu` }. |
| `DELETE /dateien/{pfad}` | Datei löschen. |
| `POST /dateien` | ZIP hochladen und entpacken (Body `application/zip`, Query `?ersetzen=1` leert vorher den Arbeitsstand). |
| `GET /schnappschuesse` | Verlauf: ID, Zeit, Akteur, Aktion, geänderte Dateien. |
| `POST /schnappschuesse` | Body { `bemerkung` }: Schnappschuss von Hand anlegen (z. B. vor einer größeren Änderung). |
| `POST /schnappschuesse/{id}/zurueck` | Arbeitsstand auf diesen Schnappschuss setzen (legt vorher selbst einen an). |
| `POST /ki-laeufe` | Body { `prompt`, `stufe`: standard \| gruendlich } → **202** { `lauf_id` }. Läuft im Hintergrund; 409 `ki_lauf_aktiv`, wenn schon einer läuft; 429 `limit_monat`, wenn das Monatslimit der Webseite (VK-Cent) erschöpft ist. |
| `GET /ki-laeufe/{id}` | `status` (wartet \| laeuft \| fertig \| abgelehnt \| abgebrochen \| fehler), `zaehler` { werkzeugaufrufe, dateien_geaendert, sekunden }, am Ende `ergebnis` (Erklärtext des Modells), `dateien`, `token_ein`, `token_aus`, `kosten_vk_cent`, `schnappschuss_vorher`/`nachher`. Abfragen im Abstand von 2–5 s. |
| `DELETE /ki-laeufe/{id}` | Lauf abbrechen; der Arbeitsstand bleibt auf dem Stand des letzten vollständigen Werkzeugaufrufs, Rückgängig über den Schnappschuss davor. |
| `GET /vorschau` | { `url` }: eigener Zufallshost des Zugangs, ohne Cookie abrufbar, gültig solange der Zugang aktiv ist, nur für ihn. Damit prüft die KI ihr Ergebnis selbst. Kundenvorschau-Links gibt es ausschließlich im Editor (Entscheidung 19.12.2026). |
| `GET /log?seit=…` | Logeinträge der Webseite wie in 6. |

**Nicht enthalten, bewusst:** Stände einfrieren, Besucherversionen, Kundenvorschau-Links, Zugänge verwalten. Die Freigabe bleibt bei Menschen in der Verwaltung.

### 11.3 Fehler und Grenzen

| HTTP | code | Bedeutung |
|----|----|----|
| 401 | `token_ungueltig` | Token unbekannt oder gelöscht |
| 401 | `zugang_inaktiv` | Heute nicht aktiviert. `meldung`: „Bitte den API-Zugang ‚…‘ in Skaldwerk unter Zugänge für heute aktivieren.“ – so kann der Agent dem Menschen sagen, was fehlt. |
| 403 | `ip`, `recht_fehlt` | Absender nicht in der IP-Liste; Recht nicht im Zugang |
| 409 | `gesperrt`, `ki_lauf_aktiv`, `mehrdeutig` | Sperre hält jemand anderes (kann nach einem Notfall-Löschen durch die Verwaltung vorkommen); Lauf läuft; Ersetzen nicht eindeutig |
| 413 / 422 / 429 | `zu_gross`, `ungueltig`, `limit_monat`, `zu_viele_aufrufe` | Datei \> 50 MB; Feld- oder Pfadfehler; Limits; mehr als 300 Aufrufe je Minute je Zugang |

### 11.4 Umgesetzt (19.12.2026)

Zusätzlich zum Vertragstext: `GET /webseiten/{kennung}/vorschauen?gueltig=1` listet die Kundenvorschau-Links der Webseite (id, url solange gültig, kommentar, ausgegeben_von, angelegt_am, gueltig_bis, widerrufen_am), `DELETE /vorschauen/{id}` widerruft einen; beides für die Verwaltung, ausgegeben werden die Links nur im Editor (Tab „Kundenvorschau“, Dauer 1/7/30 Tage). Im Bearbeitungs-API-Status heißt der Lauf `lauf_id`, `zaehler` enthält zusätzlich `schritte` und `letzte_aktion`; `GET /webseite` liefert außerdem `stilprofil`, `ki_lauf_aktiv` und `kennzahlen`. `PUT /dateien/{pfad}` antwortet 201 beim Anlegen, 200 beim Ändern, `geaendert: false` bei gleichem Inhalt. Die Anleitung liegt unter `https://<kennung>.skaldwerk.site/api/bearbeitung/v1/anleitung`.

## 12. Geklärte Fragen

*Alle drei offenen Punkte hat der Betreiber am 19.12.2026 entschieden:*

- **Kundenvorschau per API:** nein. Die Bearbeitungs-API bekommt genau eine Vorschau-URL für sich selbst; Kundenvorschau-Links entstehen nur im Editor.
- **Export des Schnappschuss-Verlaufs:** nein. Schnappschüsse gibt es nur in Skaldwerk, ein Umzug ist nicht geplant.
- **Limit je Person:** nein. Aktuell nur ein Monatslimit je Webseite, denn der Kunde zahlt die Token als Vertragsinhaber; ein Personenlimit ließe sich für eine Agentur mit vielen Kunden und Webseiten nicht aufteilen.
- **Einheit des Limits:** Cent (VK), nicht Token. Je Webseite ein Faktor EK→VK (1 = kein Aufschlag, 2 = 100 % Gewinn); Text und Bilder laufen auf dieselbe Skala.

## 13. Bilder und Grafiken mit KI

*Entscheidung 19.12.2026: „von anfang an eine möglichkeit einbauen um mit ki bilder und grafiken erstellen und bearbeiten zu können.“*

### 13.1 Bild-Anbieter-Schnittstelle

Wie bei den Textmodellen liegt zwischen Skaldwerk und dem Anbieter eine eigene Schicht mit drei Vorgängen: `erzeugen` (Prompt, Format, Anzahl Varianten), `bearbeiten` (Bild + Anweisung, optional Maske und Referenzbilder), `beschreiben` (Bild → Text, für Alt-Texte und zur Kontrolle; läuft über das Textmodell, das Bilder sehen kann). Stufen wie beim Text: `standard` und `gruendlich`; Skaldwerk bildet sie auf konkrete Modelle ab.

- **Standard:** FLUX.2 \[klein\] 4B im IONOS AI Model Hub – erzeugen und bearbeiten über die OpenAI-kompatiblen Endpunkte `/v1/images/generations` und `/v1/images/edits`, Abrechnung je Megapixel (≈ 1,3 Cent für das erste MP), Daten in Deutschland, derselbe Anbieter wie die spätere Text-Sparstufe. FLUX.1 \[schnell\] (≈ 2,9 Cent je Bild) für schnelle Entwürfe.
- **Gründlich:** noch zu wählen zwischen gpt-image-2 (OpenAI; stark bei Text im Bild, Logos und Anweisungen in Alltagssprache, ≈ 5–20 Cent je Bild) und FLUX.2 \[pro\] (Black Forest Labs, ≈ 3 Cent). Entscheidung nach Probeläufen mit echten Webseiten-Motiven; Datenschutz ist laut der Betreiber hier kein Hindernis.

### 13.2 Im Editor

- **Bild erzeugen:** Prompt, Format (quer 16:9, hoch 3:4, quadratisch, Banner 3:1), Stufe, 1–4 Varianten; Auswahl wird unter `bilder/<name>.webp` abgelegt (Umwandlung nach WebP, dazu JPEG-Rückfall), Prompt und Modell landen im Log und in einer Begleitdatei `bilder/<name>.json`, damit das Bild später weiterbearbeitet werden kann.
- **Bild bearbeiten:** vorhandenes Bild wählen, Anweisung eingeben („Himmel blauer“, „Text auf dem Schild ändern“), optional eine Maske im Browser pinseln; das Ergebnis ersetzt das Bild oder wird daneben abgelegt. Jeder Schritt ist ein Schnappschuss, also rückgängig.
- **Stilprofil je Webseite:** ein kurzer Text (Farben, Stimmung, Stil, was nie vorkommen soll), der jedem Bild-Prompt vorangestellt wird, damit die Bilder einer Seite zusammenpassen. Pflege im Editor, Vorbelegung aus dem Text-KI-Prompt möglich.
- **Ohne KI, aber nötig:** Zuschneiden, Skalieren, Formatwandlung und Größenvarianten (z. B. 480/960/1920 px) über PHP-Bildfunktionen (Imagick/GD), damit die erzeugten Bilder webtauglich sind.

### 13.3 Im Text-KI-Lauf

Das Textmodell bekommt drei weitere Werkzeuge: `bild_erzeugen(prompt, format, dateiname)`, `bild_bearbeiten(pfad, anweisung)` und `bild_ansehen(pfad)`. Damit entsteht aus „Startseite für ein Café mit passendem Titelbild“ die Seite samt Bild in einem Lauf, das Modell kann Alt-Texte schreiben und prüfen, ob ein Bild zum Text passt. Bildkosten laufen im selben Logeintrag mit.

### 13.4 Bearbeitungs-API

|  |  |
|----|----|
| `POST /bilder/erzeugen` | Body { `prompt`, `format`, `stufe`, `anzahl` (1–4), `dateiname` } → 202 { `lauf_id` }; Ergebnis über `GET /ki-laeufe/{id}` mit `art` = bild und den Pfaden der Varianten. |
| `POST /bilder/{pfad}/bearbeiten` | Body { `anweisung`, `stufe`, `maske` (PNG base64, optional), `ersetzen` (true \| false) } → 202 wie oben. |
| `POST /bilder/{pfad}/ableiten` | Ohne KI: { `breite`, `hoehe`, `ausschnitt`, `format` } → neue Datei, sofort (200). |

### 13.5 Kosten und Limit

Bilder werden je Bild bzw. Megapixel eingekauft, Text je Token. Beides landet als EK in Cent im Logeintrag und wird mit dem Faktor der Webseite zum VK; das Monatslimit (3, 4.1) ist ein VK-Betrag in Cent und deckt Text und Bilder gemeinsam ab. Keine Token-Äquivalente (Entscheidung 19.12.2026).

### 13.6 Ablage

Bilder liegen im Arbeitsordner und damit in Schnappschüssen und Ständen. Der Schnappschuss-Speicher legt Dateien inhaltsadressiert (SHA-256) ab, damit ein unverändertes Bild in hundert Schnappschüssen nur einmal Platz braucht. Grenze je Bild 20 MB, je Webseite als Teil des Arbeitsstand-Limits.

## 14. Eigenständiges Hosting (vorbereitet, noch nicht aktiv)

*Entscheidung 19.12.2026: Skaldwerk ist eine unabhängige Hosting-Lösung. Mit Kuratoron wird sie mit Besucherversion oder Durchleitung kombiniert; mit einem anderen Verwaltungssystem liefert Skaldwerk die Seite selbst öffentlich aus. PHP-Hosting gibt es nicht. Vorerst gehen wir von der Kombination mit der Besucherversion aus; alles Neue wird aber darauf ausgelegt.*

Felder an der Webseite (3), bei `POST` und `PATCH` annehmbar, in der Antwort unter `hosting`:

| Feld | Bedeutung |
|----|----|
| `oeffentlich` (bool, Standard false) | Skaldwerk liefert die Seite selbst öffentlich aus. Jederzeit änderbar. |
| `oeffentlich_stand` (int \| null) | Nummer des veröffentlichten Stands (5); null = neuester Stand. Ausgeliefert wird nie der Arbeitsstand. |
| `zugriffslog_stunden` (int 0–2160, Standard 72) | Aufbewahrung des Zugriffsprotokolls; ältere Einträge werden stündlich gelöscht. 0 = kein Protokoll. |
| `nicht_oeffentlich_url` (https \| null) | Weiterleitungsziel, solange die Seite nicht öffentlich ist; ohne Angabe eine Hinweisseite. |

`hosting.aktiv` in der Antwort sagt, ob die öffentliche Auslieferung auf diesem Skaldwerk schon möglich ist (derzeit false).

**Geplant, noch nicht festgelegt:** öffentlicher Standardhost (Vorschlag `<kennung>.skaldwerk.online`, Kundendomains per CNAME mit eigenem Zertifikat), Zugriffsprotokoll als Tabelle mit allem, was sonst im Access-Log stünde (Zeit, Host, Pfad, Status, Bytes, Referer, User-Agent, IP, Dauer, Land) und Aufrufe `GET /webseiten/{kennung}/zugriffe?seit&bis&seite` sowie `GET /webseiten/{kennung}/zugriffe/summen?von&bis&je=tag|pfad|status|land` für Auswertungen und KI-Suche in der Verwaltung. Editor- und Vorschauzugriffe werden nicht protokolliert.
