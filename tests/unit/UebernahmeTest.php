<?php

declare(strict_types=1);

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use App\Libraries\Uebernahme;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Website-Übernahme (22.12.2026): Pfadabbildung, Adressauflösung und der Verweis-Scanner – ohne Netz.
 *
 * @internal
 */
final class UebernahmeTest extends CIUnitTestCase
{
    private Uebernahme $u;

    protected function setUp(): void
    {
        parent::setUp();
        $arbeit  = new Arbeitsstand(['id' => 999999]); // kein Dateizugriff in diesen Tests
        $this->u = new Uebernahme(new Dateien($arbeit), ['maxSeiten' => 10, 'maxDateien' => 100, 'maxBytes' => 1000000, 'maxDateiBytes' => 100000, 'maxSekunden' => 10]);
        $r = new ReflectionProperty(Uebernahme::class, 'eigeneHosts');
        $r->setValue($this->u, ['www.beispiel.de' => true, 'beispiel.de' => true]);
    }

    public function testPfadeFuerSeiten(): void
    {
        $this->assertSame('index.html', $this->u->pfadFuer('https://www.beispiel.de/', true, 'text/html'));
        $this->assertSame('ueber-uns/index.html', $this->u->pfadFuer('https://www.beispiel.de/ueber-uns/', true, 'text/html'));
        $this->assertSame('ueber-uns/index.html', $this->u->pfadFuer('https://www.beispiel.de/ueber-uns', true, 'text/html'));
        $this->assertSame('kontakt.html', $this->u->pfadFuer('https://www.beispiel.de/kontakt.php', true, 'text/html'));
        $this->assertSame('index.q-' . substr(sha1('p=12'), 0, 8) . '.html', $this->u->pfadFuer('https://www.beispiel.de/?p=12', true, 'text/html'));
        $this->assertSame('über uns/index.html', $this->u->pfadFuer('https://www.beispiel.de/%C3%BCber%20uns/', true, 'text/html'));
    }

    public function testPfadeFuerDateien(): void
    {
        $this->assertSame('wp-content/themes/x/style.q-' . substr(sha1('ver=6.4'), 0, 8) . '.css', $this->u->pfadFuer('https://www.beispiel.de/wp-content/themes/x/style.css?ver=6.4', false, 'text/css'));
        $this->assertSame('wp-includes/js/jquery/jquery.min.js', $this->u->pfadFuer('https://beispiel.de/wp-includes/js/jquery/jquery.min.js', false, 'application/javascript'));
        $this->assertSame('bild.q-' . substr(sha1('id=3'), 0, 8) . '.jpg', $this->u->pfadFuer('https://www.beispiel.de/bild.php?id=3', false, 'image/jpeg'));
        $this->assertSame('loader.js', $this->u->pfadFuer('https://www.beispiel.de/loader.axd', false, 'application/javascript'));
        $this->assertSame('skript.js', $this->u->pfadFuer('https://www.beispiel.de/skript.js', false, 'text/plain'), 'passende Endung bleibt trotz text/plain');
        $this->assertSame('extern/fonts.gstatic.com/s/roboto/v30/abc.woff2', $this->u->pfadFuer('https://fonts.gstatic.com/s/roboto/v30/abc.woff2', false, 'font/woff2'));
        $this->assertSame('extern/fonts.googleapis.com/css2.q-' . substr(sha1('family=Roboto'), 0, 8) . '.css', $this->u->pfadFuer('https://fonts.googleapis.com/css2?family=Roboto', false, 'text/css'));
        $this->assertSame('a/datei.pdf', $this->u->pfadFuer('https://www.beispiel.de/a/', false, 'application/pdf'));
    }

    public function testSegmentBereinigung(): void
    {
        $this->assertSame('a-b', Uebernahme::segment('a+b'));
        $this->assertSame('x', Uebernahme::segment('..'));
        $this->assertSame('.well-known', Uebernahme::segment('.well-known'));
        $this->assertSame('foo', Uebernahme::segment('@foo'));
        $this->assertSame('xfoo.', Uebernahme::segment('.foo.'));
        $this->assertNotNull(Dateien::normalisieren(Uebernahme::segment('wp-content') . '/' . Uebernahme::segment('bild (1).png')));
    }

