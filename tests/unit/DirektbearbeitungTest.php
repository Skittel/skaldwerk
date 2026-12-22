<?php

declare(strict_types=1);

use App\Libraries\Direktbearbeitung;
use PHPUnit\Framework\TestCase;

/** Visueller Editor, Reiter „Direkt“ (22.12.2026): textuelle Änderung einzelner Elemente ohne Nebenwirkungen */
final class DirektbearbeitungTest extends TestCase
{
    private const SRC = "<!doctype html>\n<html>\n<head><title>Test</title></head>\n<body>\n<!-- <h1>Kommentar</h1> -->\n<header class=\"kopf\">\n  <h1 class=\"titel gross\">Willkommen bei uns</h1>\n</header>\n<main>\n  <div class=\"karte\">\n    <div class=\"innen\">\n      <p>\n        Erster Absatz mit <strong>Hervorhebung</strong> drin.\n      </p>\n      <p id=\"zwei\" style=\"color: red; margin: 0\">Zweiter Absatz, ganz schlicht.</p>\n      <a class=\"knopf\" href=\"/alt.html\">Mehr erfahren</a>\n      <img src=\"/bilder/a.jpg\" alt=\"Altes Bild\">\n    </div>\n  </div>\n</main>\n</body>\n</html>\n";

    public function testTextEinfachMitEinrueckung(): void
    {
        $el  = ['tag' => 'p', 'id' => 'zwei', 'classes' => [], 'text' => 'Zweiter Absatz, ganz schlicht.'];
        $erg = Direktbearbeitung::anwenden(self::SRC, 15, $el, ['text' => ['modus' => 'text', 'wert' => "Neu & besser\nZweite Zeile"]], $f);
        $this->assertNotNull($erg, (string) $f);
        [$neu, $was] = $erg;
        $this->assertSame(['Text'], $was);
        $this->assertStringContainsString('<p id="zwei" style="color: red; margin: 0">Neu &amp; besser<br>' . "\n" . 'Zweite Zeile</p>', $neu);
        // alles andere byteidentisch
        $this->assertSame(substr(self::SRC, 0, strpos(self::SRC, '<p id="zwei"')), substr($neu, 0, strpos($neu, '<p id="zwei"')));
        $this->assertStringEndsWith("<a class=\"knopf\" href=\"/alt.html\">Mehr erfahren</a>\n      <img src=\"/bilder/a.jpg\" alt=\"Altes Bild\">\n    </div>\n  </div>\n</main>\n</body>\n</html>\n", $neu);
    }

    public function testTextModusLehntFormatierungAb(): void
    {
        $el  = ['tag' => 'p', 'classes' => [], 'text' => 'Erster Absatz mit Hervorhebung drin.'];
        $erg = Direktbearbeitung::anwenden(self::SRC, 13, $el, ['text' => ['modus' => 'text', 'wert' => 'x']], $f);
        $this->assertNull($erg);
        $this->assertStringContainsString('Formatierungen', (string) $f);
        $ist = Direktbearbeitung::lesen(self::SRC, 13, $el);
        $this->assertFalse($ist['einfach']);
        $this->assertSame('Erster Absatz mit <strong>Hervorhebung</strong> drin.', $ist['innen']);
    }

    public function testHtmlModusBehaeltUmgebung(): void
    {
        $el  = ['tag' => 'p', 'classes' => [], 'text' => 'Erster Absatz mit Hervorhebung drin.'];
        [$neu] = Direktbearbeitung::anwenden(self::SRC, 13, $el, ['text' => ['modus' => 'html', 'wert' => 'Nur <em>kursiv</em>.']], $f);
        $this->assertStringContainsString("<p>\n        Nur <em>kursiv</em>.\n      </p>", $neu);
        $this->assertNull(Direktbearbeitung::anwenden(self::SRC, 13, $el, ['text' => ['modus' => 'html', 'wert' => '<img src=x onerror=alert(1)>']], $f));
    }

    public function testVerlinkungUndTagwechsel(): void
    {
        $a = ['tag' => 'a', 'classes' => ['knopf'], 'text' => 'Mehr erfahren'];
        [$neu, $was] = Direktbearbeitung::anwenden(self::SRC, 16, $a, ['href' => '/neu.html?a=1&b=2', 'target' => '_blank'], $f);
        $this->assertSame(['Verlinkung', 'Zielfenster'], $was);
        $this->assertStringContainsString('<a class="knopf" href="/neu.html?a=1&amp;b=2" target="_blank">Mehr erfahren</a>', $neu);
        $this->assertNull(Direktbearbeitung::anwenden(self::SRC, 16, $a, ['href' => 'javascript:alert(1)'], $f));

        $h = ['tag' => 'h1', 'classes' => ['titel', 'gross'], 'text' => 'Willkommen bei uns'];
        [$neu, $was] = Direktbearbeitung::anwenden(self::SRC, 7, $h, ['tag' => 'h2', 'stil' => ['color' => '#123456', 'font-size' => '2rem']], $f);
        $this->assertSame(['Gestaltung', 'HTML-Tag'], $was);
        $this->assertStringContainsString('<h2 class="titel gross" style="color: #123456; font-size: 2rem">Willkommen bei uns</h2>', $neu);
        $this->assertStringContainsString('<!-- <h1>Kommentar</h1> -->', $neu);
    }

