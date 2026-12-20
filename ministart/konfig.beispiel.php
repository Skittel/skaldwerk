<?php
/**
 * Skaldwerk MiniStart – Konfiguration. Nach konfig.php kopieren und ausfüllen. konfig.php NIE in ein Repository
 * legen und nie aus dem Web lesbar machen (enthält den geheimen Schlüssel).
 *
 * Schlüsselpaar erzeugen (einmalig, z. B. auf einem beliebigen Rechner mit PHP und sodium):
 *   php -r '$kp = sodium_crypto_sign_keypair(); echo "public: ", bin2hex(sodium_crypto_sign_publickey($kp)), "\nsecret: ", bin2hex(sodium_crypto_sign_secretkey($kp)), "\n";'
 * Den öffentlichen Schlüssel beim Skaldwerk-Betreiber eintragen lassen (Verwaltung mit Kennung „kid“), den geheimen hier.
 */
return [
    // Skaldwerk-Instanz (API-Basis) und die Schlüsselkennung Ihrer Verwaltung
    'basis'  => 'https://api.eu01.skaldwerk.online',
    'kid'    => 'meine-verwaltung',
    'secret' => '0000…64 Bytes hex – geheimer Ed25519-Schlüssel, nur hier',

    // Die Webseite: Kennung [a-z][a-z0-9]{2,11} (wird Hostname <kennung>.skaldwerk.site), Anzeigename, Sprache
    'kennung' => 'meinprojekt',
    'name'    => 'Mein Projekt',
    'sprache' => 'de',
    'startstand' => 'coming-soon', // coming-soon | leer

    // Wer sich anmeldet (landet in jedem Protokolleintrag) und was die Person darf
    'benutzer_id'   => 'person-1',
    'benutzer_name' => 'Erika Muster',
    'rechte'        => ['bearbeiten', 'hochladen', 'ki', 'stand_einfrieren', 'vorschau_kunde', 'api_zugang'],
    'ki_modelle'    => ['standard', 'gruendlich'],
    'dauer_min'     => 480,

    // Optional: Monatslimit der Webseite in Cent (netto, VK) – weglassen = unbegrenzt
    // 'limit_monat_cent' => 2000,

    // Optional: wohin „Abmelden“ führt (nur https); Standard ist diese MiniStart-Seite, sofern sie per https läuft
    // 'rueckkehr_url' => 'https://intranet.example/skaldwerk',

    // Optional: Aufruf nur von diesen Adressen (zusätzlich zum Schutz durch den Webserver)
    // 'erlaubte_ips' => ['203.0.113.5'],
];
