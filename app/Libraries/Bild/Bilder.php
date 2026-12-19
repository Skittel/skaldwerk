<?php

declare(strict_types=1);

namespace App\Libraries\Bild;

use App\Libraries\Arbeitsstand;
use App\Libraries\Dateien;
use Imagick;
use RuntimeException;

/** Bildarbeiten einer Webseite: Formate, WebP-Umwandlung, Begleitdatei, Ableitungen ohne KI (Vertrag 13.2). */
final class Bilder
{
    /** Formatname → [Breite, Höhe] (Vielfache von 16, um 1 MP) */
    public const FORMATE = [
        'quer'    => [1280, 720],
        'hoch'    => [768, 1024],
        'quadrat' => [1024, 1024],
        'banner'  => [1536, 512],
    ];
    public const MAX_BYTES = 20971520;
    public const WEBP_QUALITAET = 82;

    private Dateien $dateien;

    public function __construct(private Arbeitsstand $arbeit, private array $webseite)
    {
        $this->dateien = new Dateien($arbeit);
    }

    public static function anbieter(string $stufe): BildAnbieter
    {
        $cfg = config('Ki');
        // Gründlich-Modell noch nicht gewählt (Vertrag 13.1) → vorerst dasselbe Modell
        return new Ionos((string) ($stufe === 'gruendlich' && ! empty($cfg->ionos['bildGruendlich']) ? $cfg->ionos['bildGruendlich'] : $cfg->ionos['bildStandard']));
    }

    /** Stilprofil der Webseite dem Prompt voranstellen */
    public function promptMitStil(string $prompt): string
    {
        $stil = trim((string) ($this->webseite['stilprofil'] ?? ''));

        return $stil === '' ? $prompt : $stil . "\n\n" . $prompt;
    }

    /** Dateiname ohne Endung bereinigen (bilder/<name>.webp) */
    public static function name(string $roh): string
    {
        $n = strtolower(trim($roh));
        $n = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $n);
        $n = (string) (@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $n) ?: $n);
        $n = preg_replace('/\.(webp|png|jpe?g|gif|avif)$/', '', $n);
        $n = preg_replace('/[^a-z0-9_-]+/', '-', $n);
        $n = trim(preg_replace('/-+/', '-', $n), '-');

        return $n === '' ? 'bild-' . date('Ymd-His') : substr($n, 0, 60);
    }

    /** Bild-Bytes als WebP speichern; liefert den relativen Pfad */
    public function speichern(string $bytes, string $relPfad, array $begleit = []): string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException('Bild größer als 20 MB.');
        }
        $im = new Imagick();
        $im->readImageBlob($bytes);
        $im->setImageFormat('webp');
        $im->setImageCompressionQuality(self::WEBP_QUALITAET);
        $im->stripImage();
        $webp = $im->getImageBlob();
        $breite = $im->getImageWidth();
        $hoehe  = $im->getImageHeight();
        $im->clear();
        $this->dateien->schreiben($relPfad, $webp);
        if ($begleit !== []) {
            $this->dateien->schreiben(preg_replace('/\.webp$/', '', $relPfad) . '.json', json_encode($begleit + ['breite' => $breite, 'hoehe' => $hoehe, 'bytes' => strlen($webp), 'zeit' => date(DATE_ATOM)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }

        return $relPfad;
    }

    /** Bild laden und als PNG-Bytes liefern (für den Anbieter) plus Maße */
    public function alsPng(string $relPfad): array
    {
        if (! is_file($this->dateien->voll($relPfad))) {
            throw new RuntimeException('Bild nicht gefunden: ' . $relPfad);
        }
        $im = new Imagick($this->dateien->voll($relPfad));
        $im->setImageFormat('png');
        $r = ['bytes' => $im->getImageBlob(), 'breite' => $im->getImageWidth(), 'hoehe' => $im->getImageHeight()];
        $im->clear();

        return $r;
    }

    /** Ableitung ohne KI: skalieren (Breite, Höhe 0 = proportional), optional Ausschnitt x,y,b,h */
    public function ableiten(string $quelle, string $ziel, int $breite, int $hoehe = 0, ?array $ausschnitt = null): array
    {
        if (! is_file($this->dateien->voll($quelle))) {
            throw new RuntimeException('Bild nicht gefunden: ' . $quelle);
        }
        $im = new Imagick($this->dateien->voll($quelle));
        if ($ausschnitt !== null) {
            [$x, $y, $b, $h] = $ausschnitt;
            $im->cropImage(max(1, $b), max(1, $h), max(0, $x), max(0, $y));
            $im->setImagePage(0, 0, 0, 0);
        }
        if ($breite > 0 || $hoehe > 0) {
            $im->resizeImage($breite, $hoehe, Imagick::FILTER_LANCZOS, 1, $breite > 0 && $hoehe > 0);
        }
        $endung = Dateien::endung($ziel) ?: 'webp';
        $im->setImageFormat($endung === 'jpg' ? 'jpeg' : $endung);
        if (in_array($endung, ['webp', 'jpg', 'jpeg'], true)) {
            $im->setImageCompressionQuality(self::WEBP_QUALITAET);
        }
        $im->stripImage();
        $this->dateien->schreiben($ziel, $im->getImageBlob());
        $r = ['pfad' => $ziel, 'breite' => $im->getImageWidth(), 'hoehe' => $im->getImageHeight()];
        $im->clear();

        return $r;
    }

    public static function mime(string $relPfad): string
    {
        return Dateien::mime($relPfad);
    }
}
