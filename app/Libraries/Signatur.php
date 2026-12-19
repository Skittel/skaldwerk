<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Ed25519-Signatur der Verwaltungs-API (Vertrag 2.2).
 *
 * Kanonische Zeichenkette, Zeilen mit \n getrennt, ohne abschließenden Umbruch:
 *   METHODE \n PFAD+QUERY \n ZEIT \n NONCE \n sha256hex(BODY)
 */
final class Signatur
{
    public static function kanonisch(string $methode, string $pfadMitQuery, string $zeit, string $nonce, string $body): string
    {
        return strtoupper($methode) . "\n" . $pfadMitQuery . "\n" . $zeit . "\n" . $nonce . "\n" . hash('sha256', $body);
    }

    /** @param string $publicKeyHex 64 Hex-Zeichen (32 Byte) */
    public static function pruefen(string $kanonisch, string $signaturBase64, string $publicKeyHex): bool
    {
        $sig = base64_decode($signaturBase64, true);
        $pk  = @hex2bin($publicKeyHex);
        if ($sig === false || $pk === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($sig, $kanonisch, $pk);
    }

    /** Gegenstück für Tests und Referenz-Clients: signiert mit dem geheimen Schlüssel (64 Byte, hex). */
    public static function signieren(string $kanonisch, string $secretKeyHex): string
    {
        return base64_encode(sodium_crypto_sign_detached($kanonisch, hex2bin($secretKeyHex)));
    }

    /** @return array{public: string, secret: string} hex */
    public static function schluesselpaar(): array
    {
        $kp = sodium_crypto_sign_keypair();

        return [
            'public' => bin2hex(sodium_crypto_sign_publickey($kp)),
            'secret' => bin2hex(sodium_crypto_sign_secretkey($kp)),
        ];
    }
}
