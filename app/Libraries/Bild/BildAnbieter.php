<?php

declare(strict_types=1);

namespace App\Libraries\Bild;

/** Bild-Anbieter-Schnittstelle (Vertrag 13.1): erzeugen und bearbeiten; beschreiben läuft über das Textmodell. */
interface BildAnbieter
{
    public function modell(): string;

    /** @return list<string> PNG/JPEG-Bytes je Variante */
    public function erzeugen(string $prompt, int $breite, int $hoehe, int $anzahl): array;

    /** @param string|null $maskePng PNG, transparente Stellen = zu ändern */
    public function bearbeiten(string $bildBytes, string $anweisung, ?string $maskePng = null): string;

    /** EK in Cent für ein Bild dieser Größe */
    public function ekCent(int $breite, int $hoehe): float;
}
