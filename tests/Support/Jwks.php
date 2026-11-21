<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Support;

/** Reconstruit une clé publique PEM depuis une clé JWKS (n, e), comme le ferait une application cliente. */
final class Jwks
{
    /** @param array<string, string> $jwk */
    public static function pem(array $jwk): string
    {
        $n = self::entier(self::base64url($jwk['n']));
        $e = self::entier(self::base64url($jwk['e']));
        $rsa = self::sequence($n.$e);
        $algorithme = self::sequence("\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00");
        $cle = self::sequence($algorithme.self::element("\x03", "\x00".$rsa));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($cle), 64, "\n").'-----END PUBLIC KEY-----'."\n";
    }

    public static function base64url(string $texte): string
    {
        return (string) base64_decode(strtr($texte, '-_', '+/').str_repeat('=', (4 - \strlen($texte) % 4) % 4), true);
    }

    private static function entier(string $octets): string
    {
        if (\ord($octets[0]) > 0x7F) {
            $octets = "\x00".$octets;
        }

        return self::element("\x02", $octets);
    }

    private static function sequence(string $contenu): string
    {
        return self::element("\x30", $contenu);
    }

    private static function element(string $type, string $contenu): string
    {
        $longueur = \strlen($contenu);
        if ($longueur < 0x80) {
            return $type.\chr($longueur).$contenu;
        }
        $octets = ltrim(pack('N', $longueur), "\x00");

        return $type.\chr(0x80 | \strlen($octets)).$octets.$contenu;
    }
}
