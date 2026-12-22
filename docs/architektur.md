# Skaldwerk – Architektur, Gestaltung und Komponenten

Stand 20.12.2026 (UI-Auftrag, Phase 1). Ergänzt [api-vertrag.md](api-vertrag.md); die Grundregeln stehen in [../CLAUDE.md](../CLAUDE.md).

## 1. Unabhängigkeit von Verwaltungssystemen

Skaldwerk ist eine eigenständige Anwendung; ein übergeordnetes Verwaltungssystem bindet sie an. Kuratoron Static ist
das erste, weitere müssen ohne Kernänderung folgen können.

| Aufgabe | Verwaltungssystem | Skaldwerk |
|---|---|---|
| Anmeldung, Identität | legt Sitzungen per signierter API an (Vertrag 4) | löst Einmal-URL ein, setzt `__Host-`-Cookie |
| Berechtigungen | gibt `rechte` je Sitzung mit | prüft sie serverseitig bei jeder Aktion |
| Konditionen, Monatslimit | `faktor`, `limit_monat_cent` | rechnet EK → VK, hält das Limit ein |
| Veröffentlichung, öffentliche Versionen | holt Übergabestände ab, veröffentlicht | friert Stände ein, leitet bei „Online stellen“ nur weiter |
| Website-Erstellung, KI, Bilder, Dateien, Verlauf, Vorschau, Kundenvorschau, API-Zugänge | – | vollständig |

Integrationsmechanismen, über die alles Verwaltungsspezifische läuft:

- `verwaltungen`: Schlüsselkennung, öffentlicher Schlüssel, IP-Liste, **`anzeigename`** (Name in der Oberfläche; Fallback `name`).
- Sitzung: `benutzer`, `rechte`, `ki.modelle`, `dauer_min`, `knoepfe` (externe Knöpfe, Vertrag 4.2; `parameter.online=1` kennzeichnet den Veröffentlichungsknopf), `rueckkehr_url`, `limit_monat_cent`.
- Webseite: `sprache`, `faktor`, `limit_monat_cent`, `verlauf_tage` (Aufbewahrungsdauer), `stilprofil`.

Nicht erlaubt: feste Namen/URLs im allgemeinen Code, Statusabfragen an die Verwaltung, Anzeige eines Veröffentlichungsstatus,
Abhängigkeit von der Erreichbarkeit der Verwaltung während der Bearbeitung.

## 2. Hostschema und Sicherheit

`<domain>` = Apex (Verwaltungs-API), `<kennung>.<domain>` = Editor (Sitzungscookie), `<zufall>-<kennung>.<domain>` = Vorschau
(Arbeits-, Kunden- und API-Vorschau; ohne Cookie, befristet, widerrufbar). Vorschauen erhalten nur das Auto-Aktualisieren-Skript.

## 3. Datenmodell (Kurzfassung)

`webseiten`, `sitzungen`, `sperren` (eine Hand zur Zeit), `blobs` + `schnappschuesse` (Manifest pfad → sha256/bytes, Kennung,
Zusammenfassung), `staende` (Übergabestände), `ki_laeufe`, `log` (Verbrauch, Token, Kosten), `vorschauen`, `api_zugaenge`.
Spaltennamen und `aktion`-Werte bleiben stabil; die Oberfläche übersetzt sie in Benutzerbegriffe.

## 4. Gestaltungssystem (Design-Tokens, `public/assets/editor.css`)

| Token | Wert | Verwendung |
|---|---|---|
| `--sw-bg` | #F5F7FA | Anwendungshintergrund |
| `--sw-flaeche` | #FFFFFF | Karten, Arbeitsflächen |
| `--sw-primaer` / `--sw-primaer-dunkel` | #0DBFAF / #09B0A0 | Primärfarbe, Hover |
| `--sw-aktiv-bg` / `--sw-aktiv-ink` | #D5F5F1 / #076B63 | aktive Elemente |
| `--sw-hover` | #F0F5F5 | Mouseover |
| `--sw-kopf` / `--sw-text` / `--sw-sek` | #10233F / #344054 / #667085 | Überschriften, Fließtext, Sekundärtext |
| `--sw-linie` | #E5E9EF | Trennlinien, Rahmen |
| `--sw-ok` / `--sw-warn` / `--sw-fehler` / `--sw-orange` | #15803D / #B45309 / #B42318 / #F59E0B | Status, Verbrauchsbalken |
| `--sw-radius` / `--sw-radius-klein` | 12 px / 8 px | Karten / Eingabefelder, Knöpfe |
| `--sw-wechsel` | 150 ms | Übergänge |
| `--sw-rahmen-desktop` / `--sw-rahmen-geraet` | #DDE3EA / #293241 | Geräterahmen (§11) |

