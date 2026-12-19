<?php

declare(strict_types=1);

namespace App\Libraries;

/** Was Weiche und Filter für den laufenden Aufruf festgestellt haben. */
final class Kontext
{
    /** @var array<string,mixed>|null Zeile aus verwaltungen (Verwaltungs-API) */
    public static ?array $verwaltung = null;

    public static ?Hostweiche $host = null;

    /** @var array<string,mixed>|null Zeile aus sitzungen (Editor) */
    public static ?array $sitzung = null;

    /** @var array<string,mixed>|null Zeile aus api_zugaenge (Bearbeitungs-API) */
    public static ?array $zugang = null;

    /** @var array<string,mixed>|null Zeile aus webseiten (Editor, Vorschau) */
    public static ?array $webseite = null;
}
