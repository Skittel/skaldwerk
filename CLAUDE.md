# Skaldwerk – Hinweise für KI-Assistenten und Entwickler

Diese Datei gilt für alle Arbeiten am Repository (auch für AGENTS.md-kompatible Werkzeuge, siehe dort).
Architektur und Gestaltung im Einzelnen: [docs/architektur.md](docs/architektur.md), Schnittstelle zur Verwaltung: [docs/api-vertrag.md](docs/api-vertrag.md).

## 1. Verbindlich: Unabhängigkeit von Verwaltungssystemen

Skaldwerk ist eine eigenständige Anwendung zur KI-gestützten Erstellung statischer Websites, die sich in
übergeordnete Verwaltungssysteme integrieren lässt. Kuratoron Static ist das erste angebundene System;
weitere (Hosting-Verwaltungen, Kundenportale, Agentursoftware) müssen ohne Änderungen am Kern möglich sein.
Diese Vorgabe gilt für sämtliche bestehenden und zukünftigen Entwicklungen (festgelegt 20.12.2026).

**Zuständig ist das Verwaltungssystem für:** Anmeldung und Identität, Berechtigungen, kaufmännische
Konditionen (Faktor), Monatslimits, Veröffentlichung und die Verwaltung öffentlich ausgelieferter Versionen.

**Zuständig ist Skaldwerk für:** Website-Erstellung, KI-Assistent, Bilderverwaltung, Dateiverwaltung,
Versionsverlauf und Wiederherstellung, interne Vorschau, Kundenvorschau, externe API-Zugänge.

Daraus folgt für den Code:

- Keine fest einprogrammierten URLs, Namen oder Annahmen eines bestimmten Verwaltungssystems in allgemeinen
  Oberflächentexten oder in der Geschäftslogik. Der Name des angebundenen Systems kommt aus
  `verwaltungen.anzeigename` (Fallback `name`) und steht den Views als `$verwaltungName` zur Verfügung.
- Alles Verwaltungsspezifische läuft über die vorhandenen Integrationsmechanismen: signierte Verwaltungs-API,
  Einmal-Anmelde-URL, je Sitzung mitgegebene Rechte, KI-Stufen, Monatslimit, externe Knöpfe (`knoepfe`),
  Rückkehr-URL. Fehlt eine optionale Integrationsfunktion (z. B. kein Knopf mit `online=1`), wird sie ausgeblendet.
- Skaldwerk fragt das Verwaltungssystem nie aktiv ab und hängt bei der Bearbeitung nicht von dessen
  Erreichbarkeit ab. Es gibt keine Synchronisation und keine API-Aufrufe zur Ermittlung veröffentlichter Versionen.
- „Online stellen“ ist ausschließlich eine Weiterleitung zum Verwaltungssystem. Skaldwerk kennt keinen
  Veröffentlichungsstatus und zeigt daher nichts wie „Online“, „Offline“, „Nicht veröffentlicht“ oder
  „Unveröffentlichte Änderungen“. Ein Übergabestand (`staende`) ist keine Veröffentlichung.
- Interne Schnittstellen, Datenbankwerte (`aktion`, Rechte-Namen, Spalten) und historische Datensätze werden
  nicht unkontrolliert umbenannt; neue Begriffe gelten für die Oberfläche (siehe docs/architektur.md, Begriffe).

## 2. Sicherheit und Daten

- Das Repository ist öffentlich (Apache 2.0). Niemals Zugangsdaten, Token, Kundendaten, echte Kennungen,
  E-Mail-Adressen oder Server-Interna committen. Konfiguration nur in `.env` (nicht versioniert).
- Mandantentrennung: jede Abfrage filtert auf `webseite_id`; Pfade immer über `Dateien::normalisieren`.
- Serverseitige Prüfungen (Rechte, Bearbeitungssperre, Monatslimit, aktiver KI-Auftrag) gelten unabhängig von
  dem, was die Oberfläche ausblendet. `EditorBasis::schreibenErlaubt()` für jede schreibende Aktion.
- Vorschauen laufen auf eigenen Hosts (`<zufall>-<kennung>.domain`) ohne Sitzungscookie; dort keine Skripte
  außer dem Auto-Aktualisieren, keine Token.
- KI-Aufrufe kosten Geld: Tests mit vorhandenen Daten oder simulierten Antworten, keine unnötigen Aufträge.
  Schreibende Tests nur auf Testprojekten, nie auf Kundenprojekten.

## 3. Arbeitsweise

- CodeIgniter 4 (PHP 8.5), MySQL 8. Deutsche Bezeichner im Code, Oberfläche in Sie-Form.
- Kein JavaScript-Interpreter auf den Servern: Skripte vor dem Ausrollen vollständig gegenlesen
  (ein Syntaxfehler bricht die ganze Seite).
- Gemeinsame Bausteine zuerst verwenden, keine Parallelimplementierungen: `Libraries/Ikonen` (SVG-Icons),
  `Libraries/Format` (Datum, Zahlen, Mengen), `Views/editor/_verbrauch_balken.php`, `rahmen.js` (Gerätevorschau),
  `spalten.js` (Trennlinie), `vergleich.js` (Dateivergleich), `galerie.js`/`bildzoom.js`, Tooltips aus `kopf.php`.
  Design-Tokens `--sw-*` in `public/assets/editor.css`.
- Jede Änderung am Arbeitsstand erzeugt einen Schnappschuss (`Arbeitsstand::schnappschuss`) und einen
  Logeintrag (`Protokoll::schreiben`); zusätzliche Werte gehören in `details` (JSON), nicht als Spalten.
- Migrationen unter `app/Database/Migrations`, ausgeführt mit `php spark migrate`.