    public function testAufloesen(): void
    {
        $b = 'https://www.beispiel.de/blog/artikel/';
        $this->assertSame('https://www.beispiel.de/css/a.css', $this->u->aufloesen('/css/a.css', $b));
        $this->assertSame('https://www.beispiel.de/blog/artikel/bild.png', $this->u->aufloesen('bild.png', $b));
        $this->assertSame('https://www.beispiel.de/blog/x.png', $this->u->aufloesen('../x.png', $b));
        $this->assertSame('https://cdn.example/x.js', $this->u->aufloesen('//cdn.example/x.js', $b));
        $this->assertSame('https://www.beispiel.de/blog/artikel/?s=1', $this->u->aufloesen('?s=1', $b));
        $this->assertNull($this->u->aufloesen('#oben', $b));
        $this->assertNull($this->u->aufloesen('mailto:a@b.de', $b));
        $this->assertNull($this->u->aufloesen('data:image/png;base64,AAAA', $b));
        $this->assertNull($this->u->aufloesen('javascript:void(0)', $b));
    }

    public function testRelativ(): void
    {
        $this->assertSame('css/a.css', Uebernahme::relativ('index.html', 'css/a.css'));
        $this->assertSame('../css/a.css', Uebernahme::relativ('blog/index.html', 'css/a.css'));
        $this->assertSame('../../index.html', Uebernahme::relativ('a/b/c.html', 'index.html'));
        $this->assertSame('../bilder/mein%20bild.png', Uebernahme::relativ('x/y.css', 'bilder/mein bild.png'));
    }

    public function testScannerFindetUndErsetztNurVerweise(): void
    {
        $html = '<!doctype html><html><head><link rel="stylesheet" href="/css/a.css?v=1"><link rel="canonical" href="https://www.beispiel.de/">'
            . '<script src="https://www.googletagmanager.com/gtag/js"></script><style>body{background:url("/b/hintergrund.jpg")}</style></head>'
            . '<body style="background-image:url(\'/b/body.png\')"><!-- <img src="/kommentar.png"> -->'
            . '<a href="/ueber-uns/">Über</a> <a href="#oben">hoch</a> <img src="/b/logo.png" srcset="/b/logo.png 1x, /b/logo@2x.png 2x" alt="x">'
            . '<script>var s = "<img src=\"/js-string.png\">";</script><form action="/wp-comments-post.php"></form></body></html>';

        $gefunden = [];
        $this->u->verweiseHtml($html, 'https://www.beispiel.de/', static function (string $abs, string $rolle, string $tag) use (&$gefunden): ?string {
            $gefunden[$abs] = $rolle;

            return null;
        });
        $this->assertSame('asset', $gefunden['https://www.beispiel.de/css/a.css?v=1']);
        $this->assertSame('skript', $gefunden['https://www.googletagmanager.com/gtag/js']);
        $this->assertSame('asset', $gefunden['https://www.beispiel.de/b/hintergrund.jpg']);
        $this->assertSame('asset', $gefunden['https://www.beispiel.de/b/body.png']);
        $this->assertSame('seite', $gefunden['https://www.beispiel.de/ueber-uns/']);
        $this->assertSame('asset', $gefunden['https://www.beispiel.de/b/logo@2x.png']);
        $this->assertArrayNotHasKey('https://www.beispiel.de/', $gefunden, 'canonical wird nicht angefasst');
        $this->assertArrayNotHasKey('https://www.beispiel.de/kommentar.png', $gefunden, 'Kommentare werden nicht gelesen');
        $this->assertArrayNotHasKey('https://www.beispiel.de/js-string.png', $gefunden, 'Skriptinhalt wird nicht gelesen');
        $this->assertArrayNotHasKey('https://www.beispiel.de/wp-comments-post.php', $gefunden, 'Formularziele bleiben');

        $neu = $this->u->verweiseHtml($html, 'https://www.beispiel.de/', static function (string $abs, string $rolle, string $tag): ?string {
            return match ($abs) {
                'https://www.beispiel.de/css/a.css?v=1' => 'css/a.q-1.css',
                'https://www.beispiel.de/b/logo.png'    => 'b/logo.png',
                'https://www.beispiel.de/b/logo@2x.png' => 'b/logo%402x.png',
                'https://www.beispiel.de/b/body.png'    => 'b/body.png',
                'https://www.beispiel.de/ueber-uns/'    => 'https://www.beispiel.de/ueber-uns/',
                default                                 => null,
            };
        });
        $this->assertStringContainsString('href="css/a.q-1.css"', $neu);
        $this->assertStringContainsString('srcset="b/logo.png 1x, b/logo%402x.png 2x"', $neu);
        $this->assertStringContainsString('style="background-image:url(\'b/body.png\')"', $neu);
        $this->assertStringContainsString('<a href="https://www.beispiel.de/ueber-uns/">', $neu);
        $this->assertStringContainsString('<!-- <img src="/kommentar.png"> -->', $neu, 'Kommentar unverändert');
        $this->assertStringContainsString('var s = "<img src=\"/js-string.png\">"', $neu, 'Skriptinhalt unverändert');
        $this->assertStringContainsString('src="https://www.googletagmanager.com/gtag/js"', $neu, 'fremdes Skript unverändert');
        // Alles, was nicht ersetzt wurde, ist byteidentisch: Ersetzungen rückgängig → Original
        $zurueck = str_replace(['css/a.q-1.css', 'b/logo.png 1x, b/logo%402x.png 2x', 'src="b/logo.png"', 'url(\'b/body.png\')', 'https://www.beispiel.de/ueber-uns/'], ['/css/a.css?v=1', '/b/logo.png 1x, /b/logo@2x.png 2x', 'src="/b/logo.png"', 'url(\'/b/body.png\')', '/ueber-uns/'], $neu);
        $this->assertSame($html, $zurueck);
    }

