<?php

declare(strict_types=1);

namespace App\Libraries\Bild;

use RuntimeException;

/** IONOS AI Model Hub, OpenAI-kompatible Bild-Endpunkte (/images/generations, /images/edits). */
final class Ionos implements BildAnbieter
{
    private string $key;
    private string $base;

    public function __construct(private string $modell)
    {
        $cfg = config('Ki');
        $this->key  = (string) $cfg->ionos['key'];
        $this->base = rtrim((string) $cfg->ionos['baseURL'], '/');
        if ($this->key === '') {
            throw new RuntimeException('IONOS-Schlüssel fehlt (ki.ionos.key).');
        }
    }

    public function modell(): string
    {
        return $this->modell;
    }

    public function erzeugen(string $prompt, int $breite, int $hoehe, int $anzahl): array
    {
        $bilder = [];
        // n > 1 liefert der Endpunkt nicht zuverlässig; je Variante ein Aufruf
        for ($i = 0; $i < $anzahl; $i++) {
            $antwort = $this->json('/images/generations', ['model' => $this->modell, 'prompt' => $prompt, 'size' => $breite . 'x' . $hoehe, 'n' => 1, 'response_format' => 'b64_json']);
            $bilder[] = $this->bytes($antwort);
        }

        return $bilder;
    }

    public function bearbeiten(string $bildBytes, string $anweisung, ?string $maskePng = null): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sw-bild');
        file_put_contents($tmp, $bildBytes);
        $felder = ['model' => $this->modell, 'prompt' => $anweisung, 'response_format' => 'b64_json', 'image' => new \CURLFile($tmp, 'image/png', 'bild.png')];
        $tmpM = null;
        if ($maskePng !== null) {
            $tmpM = tempnam(sys_get_temp_dir(), 'sw-maske');
            file_put_contents($tmpM, $maskePng);
            $felder['mask'] = new \CURLFile($tmpM, 'image/png', 'maske.png');
        }
        try {
            $antwort = $this->multipart('/images/edits', $felder);
        } finally {
            @unlink($tmp);
            if ($tmpM !== null) {
                @unlink($tmpM);
            }
        }

        return $this->bytes($antwort);
    }

    public function ekCent(int $breite, int $hoehe): float
    {
        $p  = config('Ki')->bildPreise[$this->modell] ?? ['cent_je_mp' => 2.0];
        $mp = $breite * $hoehe / 1_000_000;
        if (isset($p['cent_je_bild'])) {
            return round((float) $p['cent_je_bild'], 4);
        }

        $weitere = (float) ($p['cent_je_weiterem_mp'] ?? $p['cent_je_mp']);

        return round((float) $p['cent_je_mp'] + max(0.0, $mp - 1.0) * $weitere, 4);
    }

    private function json(string $pfad, array $body): array
    {
        $c = curl_init($this->base . $pfad);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key, 'Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 180]);

        return $this->auswerten($c);
    }

    private function multipart(string $pfad, array $felder): array
    {
        $c = curl_init($this->base . $pfad);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $felder, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 180]);

        return $this->auswerten($c);
    }

    private function auswerten(\CurlHandle $c): array
    {
        $roh  = curl_exec($c);
        $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $err  = curl_error($c);
        if ($roh === false) {
            throw new RuntimeException('Bild-Anbieter nicht erreichbar: ' . $err);
        }
        $d = json_decode((string) $roh, true);
        if ($code !== 200 || ! is_array($d)) {
            $m = is_array($d) ? ($d['error']['message'] ?? $d['detail'] ?? json_encode($d)) : substr((string) $roh, 0, 200);
            throw new RuntimeException('Bild-Anbieter antwortet ' . $code . ': ' . (is_string($m) ? $m : json_encode($m)));
        }

        return $d;
    }

    private function bytes(array $antwort): string
    {
        $b64 = $antwort['data'][0]['b64_json'] ?? null;
        if ($b64 === null) {
            throw new RuntimeException('Bild-Anbieter lieferte kein Bild.');
        }
        $bytes = base64_decode($b64, true);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('Bild-Anbieter lieferte unlesbare Daten.');
        }

        return $bytes;
    }
}
