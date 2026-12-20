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
            'text'  => 'Öffnen Sie die Vorschau in einem zweiten Fenster neben dem Editor. Sobald sich eine Datei ändert – durch Speichern, Hochladen oder einen KI-Lauf – lädt sie sich innerhalb weniger Sekunden neu. Ein Kundenvorschau-Link unter „Kundenvorschau“ funktioniert ohne Anmeldung und lässt sich jederzeit widerrufen.',
            'code'  => null,
            'ki'    => null,
        ],
        [
            'titel' => 'Nichts geht verloren',
            'text'  => 'Jede Änderung legt einen Eintrag im Verlauf an, mit einer Kennung wie 261220-g25d-85v3. Dort lässt sich jeder frühere Stand mit einem Klick wiederherstellen – auch nach einem missglückten KI-Lauf. Die Kennung steht auch im KI-Protokoll, damit klar ist, welcher Lauf welchen Stand erzeugt hat.',
            'code'  => null,
            'ki'    => null,
        ],
        [
            'titel' => 'Kleine Handgriffe im Editor',
            'text'  => 'Dateien lassen sich mit der Maus in einen Ordner ziehen; auf die Liste ziehen legt sie zurück in die Wurzel. Strg+S speichert die geöffnete Datei, Tab rückt zwei Leerzeichen ein. „Neue Datei“ legt eine leere Textdatei an, „Grafik mit KI“ führt zur Bildseite.',
            'code'  => null,
            'ki'    => null,
        ],
    ];
}
