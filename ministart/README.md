# Skaldwerk MiniStart

Die kleinste mögliche Verwaltung für Skaldwerk: **eine PHP-Seite, ein Knopf**. Kein eigenes Login, keine Optionen.
Der Knopf meldet die in `konfig.php` eingetragene Person in der eigenen Skaldwerk-Webseite an. Beim ersten Klick wird
die Webseite angelegt, falls es sie noch nicht gibt.

MiniStart ist die „Verwaltung“ im Sinne des [API-Vertrags](../docs/api-vertrag.md): sie besitzt den geheimen
Ed25519-Schlüssel, Skaldwerk kennt nur den öffentlichen.

## Einrichten

1. Schlüsselpaar erzeugen (siehe `konfig.beispiel.php`), den **öffentlichen** Schlüssel dem Skaldwerk-Betreiber geben
   (er trägt die Verwaltung mit `php spark verwaltung:anlegen "Name" <kid> <publicKeyHex> [ip,…]` ein).
2. `konfig.beispiel.php` nach `konfig.php` kopieren, Werte eintragen (Basis-URL, kid, geheimer Schlüssel, Kennung, Name, Person).
3. `index.php` und `konfig.php` auf einen Webserver mit PHP ≥ 8.1, `sodium` und `curl` legen – **und die Seite schützen**
   (Basic-Auth, IP-Beschränkung oder VPN). MiniStart selbst prüft niemanden; wer die Seite erreicht, kann sich anmelden.
4. Seite aufrufen, Knopf drücken → Weiterleitung in den Editor unter `https://<kennung>.skaldwerk.site/`.

Lokaler Test: `php -S 127.0.0.1:8088 -t ministart/` und im Browser `http://127.0.0.1:8088/` öffnen.

## Was MiniStart nicht kann

Keine Benutzerverwaltung, keine Rechteverwaltung, kein Veröffentlichen („Online stellen“ fehlt im Editor, weil MiniStart keine
externen Knöpfe mitgibt), kein Abholen von Ständen, keine Abrechnung. Dafür braucht es eine vollständige Verwaltung wie
Kuratoron Static – oder einen Ausbau von MiniStart.
