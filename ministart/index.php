<?php
/**
 * Skaldwerk MiniStart – die kleinste mögliche „Verwaltung“ (21.12.2026).
 *
 * Eine einzige PHP-Seite ohne eigene Anmeldung und ohne Optionen: ein Knopf, der die konfigurierte Person in der
 * eigenen Skaldwerk-Webseite anmeldet. MiniStart ist die Verwaltung im Sinne des API-Vertrags (docs/api-vertrag.md):
 * sie besitzt den geheimen Ed25519-Schlüssel, legt die Webseite beim ersten Aufruf an und stellt Sitzungen aus.
 *
 * WICHTIG: Diese Seite selbst hat keinen Schutz. Wer sie aufrufen kann, kann sich anmelden. Betreiben Sie sie nur
 * hinter einem Schutz des Webservers (Basic-Auth, IP-Beschränkung, VPN) oder lokal. Die Datei konfig.php darf nie
 * im Webroot lesbar sein – lassen Sie sie außerhalb oder schützen Sie *.php-Quelltext wie üblich.
 */
declare(strict_types=1);

$konfigDatei = __DIR__ . '/konfig.php';
if (! is_file($konfigDatei)) {
    http_response_code(500);
    exit('konfig.php fehlt – kopieren Sie konfig.beispiel.php nach konfig.php und tragen Sie die Werte ein.');
}
/** @var array<string, mixed> $k */
$k = require $konfigDatei;

$pflicht = ['basis', 'kid', 'secret', 'kennung', 'name', 'benutzer_id', 'benutzer_name'];
foreach ($pflicht as $f) {
    if (empty($k[$f])) {
        http_response_code(500);
        exit('konfig.php: Feld „' . htmlspecialchars($f) . '“ fehlt.');
    }
}
if (! extension_loaded('sodium') || ! extension_loaded('curl')) {
    http_response_code(500);
    exit('PHP braucht die Erweiterungen sodium und curl.');
}
if (! empty($k['erlaubte_ips']) && ! in_array($_SERVER['REMOTE_ADDR'] ?? '', (array) $k['erlaubte_ips'], true)) {
    http_response_code(403);
    exit('Zugriff nur von den eingetragenen Adressen.');
}

/** Signierter Aufruf der Verwaltungs-API (Vertrag 2.2): Ed25519 über METHODE\nPFAD\nZEIT\nNONCE\nSHA256(BODY) */
function skaldwerk(array $k, string $methode, string $pfad, ?array $body = null): array
{
    $roh   = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $zeit  = (string) time();
    $nonce = bin2hex(random_bytes(16));
    $kan   = strtoupper($methode) . "\n" . $pfad . "\n" . $zeit . "\n" . $nonce . "\n" . hash('sha256', $roh);
    $sig   = base64_encode(sodium_crypto_sign_detached($kan, hex2bin($k['secret'])));
    $c = curl_init(rtrim($k['basis'], '/') . $pfad);
    curl_setopt_array($c, [
        CURLOPT_CUSTOMREQUEST  => strtoupper($methode),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_POSTFIELDS     => $roh,
        CURLOPT_HTTPHEADER     => [
            'X-Skaldwerk-Kid: ' . $k['kid'], 'X-Skaldwerk-Zeit: ' . $zeit, 'X-Skaldwerk-Nonce: ' . $nonce,
            'X-Skaldwerk-Signatur: ' . $sig, 'Content-Type: application/json', 'Accept: application/json',
        ],
    ]);
    $antwort = curl_exec($c);
    $status  = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $fehler  = curl_error($c);
    curl_close($c);

    return [$status, is_string($antwort) ? (array) json_decode($antwort, true) : [], $fehler];
}