    public function testBaseHrefWirdEntfernt(): void
    {
        $html = '<html><head><base href="https://www.beispiel.de/" /><link rel="stylesheet" href="css/a.css"></head><body><base target="_blank"></body></html>';
        $this->assertSame('<html><head><link rel="stylesheet" href="css/a.css"></head><body><base target="_blank"></body></html>', Uebernahme::ohneBase($html), 'base href fällt weg, base target bleibt');
        $this->assertSame('<head></head>', Uebernahme::ohneBase('<head><BASE HREF=https://www.beispiel.de/ target=_self></head>'), 'auch ohne Anführungszeichen');
        $this->assertSame('<head></head>', Uebernahme::ohneBase('<head></head>'), 'ohne base unverändert');
    }

    public function testJsonAttributeWerdenUmgeschrieben(): void
    {
        $html = '<div data-settings="{&quot;background_background&quot;:&quot;video&quot;,&quot;background_video_link&quot;:&quot;https:\/\/www.beispiel.de\/wp-content\/uploads\/film.mp4&quot;,&quot;link&quot;:{&quot;url&quot;:&quot;https:\/\/www.beispiel.de\/kontakt\/&quot;},&quot;bild&quot;:{&quot;url&quot;:&quot;https://www.beispiel.de/b/x.jpg&quot;,&quot;id&quot;:12}}" data-id="12">x</div>';
        $gefunden = [];
        $neu = $this->u->verweiseHtml($html, 'https://www.beispiel.de/', static function (string $abs, string $rolle) use (&$gefunden): ?string {
            $gefunden[$abs] = $rolle;

            return match ($abs) {
                'https://www.beispiel.de/wp-content/uploads/film.mp4' => 'wp-content/uploads/film.mp4',
                'https://www.beispiel.de/b/x.jpg'                     => 'b/x.jpg',
                default                                               => null,
            };
        });
        $this->assertSame(['https://www.beispiel.de/wp-content/uploads/film.mp4' => 'asset', 'https://www.beispiel.de/b/x.jpg' => 'asset'], $gefunden, 'Seitenlink im JSON wird nicht geholt');
        $this->assertStringContainsString('&quot;background_video_link&quot;:&quot;wp-content\/uploads\/film.mp4&quot;', $neu, 'maskierte Schrägstriche bleiben');
        $this->assertStringContainsString('&quot;url&quot;:&quot;b/x.jpg&quot;', $neu, 'unmaskierte Form bleibt unmaskiert');
        $this->assertStringContainsString('&quot;url&quot;:&quot;https:\/\/www.beispiel.de\/kontakt\/&quot;', $neu, 'Seitenlink unverändert');
        $this->assertStringContainsString(' data-id="12"', $neu);
        $this->assertNull($this->u->jsonBearbeiten('{"a":1}', 'https://www.beispiel.de/', static fn (string $abs): ?string => 'x'));
        $this->assertFalse(Uebernahme::siehtNachJsonAus('{a}'));
        $this->assertSame($html, $this->u->verweiseHtml($html, 'https://www.beispiel.de/', static fn (): ?string => null), 'ohne Ersatz byteidentisch');
    }