    public function testStilEntfernenUndBild(): void
    {
        $p = ['tag' => 'p', 'id' => 'zwei', 'classes' => [], 'text' => ''];
        [$neu, $was] = Direktbearbeitung::anwenden(self::SRC, 15, $p, ['stil' => ['color' => '']], $f);
        $this->assertSame(['Gestaltung'], $was);
        $this->assertStringContainsString('<p id="zwei" style="margin: 0">', $neu);
        $img0 = ['tag' => 'img', 'classes' => [], 'text' => 'Altes Bild'];
        [$neu] = Direktbearbeitung::anwenden(self::SRC, 17, $img0, ['stil' => ['width' => '50%', 'border-radius' => '12px']], $f);
        $this->assertStringContainsString('<img src="/bilder/a.jpg" alt="Altes Bild" style="width: 50%; border-radius: 12px">', $neu);
        $this->assertNull(Direktbearbeitung::anwenden(self::SRC, 17, $img0, ['stil' => ['width' => '50px; color: red']], $f));
        $ist = Direktbearbeitung::lesen(self::SRC, 15, $p);
        $this->assertSame(['color' => 'red'], $ist['stil']);

        $img = ['tag' => 'img', 'classes' => [], 'text' => 'Altes Bild'];
        [$neu, $was] = Direktbearbeitung::anwenden(self::SRC, 17, $img, ['src' => '/bilder/b.webp', 'alt' => ''], $f);
        $this->assertSame(['Bild', 'Alternativtext'], $was);
        $this->assertStringContainsString('<img src="/bilder/b.webp" alt="">', $neu);
    }

    public function testBildImLink(): void
    {
        $src = "<header>\n  <a class=\"logo\" href=\"/\"><img src=\"bilder/logo.svg\" alt=\"Firma\" width=\"120\"></a>\n</header>\n";
        $a   = ['tag' => 'a', 'classes' => ['logo'], 'text' => ''];
        $ist = Direktbearbeitung::lesen($src, 2, $a);
        $this->assertSame(['src' => 'bilder/logo.svg', 'alt' => 'Firma'], $ist['bild']);
        [$neu, $was] = Direktbearbeitung::anwenden($src, 2, $a, ['src' => '/bilder/logo-neu.svg', 'alt' => 'Neue Firma'], $f);
        $this->assertSame(['Bild', 'Alternativtext'], $was);
        $this->assertSame("<header>\n  <a class=\"logo\" href=\"/\"><img src=\"/bilder/logo-neu.svg\" alt=\"Neue Firma\" width=\"120\"></a>\n</header>\n", $neu);
        // zwei Bilder im Element: nicht eindeutig, Bildfelder entfallen
        $zwei = "<div class=\"g\"><img src=\"a.jpg\"><img src=\"b.jpg\"></div>\n";
        $this->assertNull(Direktbearbeitung::lesen($zwei, 1, ['tag' => 'div', 'classes' => ['g'], 'text' => ''])['bild']);
        $this->assertSame([], Direktbearbeitung::anwenden($zwei, 1, ['tag' => 'div', 'classes' => ['g'], 'text' => ''], ['src' => '/c.jpg'], $f)[1]);
    }

    public function testVerschachtelteGleicheTagsUndKeinTreffer(): void
    {
        $aussen = ['tag' => 'div', 'classes' => ['karte'], 'text' => 'Erster Absatz mit Hervorhebung drin. Zweiter Absatz'];
        $s = Direktbearbeitung::abgrenzen(self::SRC, 10, $aussen);
        $this->assertSame('<div class="karte">', substr(self::SRC, $s[0], $s[1] - $s[0]));
        $this->assertSame('</div>', substr(self::SRC, $s[2], $s[3] - $s[2]));
        $innen = ['tag' => 'div', 'classes' => ['innen'], 'text' => ''];
        $s2 = Direktbearbeitung::abgrenzen(self::SRC, 11, $innen);
        $this->assertSame('<div class="innen">', substr(self::SRC, $s2[0], $s2[1] - $s2[0]));
        $this->assertGreaterThan($s[0], $s2[0]);
        $this->assertLessThan($s[2], $s2[3]);
        $this->assertNull(Direktbearbeitung::abgrenzen(self::SRC, 15, ['tag' => 'p', 'id' => 'gibtsnicht', 'classes' => [], 'text' => '']));
        $this->assertNull(Direktbearbeitung::abgrenzen(self::SRC, 99, ['tag' => 'p', 'classes' => [], 'text' => '']));
    }
}