Maße: Standardschrift 14–15 px, Sekundär 12–13 px, Bereichsüberschriften 16–18 px, Seitenüberschriften 24–26 px, Icons 16–20 px,
Knopfhöhe 32–36 px, Karteninnenabstand 20–24 px, Abstände 8/12/16/24 px. Die älteren Tokens `--ka-*` (KI-Assistent) sind Aliasse.
Keine Emojis als Icons, keine Farbverläufe, dunkle Tooltips (`data-tipp`), sichtbarer Tastaturfokus, Sie-Form.

Formate (`Libraries/Format`): „20.12.2026 · 16:37 Uhr“, „Heute, 16:37“, „1.234,56 €“, „1 Datei“ / „2 Dateien“, „5,25 %“.

## 5. Komponentenkatalog

| Komponente | Ort | Verwendung |
|---|---|---|
| Icons | `Libraries/Ikonen::svg(name, px)`; `Ikonen::fuerAktion()` | alle Oberflächen; Verlaufstypen |
| Formate | `Libraries/Format` | Datum, Zahlen, Mengen, Kürzen |
| Verbrauchsbalken | `Views/editor/_verbrauch_balken.php` (`.sw-balken`) | KI-Assistent, Verbrauch, Startseite |
| Karten, Raster, leere Zustände, Statusmarken, Tabellen | `.sw-seite .sw-karte .sw-raster .sw-leer .sw-status .sw-tabelle` | neue Seiten |
| Gerätevorschau | `rahmen.js` (`.geraet-auto`, `[data-umschalter]`), ab Phase 2 `vorschau.js` | Vorschau, KI-Assistent, Editor, Startseite, Verlauf |
| Verschiebbare Trennlinie | `spalten.js` (`swSpalten`) | KI-Assistent, Verlauf |
| Dateivergleich | `vergleich.js` (`swVergleich`) + `Libraries/Vergleich` | Editor, Verlauf |
| Bildvergleich | `bilder.js` (`bl-vergleich`) | Bilderverwaltung, Verlauf |
| Galerie, Bildzoom | `galerie.js`, `bildzoom.js` | Bilder, KI-Referenzen |
| KI-Auftragseingabe und -details | `Views/editor/_ki_assistent.php`, `_ki_lauf.php`, `ki.js` | KI-Assistent, Editor, Inspektor |
| Tooltips, Kopieren mit Häkchen, Menüs | `Views/editor/kopf.php` | überall |
| Dialoge, Toasts | `editor.js` (`Dialog`, `melden`) | Editor; weitere Seiten übernehmen die Muster |

## 6. Begriffe in der Oberfläche

KI-Auftrag (nicht KI-Lauf), Auftrag starten, KI-Assistent, Editor (nicht Dateien), Wiederherstellen (nicht Zurücksetzen),
Arbeitsstand/Version (nicht Schnappschuss), KI-Verbrauch, Bezeichnung (nicht Kommentar), Vorschaulink erstellen,
Für heute aktivieren, Übergabestand (nicht „Stand für Kuratoron“), Aufbewahrungsdauer. Technische Namen bleiben unverändert.
Aktivieren/Deaktivieren (umkehrbar) und Widerrufen (endgültig) werden sauber getrennt.

## 7. Website-Übernahme (seit 22.12.2026)

Eine bestehende Website wird so kopiert, wie der Browser sie bekommt – unabhängig vom CMS dahinter (WordPress, TYPO3, Joomla, Baukästen, statische Seiten). Das Verfahren liegt in `app/Libraries/Uebernahme.php` und läuft vollständig auf dem Skaldwerk-Server, ohne fremde Dienste:

1. **Abruf** mit dem eigenen curl-Abruf (`Ki\Abruf::abrufen`): nur öffentliche Adressen, DNS gepinnt, Grenzen je Datei (100 MB, seit 22.12.2026 wegen Videos), gesamt (200 MB, 5.000 Dateien, 500 Seiten) und Zeit (600 s); Grenzen in `Config\Ki::$uebernahme`. Attribute mit JSON-Inhalt (Elementor `data-settings`, Hintergrundvideo/-bild) werden ebenfalls durchsucht; nur absolute Dateiadressen darin, keine Seitenlinks (seit 22.12.2026). Weist der Server die Skaldwerk-Kennung ab (403/406/429), wird die Startseite einmal mit üblicher Browserkennung geholt und das im Bericht vermerkt.
2. **Pfadabbildung**: eigene Hosts (mit und ohne www) ab Wurzel, fremde unter `extern/<host>/`; Verzeichnisadressen werden `…/index.html`, Seiten ohne .html-Endung bekommen sie, Dateien ohne oder mit verbotener Endung die zum Content-Type; Abfrageparameter werden als `.q-<hash>` vor der Endung eingebaut (`style.q-1a2b3c4d.css`), alle Segmente so bereinigt, dass `Dateien::normalisieren` sie annimmt.
3. **Umschreiben** am Ende in HTML und CSS: nur Verweise, deren Ziel übernommen wurde, zeigen auf den relativen Projektpfad; alles andere bleibt byteidentisch (kein DOM-Parsen, kein Neuformatieren; Kommentare und Skriptinhalte werden nicht angefasst). Links auf nicht übernommene Seiten derselben Website werden absolut auf das Original gesetzt. Fremde CSS, Schriften, Bilder werden übernommen (Kopie ohne fremde Server), fremde Skripte und iframes bleiben extern und stehen im Bericht.

Umfang `seite` (eine Seite mit allem, was sie braucht) oder `website` (alle verlinkten Seiten derselben Website bis `max_seiten`; Links mit Abfrageparametern wie Suche oder Kommentare werden nicht als Seiten übernommen). Server-Funktionen (Formulare, Suche, Login) werden absichtlich nicht nachgebildet – Skaldwerk ist statisch; der Bericht nennt die Zahl der Formulare.

Zugänge: KI-Werkzeug `webseite_uebernehmen` (ein Aufruf, keine Modellaufrufe je Seite, kein Abruflimit; Fortschritt im Zähler des Laufs; nur im Kontext „ganzes Projekt“; `ersetzen=true` sichert den bisherigen Stand als Schnappschuss und leert ihn) und `php spark uebernahme:testen <kennung> <url> [--umfang=website] [--max-seiten=N] [--behalten]` für Betreiber. Erster Nachweis 22.12.2026: Startseite einer WordPress-Website, 226 Dateien, 25 MB, 25 s; Chromium-Aufnahmen von Original und Kopie byteidentisch.

**Browser-Mitschnitt (Stufe 2, seit 22.12.2026):** Nach dem Abruf per curl lädt `infra/sonde/mitschnitt.py` jede übernommene Seite (bis `mitschnittSeiten`, Standard 10) zusätzlich in Chromium, wartet auf Ruhe und Schriften, scrollt bis unten und fängt jede GET-Antwort mit Status 200 ab (Route-Handler, `route.fetch`), außer HTML-Dokumenten. `Uebernahme::mitschnitt()` übernimmt daraus alles, was der Crawler noch nicht hat: eigene Hosts vollständig, fremde nur Stylesheets, Schriften, Bilder, Medien (`mitschnittRolle()`), fremde Skripte werden nur gemeldet. Dateien, die nur ein Skript anfordert, liegen unter der Adresse ohne Parameter. **Absolute Adressen der eigenen Hosts in JavaScript** (Dateien und Inline-Skripte, nicht JSON-LD/Templates) werden wurzelrelativ umgeschrieben (`https://www.host.de/wp-content/…` → `/wp-content/…`, auch `//host/…` und JSON-maskiert `https:\/\/host\/…`; nur mit folgendem Schrägstrich, Origin-Vergleiche und Subdomains bleiben) – Entscheidung Stefan 22.12.2026, damit Skripte ihre Dateien in der Kopie finden; `wurzelrelativ()`, `skripteWurzelrelativ()`. Nachgeladene Stylesheets werden gescannt und können weitere Dateien einreihen; danach läuft die Warteschlange erneut. Werkzeug-Parameter `browser` (Standard true), Spark `--ohne-browser`. Sicherheit wie bei der Sonde für `vorschau_ansehen` (nur öffentliche Adressen, Sandkasten, `timeout`).

**Visueller Editor (Stefan, 22.12.2026):** Der Bereich „Vorschau“ heißt „Visueller Editor“ und steht vor „Bilder“; beim Öffnen ist die Elementauswahl sofort aktiv, es gibt keinen Knopf „Mit KI bearbeiten“ mehr. Esc hebt nur die Auswahl auf, Strg/⌘+Klick folgt einem Link, Seitenwechsel über die Seitenauswahl. Die reine Vorschau ohne jedes Bearbeiten bleibt als Menüpunkt „Vorschau“ (`/vorschau`, nach „Editor“): dieselbe Komponente mit Geräteansichten, aber ohne Inspektor; der Visuelle Editor liegt unter `/visueller-editor` (Recht „ki“). Geplant: Reiter „Direkt“ neben „Mit KI“ im Elementdialog (Konzept Wiki 1127).