    public function testMitschnittAusnehmen(): void
    {
        $skript = ['ausloeser' => ['typ' => 'script', 'url' => 'https://cdn.fremd.de/app.js']];
        $parser = ['ausloeser' => ['typ' => 'parser', 'url' => 'https://fonts.googleapis.com/css2?family=Open+Sans']];
        $this->assertTrue(Uebernahme::mitschnittAusnehmen($skript, false), 'fremde Datei aus Skript bleibt draußen');
        $this->assertFalse(Uebernahme::mitschnittAusnehmen($skript, true), 'eigene Datei aus Skript bleibt drin');
        $this->assertFalse(Uebernahme::mitschnittAusnehmen($parser, false), 'fremde Schrift aus Stylesheet bleibt drin');
        $this->assertFalse(Uebernahme::mitschnittAusnehmen([], false), 'ohne Auslöser wie bisher');
    }

    public function testMitschnittRolle(): void
    {
        $this->assertSame('datei', Uebernahme::mitschnittRolle('script', 'application/javascript', true));
        $this->assertSame('datei', Uebernahme::mitschnittRolle('xhr', 'application/json', true));
        $this->assertNull(Uebernahme::mitschnittRolle('document', 'text/html', true), 'Seiten und iframes nicht');
        $this->assertNull(Uebernahme::mitschnittRolle('fetch', 'text/html', true));
        $this->assertSame('skript', Uebernahme::mitschnittRolle('script', 'text/javascript', false), 'fremdes Skript nur melden');
        $this->assertSame('datei', Uebernahme::mitschnittRolle('font', 'font/woff2', false));
        $this->assertSame('datei', Uebernahme::mitschnittRolle('image', 'image/webp', false));
        $this->assertSame('datei', Uebernahme::mitschnittRolle('other', 'text/css', false));
        $this->assertNull(Uebernahme::mitschnittRolle('xhr', 'application/json', false), 'fremde Daten nicht');
    }

    public function testJsonSkripteZeigenAufKopie(): void
    {
        $u = $this->u;
        $html = '<script type="importmap">{"imports":{"@wordpress/interactivity":"https://www.beispiel.de/wp-includes/js/dist/script-modules/interactivity/index.min.js?ver=abc"}}</script>'
            . '<script id="wp-emoji-settings" type="application/json">{"source":{"concatemoji":"https://www.beispiel.de/wp-includes/js/wp-emoji-release.min.js?ver=7.1"},"seite":"https://www.beispiel.de/ueber-uns/"}</script>'
            . '<script type="application/ld+json">{"url":"https://www.beispiel.de/x.js"}</script>';
        $f   = static fn (string $abs): ?string => str_contains($abs, 'index.min.js') ? 'wp-includes/js/dist/script-modules/interactivity/index.min.q-abc.js' : (str_contains($abs, 'wp-emoji') ? 'wp-includes/js/wp-emoji-release.min.js' : null);
        $neu = $u->jsonSkripteUmschreiben($html, 'https://www.beispiel.de/', $f);
        $this->assertStringContainsString('{"imports":{"@wordpress/interactivity":"wp-includes/js/dist/script-modules/interactivity/index.min.q-abc.js"}}', $neu);
        $this->assertStringContainsString('"concatemoji":"wp-includes/js/wp-emoji-release.min.js"', $neu);
        $this->assertStringContainsString('"seite":"https://www.beispiel.de/ueber-uns/"', $neu, 'Seitenlinks in JSON bleiben');
        $this->assertStringContainsString('{"url":"https://www.beispiel.de/x.js"}', $neu, 'JSON-LD bleibt');
        $this->assertSame($html, $u->jsonSkripteUmschreiben($html, 'https://www.beispiel.de/', static fn (string $abs): ?string => null));
    }

