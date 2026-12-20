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
