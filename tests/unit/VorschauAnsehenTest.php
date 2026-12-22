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

    public function testVorschauAnsehenIstLesewerkzeug(): void
    {
        $this->assertContains('vorschau_ansehen', Werkzeuge::LESEND);
        $namen = array_column(Werkzeuge::definitionen(true), 'name');
        $this->assertContains('vorschau_ansehen', $namen, 'auch im Fragenmodus verfügbar');
    }
}
