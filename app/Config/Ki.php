<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * KI-Anbindung. Schlüssel und Modelle kommen aus der .env (ki.anthropic.key usw.), Preise stehen hier.
 * Preise in US-Dollar je Million Token (Stand 19.12.2026, Quelle: Anthropic-Preisliste); Umrechnung mit kurs.usd.
 */
class Ki extends BaseConfig
{
    public array $anthropic = [
        'key'              => '',
        'modellStandard'   => 'claude-sonnet-5-5',
        'modellGruendlich' => 'claude-opus-5-5',
    ];

    public array $ionos = [
        'key'          => '',
        'baseURL'      => 'https://openai.inference.de-txl.ionos.com/v1',
        'bildStandard' => 'black-forest-labs/FLUX.2-klein-4B',
    ];

    /** Wechselkurs: 1 USD = kurs.usd EUR */
    public array $kurs = ['usd' => 0.92, 'stand' => '2026-12-19'];

    /** @var array<string, array{ein: float, aus: float, cache_lesen: float, cache_schreiben: float}> USD je MTok */
    public array $preise = [
        'claude-sonnet-5-5' => ['ein' => 2.0, 'aus' => 10.0, 'cache_lesen' => 0.10, 'cache_schreiben' => 2.50],
        'claude-opus-5-5'   => ['ein' => 4.0, 'aus' => 20.0, 'cache_lesen' => 0.20, 'cache_schreiben' => 5.00],
        'claude-haiku-5-5'  => ['ein' => 1.0, 'aus' => 5.0,  'cache_lesen' => 0.10, 'cache_schreiben' => 1.25],
    ];

    /** Grenzen je Lauf */
    public int $maxSchritte      = 60;
    public int $maxSekunden      = 900;
    public int $maxTokensAntwort = 16000;
    public int $maxDateiZeichen  = 200000;
}
