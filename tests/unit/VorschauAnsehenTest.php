<?php

declare(strict_types=1);

use App\Libraries\Ki\Werkzeuge;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * vorschau_ansehen (22.12.2026): Eingaben und Antworttext – ohne Browser.
 *
 * @internal
 */
final class VorschauAnsehenTest extends CIUnitTestCase
{
    public function testParameter(): void
    {
        $this->assertSame(['index.html', 'desktop', 0], Werkzeuge::vorschauParameter([]));
        $this->assertSame(['ueber-uns/index.html', 'mobil', 1800], Werkzeuge::vorschauParameter(['seite' => '/ueber-uns/index.html', 'ansicht' => 'mobil', 'scroll' => 1800]));
        $this->assertSame(['index.html', 'desktop', 0], Werkzeuge::vorschauParameter(['ansicht' => 'tablet', 'scroll' => -5]));
        $this->assertSame(100000, Werkzeuge::vorschauParameter(['scroll' => 999999])[2]);
    }

    public function testAntworttext(): void
    {
        $erg = ['breite' => 1366, 'hoehe' => 900, 'scroll' => 0, 'titel' => 'Beispiel', 'seitenhoehe' => 4000, 'bilder' => 5, 'bilder_geladen' => 4, 'konsole' => ['Uncaught ReferenceError: x'], 'fehlgeschlagen' => [], 'http_fehler' => ['404 https://beispiel.de/fehlt.png'], 'blockiert' => []];
        $t = Werkzeuge::vorschauText($erg, 'index.html', 'desktop', 0);
        $this->assertStringContainsString('Vorschau /index.html (desktop, 1366×900 px, Seitenanfang)', $t);
        $this->assertStringContainsString('Titel: Beispiel · Seitenhöhe 4000 px · Bilder geladen 4 von 5', $t);
        $this->assertStringContainsString('geht unterhalb der Aufnahme weiter (bis 4000 px)', $t);
        $this->assertStringContainsString('Konsolenfehler (1): Uncaught ReferenceError: x', $t);
        $this->assertStringContainsString('HTTP-Fehler (1): 404 https://beispiel.de/fehlt.png', $t);
        $this->assertStringNotContainsString('Fehlgeschlagene', $t);

        $erg['scroll'] = 3200;
        $t = Werkzeuge::vorschauText($erg + ['hoehe' => 900], 'kontakt.html', 'mobil', 3200);
        $this->assertStringContainsString('(mobil, 1366×900 px, ab 3200 px von oben)', $t);
        $this->assertStringNotContainsString('geht unterhalb', $t, 'am Seitenende kein Hinweis mehr');
    }

    public function testVergleichText(): void
    {
        $o = ['titel' => 'Beispiel', 'schrift' => 'Roboto, sans-serif', 'textfarbe' => 'rgb(0, 0, 0)', 'hintergrund' => 'rgb(255, 255, 255)', 'h1' => 'Hallo', 'bilder' => 10, 'bilder_geladen' => 10, 'hintergrundbilder' => 2, 'stylesheets' => 5, 'css_regeln' => 800, 'fonts_geladen' => 4, 'fonts_fehler' => 0, 'seitenhoehe' => 3000, 'elemente' => 400, 'konsole' => [], 'fehlgeschlagen' => [], 'http_fehler' => []];
        $k = $o;
        $k['css_regeln'] = 120;
        $k['fonts_geladen'] = 0;
        $k['fonts_fehler'] = 4;
        $k['konsole'] = ['Access to font blocked by CORS'];
        $erg = ['original' => $o, 'kopie' => $k, 'pixel' => ['abweichend_prozent' => 61.5, 'bbox' => [0, 68, 1366, 900]], 'breite' => 1366, 'hoehe' => 900, 'scroll' => 0];
        $t = Werkzeuge::vergleichText($erg, 'https://www.beispiel.de/', 'index.html', 'desktop', 0);
        $this->assertStringContainsString('Vergleich Original https://www.beispiel.de/ mit Kopie /index.html (desktop, 1366×900 px, Seitenanfang)', $t);
        $this->assertStringContainsString('Abweichende Kennzahlen (3): CSS-Regeln: Original 800 / Kopie 120 | Webfonts geladen: Original 4 / Kopie 0 | Webfonts fehlerhaft: Original 0 / Kopie 4.', $t);
        $this->assertStringContainsString('Gleich: Titel, Schrift (body)', $t);
        $this->assertStringContainsString('Pixelvergleich: 61.5 % der Bildfläche weichen ab (Bereich x 0–1366, y 68–900).', $t);
        $this->assertStringContainsString('Kopie – Konsolenfehler (1): Access to font blocked by CORS', $t);
        $this->assertStringNotContainsString('Original – ', $t);

        $t2 = Werkzeuge::vergleichText(['original' => $o, 'kopie' => $o, 'pixel' => ['abweichend_prozent' => 0.0, 'bbox' => null], 'breite' => 390, 'hoehe' => 844], 'https://www.beispiel.de/', 'index.html', 'mobil', 1800);
        $this->assertStringContainsString('Alle Kennzahlen stimmen überein (Titel, Schrift (body)', $t2);
        $this->assertStringContainsString('0 % der Bildfläche weichen ab.', $t2);
        $this->assertStringContainsString('ab 1800 px von oben', $t2);
        $this->assertContains('vorschau_vergleichen', Werkzeuge::LESEND);
    }

    public function testAufnahmeTitelUndOrdner(): void
    {
        $this->assertSame('Vorschau /index.html', Werkzeuge::aufnahmeTitel(['art' => 'vorschau', 'seite' => 'index.html', 'ansicht' => 'desktop', 'scroll' => 0]));
        $this->assertSame('Vorschau /ueber-uns/index.html · mobil · ab 1200 px', Werkzeuge::aufnahmeTitel(['art' => 'vorschau', 'seite' => 'ueber-uns/index.html', 'ansicht' => 'mobil', 'scroll' => 1200]));
        $this->assertSame('Vergleich /index.html mit www.beispiel.de · 2,4 % abweichend', Werkzeuge::aufnahmeTitel(['art' => 'vergleich', 'seite' => 'index.html', 'original' => 'https://www.beispiel.de/', 'abweichung' => 2.4]));
        $this->assertSame('Vergleich /index.html mit Original', Werkzeuge::aufnahmeTitel(['art' => 'vergleich', 'seite' => 'index.html']));
        $this->assertNull(Werkzeuge::aufnahmenOrdner(['id' => 17], '../x'));
        $this->assertNull(Werkzeuge::aufnahmenOrdner([], 'k_abcdef'));
        $this->assertStringEndsWith('/webseiten/17/aufnahmen/k_abcdef', (string) Werkzeuge::aufnahmenOrdner(['id' => 17], 'k_abcdef'));
    }

    public function testVorschauAnsehenIstLesewerkzeug(): void
    {
        $this->assertContains('vorschau_ansehen', Werkzeuge::LESEND);
        $namen = array_column(Werkzeuge::definitionen(true), 'name');
        $this->assertContains('vorschau_ansehen', $namen, 'auch im Fragenmodus verfügbar');
    }
}
