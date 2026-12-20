<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

/**
 * Tipps, die man in dieser Umgebung schlicht wissen muss (Stefan, 20.12.2026) – jeder mit einem Satz,
 * den man der KI direkt geben kann.
 */
class Tipps extends Editor
{
    public function index(): string
    {
        return view('editor/tipps', $this->ansicht() + ['tipps' => self::TIPPS]);
    }

    public const TIPPS = [
        [
            'titel' => 'Ein Kopf und ein Fuß für alle Seiten',
            'text'  => 'Statische HTML-Dateien kennen keine Includes – normalerweise trägt jede Seite ihren eigenen Kopf und Fuß, und jede Änderung muss überall nachgezogen werden. Skaldwerk löst dafür eine Markierung in SSI-Schreibweise auf: Die gemeinsamen Teile liegen als Dateien im Ordner teile/ (etwa teile/kopf.html und teile/fuss.html), und in jeder Seite steht an der Stelle nur eine Zeile. Vorschau und Besucherversion sind fertig zusammengesetzt; der Ordner teile/ selbst wird nicht veröffentlicht. Links in den gemeinsamen Teilen mit führendem Schrägstrich schreiben (/kontakt.html), damit sie aus jedem Unterordner stimmen.',
            'code'  => '<!--#include virtual="/teile/kopf.html" -->',
            'ki'    => 'Lagere auf allen HTML-Seiten den Kopf (Header mit Navigation) und den Fuß (Footer) in teile/kopf.html und teile/fuss.html aus und binde beide auf jeder Seite mit einem SSI-Include ein.',
        ],
        [
            'titel' => 'Eine gemeinsame Stildatei',
            'text'  => 'Farben, Schriften und Abstände gehören in eine CSS-Datei, die alle Seiten einbinden – nicht in jede Seite einzeln. Dann wirkt eine Änderung überall, und die KI muss für eine neue Farbe nur eine Datei anfassen.',
            'code'  => null,
            'ki'    => 'Führe alle Gestaltungsregeln in einer gemeinsamen Datei css/stil.css zusammen, binde sie auf allen Seiten ein und entferne doppelte Styles aus den einzelnen Seiten.',
        ],
        [
            'titel' => 'Eine bestehende Webseite als Grundlage',
            'text'  => 'Die KI darf ins Internet: Sie kann die bisherige Webseite lesen und daraus eine neue statische Seite bauen. Nennen Sie die Adresse und sagen Sie, was übernommen werden soll. Wer die Rechte an Texten und Bildern hat, prüfen Sie selbst.',
            'code'  => null,
            'ki'    => 'Lies die bisherige Webseite https://www.beispiel.de vollständig, auch die Unterseiten, und baue Inhalte und Struktur als neue statische Webseite nach. Übernimm die Texte wörtlich und lade Logo und Bilder herunter.',
        ],
        [
            'titel' => 'Bilder und Medien aus dem Netz',
            'text'  => 'Öffentlich erreichbare Bilder, PDFs, Schriften und Videos kann die KI herunterladen und einbinden. Herunterladen ist besser als Verlinken, weil die Seite dann nicht von fremden Servern abhängt. Bei jedem übernommenen Medium erscheint ein roter Hinweis: Ob die Nutzungsrechte vorliegen, prüfen Sie eigenverantwortlich.',
            'code'  => null,
            'ki'    => 'Lade das Logo von https://www.beispiel.de/logo.png herunter, speichere es unter bilder/ und binde es im Kopf aller Seiten ein.',
        ],
        [
            'titel' => 'Platzhalter statt erfundener Angaben',
            'text'  => 'Die KI erfindet keine Telefonnummern, Adressen, Preise oder Öffnungszeiten. Was sie nicht weiß, setzt sie als Platzhalter wie [Telefonnummer] und nennt ihn am Ende. Geben Sie die echten Angaben im Auftrag mit – oder lassen Sie die Platzhalter in einem zweiten Lauf ersetzen.',
            'code'  => null,
            'ki'    => 'Ersetze auf allen Seiten die Platzhalter: Telefon 0228 123456, E-Mail info@beispiel.de, Adresse Musterstraße 1, 53111 Bonn, Öffnungszeiten Mo–Fr 9–18 Uhr.',
        ],
        [
            'titel' => 'Impressum und Datenschutz',
            'text'  => 'Beide Seiten gehören zu jeder Webseite in Deutschland und in den Fuß verlinkt. Die KI legt sie im Stil der Seite an; die Pflichtangaben kommen als Platzhalter, bis Sie sie liefern. Den Inhalt rechtlich zu prüfen bleibt Ihre Aufgabe.',
            'code'  => null,
            'ki'    => 'Erstelle impressum.html und datenschutz.html im Stil der Webseite, mit den üblichen Pflichtangaben als Platzhalter, und verlinke beide im Fuß aller Seiten.',
        ],
        [
            'titel' => 'Die Vorschau lädt von selbst neu',
            'text'  => 'Öffnen Sie die Vorschau in einem zweiten Fenster neben dem Editor. Sobald sich eine Datei ändert – durch Speichern, Hochladen oder einen KI-Auftrag – lädt sie sich innerhalb weniger Sekunden neu. Ein Kundenvorschau-Link unter „Kundenvorschau“ funktioniert ohne Anmeldung und lässt sich jederzeit widerrufen.',
            'code'  => null,
            'ki'    => null,
        ],
        [
            'titel' => 'Nichts geht verloren',
            'text'  => 'Jede Änderung legt einen Eintrag im Verlauf an, mit einer Kennung wie 261220-g25d-85v3. Dort lässt sich jeder frühere Stand mit einem Klick wiederherstellen – auch nach einem missglückten KI-Auftrag. Die Kennung steht auch im KI-Protokoll, damit klar ist, welcher Lauf welchen Stand erzeugt hat.',
            'code'  => null,
            'ki'    => null,
        ],
        [
            'id'    => 'editor',
            'titel' => 'Der Editor: Tabs, Suche, Tastenkürzel',
            'text'  => 'Der Editor öffnet Dateien in Tabs (Mittelklick schließt, Ziehen sortiert). Gespeichert wird nur ausdrücklich – ein Punkt im Tab zeigt ungespeicherte Änderungen. Der Pfeil in der Randspalte blendet eingebundene Teile (SSI-Includes) und verwiesene Dateien unter der Zeile ein, Strg + Klick auf einen Pfad öffnet ihn. Vor Farbwerten in CSS steht ein Farbfeld, ein Klick darauf öffnet den Farbwähler. Dateien lassen sich im Baum ziehen; Dateien vom Rechner auf den Baum ziehen lädt sie hoch. Rechtsklick auf Datei, Ordner oder Tab zeigt alle Aktionen. Rechts liegt der Werkzeugbereich mit Vorschau, KI-Assistent oder beidem: Der Kontext über dem Eingabefeld legt fest, worauf sich ein KI-Auftrag bezieht (aktuelle Datei, markierter Quellcode, geöffnete Dateien, Dateiauswahl oder das ganze Projekt); im Modus „Fragen“ beantwortet die KI Fragen zum Quellcode, ohne etwas zu ändern. Rechtsklick auf markierten Quellcode bietet KI-Aktionen wie „Code erklären“ an – sie füllen nur das Eingabefeld. Das Werkzeug „Suche“ (Strg + Umschalt + F) durchsucht den gespeicherten Stand aller Textdateien des Projekts – wahlweise mit Groß-/Kleinschreibung, ganzen Wörtern, regulärem Ausdruck und Dateifilter; ein Klick auf einen Treffer springt zur Stelle. Der Reiter „Farben“ zeigt alle Farbangaben der Website mit Häufigkeit, Dateien und CSS-Variablen; eine eingegebene oder gewählte Farbe wird exakt gesucht, ähnliche Farben werden als Vorschlag ausgewiesen; „Ersetzen“ tauscht eine Farbe an gewählten Fundstellen projektweit aus – mit Vorschau als Vergleich, Schreibweise und Deckkraft bleiben erhalten, ein Verlaufseintrag für alles. „Änderungen anzeigen“ (Statuszeile oder Leiste) vergleicht die ungespeicherte Bearbeitung mit der gespeicherten Fassung in einem schreibgeschützten Vergleichs-Tab; nach KI-Aufträgen zeigt die Antwort eine Änderungsübersicht aus den Versionsständen, der Versionsverlauf bietet je Eintrag „Änderungen“.',
            'code'  => null,
            'ki'    => null,
            'tasten' => [
                ['Strg + S', 'Aktuelle Datei speichern'], ['Strg + Umschalt + S', 'Alle geänderten Dateien speichern'],
                ['Strg + F', 'In der Datei suchen'], ['Strg + H', 'Suchen und Ersetzen'], ['Strg + Umschalt + F', 'Im ganzen Projekt suchen'], ['F3 / Umschalt + F3', 'Nächster / vorheriger Treffer'],
                ['Strg + G', 'Zu Zeile springen'], ['Strg + Z / Strg + Y', 'Rückgängig / Wiederholen'],
                ['Strg + D', 'Zeile oder Auswahl duplizieren'], ['Strg + Q', 'Kommentar setzen oder entfernen'],
                ['Alt + ↑ / Alt + ↓', 'Zeile nach oben / unten verschieben'], ['Strg + Umschalt + K', 'Zeile löschen'],
                ['Tab / Umschalt + Tab', 'Einrücken / Ausrücken'], ['Strg + P', 'Datei über die Schnellauswahl öffnen'],
                ['Strg + B', 'Dateibaum ein- oder ausblenden'], ['Alt + Z', 'Zeilenumbruch umschalten'],
                ['Strg + Tab', 'Nächster Tab'], ['Strg + W', 'Tab schließen'],
                ['Strg + Enter', 'KI-Auftrag im Promptfeld absenden'], ['Escape', 'Dialog, Menü, Suche oder Einblendung schließen'],
            ],
        ],
    ];
}