$meldung = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1) Webseite anlegen, falls es sie noch nicht gibt
    [$s] = skaldwerk($k, 'GET', '/api/v1/webseiten/' . rawurlencode($k['kennung']));
    if ($s === 404) {
        [$s2, $a2, $f2] = skaldwerk($k, 'POST', '/api/v1/webseiten', [
            'kennung' => $k['kennung'], 'name' => $k['name'], 'sprache' => $k['sprache'] ?? 'de',
            'startstand' => $k['startstand'] ?? 'coming-soon',
        ] + (isset($k['limit_monat_cent']) ? ['limit_monat_cent' => (int) $k['limit_monat_cent']] : []));
        if ($s2 !== 201) {
            $meldung = 'Webseite konnte nicht angelegt werden (HTTP ' . $s2 . '): ' . ($a2['fehler']['meldung'] ?? $f2 ?: 'unbekannt');
        }
    } elseif ($s !== 200) {
        $meldung = 'Skaldwerk nicht erreichbar oder Schlüssel abgelehnt (HTTP ' . $s . ').';
    }
    // 2) Sitzung anlegen und weiterleiten
    if ($meldung === null) {
        $eigeneUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
        $body = [
            'benutzer'  => ['id' => (string) $k['benutzer_id'], 'name' => (string) $k['benutzer_name']],
            'rechte'    => $k['rechte'] ?? ['bearbeiten', 'hochladen', 'ki', 'stand_einfrieren', 'vorschau_kunde', 'api_zugang'],
            'ki'        => ['modelle' => $k['ki_modelle'] ?? ['standard', 'gruendlich']],
            'dauer_min' => (int) ($k['dauer_min'] ?? 480),
            'rueckkehr_url' => $k['rueckkehr_url'] ?? (str_starts_with($eigeneUrl, 'https://') ? $eigeneUrl : null),
        ];
        if (isset($k['limit_monat_cent'])) {
            $body['limit_monat_cent'] = (int) $k['limit_monat_cent'];
        }
        if ($body['rueckkehr_url'] === null) {
            unset($body['rueckkehr_url']); // Vertrag: nur https
        }
        [$s3, $a3, $f3] = skaldwerk($k, 'POST', '/api/v1/webseiten/' . rawurlencode($k['kennung']) . '/sitzungen', $body);
        if ($s3 === 201 && ! empty($a3['anmelde_url']) && str_starts_with((string) $a3['anmelde_url'], 'https://')) {
            header('Cache-Control: no-store');
            header('Location: ' . $a3['anmelde_url'], true, 302);
            exit;
        }
        $meldung = 'Anmeldung fehlgeschlagen (HTTP ' . $s3 . '): ' . ($a3['fehler']['meldung'] ?? $f3 ?: 'unbekannt');
    }
}
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Skaldwerk MiniStart</title>
<style>
  :root{color-scheme:light dark}
  body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#F5F7FA;color:#344054}
  main{background:#fff;border:1px solid #E5E9EF;border-radius:12px;padding:32px 36px;max-width:420px;box-shadow:0 1px 2px rgba(16,35,63,.06),0 4px 14px rgba(16,35,63,.06);text-align:center}
  h1{margin:0 0 6px;font-size:22px;color:#10233F}
  p{margin:0 0 20px;color:#667085;font-size:14.5px}
  button{appearance:none;border:0;border-radius:8px;background:#0DBFAF;color:#fff;font:600 16px/1 system-ui,sans-serif;padding:14px 28px;cursor:pointer}
  button:hover{background:#09B0A0}
  .fehler{margin-top:16px;color:#B42318;font-size:14px}
  .klein{margin:18px 0 0;font-size:12.5px;color:#98A2B3}
  @media (prefers-color-scheme:dark){body{background:#101520;color:#DCE3ED}main{background:#1E2430;border-color:#293244}h1{color:#fff}p{color:#8492A6}}
</style>
</head>
<body>
<main>
  <h1><?= htmlspecialchars((string) $k['name']) ?></h1>
  <p>Skaldwerk-Webseite <code><?= htmlspecialchars((string) $k['kennung']) ?></code> · angemeldet als <?= htmlspecialchars((string) $k['benutzer_name']) ?></p>
  <form method="post"><button type="submit">Im Editor anmelden</button></form>
  <?php if ($meldung !== null): ?><p class="fehler"><?= htmlspecialchars($meldung) ?></p><?php endif; ?>
  <p class="klein">MiniStart · <a href="https://github.com/Skittel/skaldwerk" style="color:inherit">Skaldwerk</a></p>
</main>
</body>
</html>