**Reiter „Direkt“ (Phase B, 22.12.2026).** Der Elementdialog des Visuellen Editors heißt „Element bearbeiten“ und hat zwei Reiter: **Direkt** (Recht `bearbeiten`) und **Mit KI** (Recht `ki`); der zuletzt genutzte Reiter wird im Browser gemerkt. Direkt ändert das gewählte Element ohne KI: Text (einfacher Inhalt als Klartext, Zeilenumbruch → `<br>`; Inhalt mit Formatierung als HTML-Ausschnitt), Verlinkung und Zielfenster (`a`), Bild mit kleiner Vorschau, Auswahldialog aus der Bilderverwaltung (gemeinsame Galerie-Komponente) oder Pfadfeld und Alternativtext – für `img` selbst und für das einzige `<img>` in einem Link, einer Abbildung oder einem Bereich (Logo im Link; bei mehreren Bildern entfällt das Feld), HTML-Element (Wechsel zwischen Text-Tags wie h1–h6, p, div, span) und Gestaltung passend zur Elementart (Text: Textfarbe, Hintergrund, Schriftgröße, Schriftart, Schriftstärke, Ausrichtung, bei Links/Schaltflächen zusätzlich Eckenrundung; Bild: Breite, Eckenrundung; Bereich: Hintergrund, Textfarbe, Innenabstand, Ausrichtung) als Inline-Stil **nur an diesem Element**; Felder sind mit den berechneten Werten vorbelegt, nur geänderte Felder werden gesendet. Server: `POST /visueller-editor/element` (Ist-Werte) und `POST /visueller-editor/speichern` (`Editor\Direkt`, Bibliothek `App\Libraries\Direktbearbeitung`): die Fundstelle (Seitendatei oder Include, Zeile) liefert `Inspektor::fundstelle()`, dort wird das Element textuell abgegrenzt (öffnendes Tag unter Beachtung von Anführungszeichen, schließendes Tag per Verschachtelungstiefe, Kommentare übersprungen; Prüfung von id, Klassen und Textauszug, innerstes passendes Element gewinnt) und nur dieser Ausschnitt ersetzt – Einrückung und alles andere bleiben byteidentisch. SHA-256-Abgleich gegen die geladene Fassung (409 bei Konflikt), Skripte/Ereignisattribute/`javascript:` werden abgelehnt, jede Speicherung ist ein Schnappschuss (`direkt_geaendert`). Nach dem Speichern lädt die Vorschau neu und wählt dasselbe Element wieder; bei Tag-Wechsel wird abgewählt. Ohne eindeutige Fundstelle (z. B. `body`, mehrdeutige Klassen) sind die Felder gesperrt und der Dialog verweist auf „Mit KI“ oder den Editor.

## 8. Browser-Sonde und `vorschau_ansehen` (Stufe 2, seit 22.12.2026)

Die KI kann sich jede Seite des Arbeitsstands als Bildschirmaufnahme ansehen (`vorschau_ansehen`: Seite, Ansicht desktop/mobil, Scrollposition). Ablauf:

1. `Werkzeuge` legt je Lauf einmal einen Vorschaueintrag `art = ki` an (Host `<zufall>-<kennung>.skaldwerk.site`, gültig bis Laufende + 10 min, ohne Editor-Skripte, da nur `art = arbeit` diese bekommt) und widerruft ihn am Laufende (`aufraeumen()`).
2. `infra/sonde/aufnahme.py` (Playwright/Chromium, venv unter `/opt/skaldwerk/sonde`, Einrichtung `infra/skripte/sonde-einrichten.sh`, Kopie durch `deploy-lokal.sh`) lädt die Seite, wartet auf Ruhe und Schriften, scrollt, fotografiert als JPEG und meldet Titel, Seitenhöhe, geladene Bilder, Konsolenfehler, fehlgeschlagene und blockierte Anfragen als JSON-Zeile.
3. Das Bild geht als `image`-Block mit dem Textbefund an das Modell zurück; Eingabetoken des Bildes zählen wie üblich (etwa 1 Cent je Aufnahme). `Config\Ki::$sonde['maxJeLauf']` begrenzt die Aufnahmen je Lauf.

Sicherheit: Die Seite ist Kundencode und läuft im Browser; die Sonde bricht Anfragen an nicht öffentliche Adressen ab (nur der Vorschauhost selbst ist erlaubt), kennt nur http(s), läuft als `www-data` im Sandkasten des KI-Workers (`ProtectSystem=strict`, `HOME=/var/lib/skaldwerk/sonde` als einziger Schreibort neben `writable/`), mit `timeout`. Die Werkzeugbeschreibung und der Systemprompt verpflichten das Modell, sichtbare Änderungen vor der Fertigmeldung anzusehen – Antworten wie „ich kann die Seite nicht im Browser öffnen“ sollen damit verschwinden.

