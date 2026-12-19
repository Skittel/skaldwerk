<?php

declare(strict_types=1);

namespace App\Libraries;

/** Was der Filter für den laufenden Aufruf festgestellt hat (Verwaltung bzw. später Sitzung/Zugang). */
final class Kontext
{
    /** @var array<string,mixed>|null Zeile aus verwaltungen */
    public static ?array $verwaltung = null;
}
