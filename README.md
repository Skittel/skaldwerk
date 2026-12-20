# Skaldwerk

Hosting für statische Webseiten mit KI-Anbindung – **ohne eigene Verwaltung**.

Skaldwerk kennt keine Benutzer, Rechte, Kunden oder Tarife. Eine externe Verwaltung
(Referenz: [Kuratoron Static](https://kuratoron.online)) legt Webseiten per signierter API an,
stellt Sitzungen aus und holt fertige Stände ab. Skaldwerk ruft die Verwaltung nie selbst auf.

## Was Skaldwerk kann

- **Editor** für alle Textdateien mit Speichern-Knopf und Syntaxhervorhebung (highlight.js, lokal eingebunden, BSD-3 – siehe public/assets/hljs/LICENSE), neue leere Datei, hochladen, umbenennen, verschieben (auch mit der Maus in einen Ordner), löschen, ganzen Arbeitsstand als ZIP herunterladen und ersetzen, Grafiken mit KI erzeugen; die Vorschau lädt sich bei jeder Änderung am Arbeitsstand von selbst neu
- **KI-Prompts** auf den Arbeitsstand: das Modell liest und ändert Dateien gezielt über Werkzeuge
- **Bilder und Grafiken** erzeugen und bearbeiten (mit Maske), Stilprofil je Webseite
- **Arbeitsvorschau** mit Auto-Aktualisierung und **Kundenvorschau**-Links mit Tagesfrist
- **Schnappschüsse** nach jeder Aktion (Rückgängig wie in Word), **Stände** zum Abholen durch die Verwaltung
- **Bearbeitungs-API** mit Tagesaktivierung für KI-Agenten auf fremden Servern
- **Ein Monatslimit je Webseite** in VK-Cent mit Faktor EK→VK, Log mit Token und Kosten je Lauf
- **Gemeinsame Seitenteile** (`teile/kopf.html`, `teile/fuss.html`) per SSI-Markierung `<!--#include virtual="/teile/kopf.html" -->`, in Vorschau und Besucherversion zusammengesetzt; dazu eine Tipps-Seite im Editor mit kopierbaren Sätzen für die KI
- **Internetrecherche** des Modells über die Server-Werkzeuge von Anthropic (Websuche, Seitenabruf) und ein Medienabruf (öffentliche Bilder, Video, Audio, PDF, Schriften; nur öffentliche Adressen, Größen- und Typgrenze, Quelle im Protokoll) – ohne Zugriff auf diesen Server oder andere Webseiten; jeder Verlaufseintrag trägt eine Kennung `yymmdd-xxxx-xxxx`

Die Schnittstelle zur Verwaltung ist in [docs/api-vertrag.md](docs/api-vertrag.md) festgelegt.

**Ohne Kuratoron nutzen:** [ministart/](ministart/) ist die kleinste mögliche Verwaltung – eine PHP-Seite mit einem Knopf,
die eine Webseite anlegt und die eingetragene Person im Editor anmeldet. APIs liegen unter
`https://api.eu01.skaldwerk.online/` (Verwaltungs-API `/api/v1/`, Bearbeitungs-API für KI-Agenten `/api/bearbeitung/v1/`,
Anleitung ohne Token unter `/api/bearbeitung/v1/anleitung`). Öffentliche Dokumentation: https://wiki.skit.center/books/skaldwerkpub

**Screenshots und Sichtprüfung:** `infra/skripte/sw-shots.py <job.json> <zielordner>` (Playwright, Chromium) meldet sich über eine
Einmal-Anmelde-URL an, fotografiert eine Seitenliste und protokolliert Konsolenfehler und fehlgeschlagene Anfragen je Seite.

## Technik

CodeIgniter 4, PHP 8.5, MySQL 8, Apache. KI über die Anthropic-API (offizielles PHP-SDK) mit eigenen
Datei-Werkzeugen; Bilder über den IONOS AI Model Hub (FLUX). Beide hinter einer Anbieter-Schnittstelle.

## Einrichtung

```bash
git clone https://github.com/Skittel/skaldwerk.git
cd skaldwerk
composer install
cp .env.example .env     # Werte eintragen, Datei nie committen
php spark migrate
```

Hostschema: Editor unter `<kennung>.skaldwerk.site`, Vorschauen unter `<zufall>-<kennung>.skaldwerk.site`
(Wildcard-Zertifikat nötig). Cookies werden host-genau mit dem Präfix `__Host-` gesetzt.

## Lizenz und Nennung

Apache License 2.0, siehe [LICENSE](LICENSE). Private und gewerbliche Nutzung, Änderung und Weitergabe
sind frei. Wer Skaldwerk weitergibt, nennt bitte das Original-Repository in der Dokumentation
(siehe [NOTICE](NOTICE)); eine Nennung im sichtbaren Webauftritt ist nicht verlangt.
Der Name „Skaldwerk" bleibt dem Urheber vorbehalten (Apache 2.0, Abschnitt 6).

## Sicherheit

Dieses Repository enthält keine Zugangsdaten und keine Kundendaten. Schlüssel liegen ausschließlich
in der lokalen `.env`. Sicherheitshinweise bitte nicht als öffentliches Issue, sondern an den Betreiber.