**Berechtigung (Entscheidung Stefan, 22.12.2026):** Skaldwerk fragt keine Bestätigung ab; nach der Art der Software (Umzugswerkzeug) wird vorausgesetzt, dass die Person zur Übernahme berechtigt ist. Der Systemprompt sagt dem Modell das ausdrücklich (keine Ablehnung, kein Ersatzvorschlag); im Lauf-Protokoll erscheint nach jeder Übernahme der rote Rechtehinweis mit dem Quell-Host (`quellen['uebernahme:<host>']`).

**JSON-Skriptblöcke (22.12.2026):** `<script type="importmap|application/json|text/json">` werden über `jsonSkripteUmschreiben()`/`jsonBearbeiten()` behandelt: Dateiadressen der eigenen Website zeigen auf die Kopie (WordPress-Importmap für `@wordpress/interactivity`, `wp-emoji-settings` → `concatemoji`), Seitenlinks und JSON-LD bleiben unverändert. Ohne das lud jede Seite ein Modul bzw. Skript vom Original (Funde grevelau.de).

**Fremde Dateien aus fremden Skripten (Stefan, 22.12.2026):** `mitschnitt.py` liefert je Antwort den Auslöser (CDP `Network.requestWillBeSent`, initiator: parser/script/preload/other mit URL). Fremde Dateien, deren Auslöser ein Skript ist, nimmt `Uebernahme::mitschnittAusnehmen()` vom Mitschnitt aus: kein HTML- oder CSS-Verweis zeigt auf sie, Skripte behalten fremde Adressen, die Kopie würde sie nie benutzen. Fremde Dateien aus Stylesheets (Webfonts, Hintergründe) und alles von eigenen Hosts bleiben. Der Bericht nennt Zahl und Hosts.

**Prüfwerkzeug `vorschau_vergleichen` (seit 22.12.2026):** `infra/sonde/vergleich.py` lädt Original und Kopie nacheinander im selben Browser (gleicher Viewport, gleiche Scrollposition), misst je Seite Titel, body-Schrift/-Farben, Bilder (gesamt/geladen), Hintergrundbilder, Stylesheets, CSS-Regeln, Webfonts (geladen/fehlerhaft), Seitenhöhe, Elemente sowie Konsolen-, Netz- und HTTP-Fehler, vergleicht die Pixel (Schwelle 24/255) und schreibt ein Vergleichsbild (links Original, rechts Kopie mit rot markierten Abweichungen). `Werkzeuge::vergleichText()` fasst das für das Modell zusammen; der Systemprompt verlangt den Vergleich nach jeder Website-Übernahme. Ohne KI: `php spark uebernahme:pruefen <kennung> <original-url> [--seite …] [--ansicht mobil] [--scroll N] [--bild …] (Optionen mit Leerzeichen, nicht mit =)`. Gemeinsamer Unterbau der Sondenaufrufe: `App\Libraries\Sonde` (Skript starten, KI-Vorschau anlegen/widerrufen, Vorschau-URL, Ablage).

**Aufnahmen im Lauf-Protokoll (seit 22.12.2026):** Jede Aufnahme von `vorschau_ansehen`/`vorschau_vergleichen` wird nach `<ablage>/webseiten/<id>/aufnahmen/<lauf-id>/<n>.jpg` verschoben (außerhalb des Arbeitsstands, geht mit der Webseite) und in `zaehler.aufnahmen` (nummer, art, seite, ansicht, scroll, original, abweichung, bytes) vermerkt. Der Editor liefert sie über `GET /ki/aufnahme/<lauf>/<n>` nur für Läufe der eigenen Webseite aus; der Protokolleintrag zeigt sie als Reihe kleiner Bilder mit Beschriftung (`Werkzeuge::aufnahmeTitel()`), Klick öffnet sie groß. Ohne Lauf-Kennung (Spark-Befehle) wird nichts aufbewahrt. Aufbewahrung: `Ki::$sonde['aufbewahrungTage']` (90); `spark aufraeumen` (täglich 03:40) löscht die Bildordner von Läufen, die älter sind oder nicht mehr existieren, sowie liegengebliebene Sondendateien älter als ein Tag. Der Protokolleintrag bleibt und nennt in den Details „Bilder nach 90 Tagen gelöscht“. Stufe 2 ist damit abgeschlossen.