    public function testWurzelrelativInJavascript(): void
    {
        $js = 'var a = "https://www.beispiel.de/wp-content/x.js", b = \'http://beispiel.de/bild.png\', c = "//www.beispiel.de/f.woff2";'
            . ' var cfg = {"assets":"https:\\/\\/www.beispiel.de\\/wp-content\\/plugins\\/", "ajax":"https:\\/\\/beispiel.de\\/wp-admin\\/admin-ajax.php"};'
            . ' var fremd = "https://cdn.beispiel.de/x.js", sub = "https://api.beispiel.de/", origin = "https://www.beispiel.de", mail = "a@beispiel.de/x";';
        $neu = $this->u->wurzelrelativ($js, $n);
        $this->assertSame(5, $n);
        $this->assertStringContainsString('var a = "/wp-content/x.js", b = \'/bild.png\', c = "/f.woff2";', $neu);
        $this->assertStringContainsString('{"assets":"\\/wp-content\\/plugins\\/", "ajax":"\\/wp-admin\\/admin-ajax.php"}', $neu);
        $this->assertStringContainsString('fremd = "https://cdn.beispiel.de/x.js", sub = "https://api.beispiel.de/", origin = "https://www.beispiel.de", mail = "a@beispiel.de/x"', $neu, 'fremde Hosts, Origin ohne Pfad und Mail bleiben');
        $this->assertSame('x', $this->u->wurzelrelativ('x', $n));
        $this->assertSame(0, $n);
    }

    public function testInlineSkripteWurzelrelativ(): void
    {
        $html = '<html><head><script type="application/ld+json">{"@id":"https:\\/\\/www.beispiel.de\\/#website"}</script>'
            . '<script>var u = "https://www.beispiel.de/wp-content/a.js";</script>'
            . '<script type="text/javascript">var v = "https://www.beispiel.de/b.js";</script>'
            . '<script type="text/template"><img src="https://www.beispiel.de/t.png"></script>'
            . '<script type="module">import x from "https://www.beispiel.de/m.js";</script></head>'
            . '<body><a href="https://www.beispiel.de/seite/">bleibt</a></body></html>';
        $neu = $this->u->skripteWurzelrelativ($html, $n);
        $this->assertSame(3, $n);
        $this->assertStringContainsString('{"@id":"https:\\/\\/www.beispiel.de\\/#website"}', $neu, 'JSON-LD unverändert');
        $this->assertStringContainsString('var u = "/wp-content/a.js"', $neu);
        $this->assertStringContainsString('var v = "/b.js"', $neu);
        $this->assertStringContainsString('<img src="https://www.beispiel.de/t.png">', $neu, 'Template unverändert');
        $this->assertStringContainsString('import x from "/m.js"', $neu);
        $this->assertStringContainsString('<a href="https://www.beispiel.de/seite/">', $neu, 'Attribute außerhalb von Skripten unverändert');
        $this->assertTrue(Uebernahme::istSkript('application/javascript', 'x.axd'));
        $this->assertTrue(Uebernahme::istSkript('text/plain', 'x.mjs'));
        $this->assertFalse(Uebernahme::istSkript('application/json', 'x.json'));
    }

    public function testCssScanner(): void
    {
        $css = '@import "basis.css"; .a{background:url(../bilder/a.png)} .b{background:url("data:image/png;base64,AA")} @font-face{src:url(\'schrift.woff2?v=2\') format("woff2")}';
        $erg = $this->u->verweiseCss($css, 'https://www.beispiel.de/css/stil.css', static fn (string $abs): ?string => match ($abs) {
            'https://www.beispiel.de/css/basis.css'        => 'basis.css',
            'https://www.beispiel.de/bilder/a.png'         => '../bilder/a.png',
            'https://www.beispiel.de/css/schrift.woff2?v=2' => 'schrift.q-1.woff2',
            default                                        => null,
        });
        $this->assertSame('@import "basis.css"; .a{background:url("../bilder/a.png")} .b{background:url("data:image/png;base64,AA")} @font-face{src:url(\'schrift.q-1.woff2\') format("woff2")}', $erg);
    }
}
