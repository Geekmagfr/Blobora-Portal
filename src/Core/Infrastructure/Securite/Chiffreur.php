<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Securite;

use Blobora\Core\Kernel\Config;

/**
 * Chiffrement symétrique des secrets conservés en base (clé privée de signature
 * des jetons, secrets de robots…) : AES-256-GCM, avec une clé dérivée de
 * `app.cle` (var/config.php) et d'un usage. Une sauvegarde de la base seule ne
 * permet donc pas de lire ces secrets (SECURITY.md §8).
 *
 * Format : base64( nonce 12 o || étiquette 16 o || chiffré ), préfixé de « v1: ».
 */
final class Chiffreur
{
    private const ALGORITHME = 'aes-256-gcm';

    private const PREFIXE = 'v1:';

    public function __construct(private readonly Config $config)
    {
    }

    /** Clé brute de 32 octets propre à un usage ("oidc.cle_privee"…), dérivée de app.cle. */
    public function cle(string $usage): string
    {
        $maitre = $this->config->chaine('app.cle');
        if (\strlen($maitre) < 32) {
            throw new \RuntimeException('La clé d\'application (app.cle) est absente ou trop courte : impossible de chiffrer.');
        }

        // Étiquette de dérivation figée : la changer rendrait illisibles les secrets déjà chiffrés
        // (elle date du nom « portail-asso », avant Blobora, ADR 0039).
        return hash_hmac('sha256', 'portail-asso/'.$usage, $maitre, true);
    }

    public function chiffrer(string $clair, string $usage): string
    {
        $nonce = random_bytes(12);
        $etiquette = '';
        $chiffre = openssl_encrypt($clair, self::ALGORITHME, $this->cle($usage), OPENSSL_RAW_DATA, $nonce, $etiquette, $usage, 16);
        if (false === $chiffre) {
            throw new \RuntimeException('Échec du chiffrement.');
        }

        return self::PREFIXE.base64_encode($nonce.$etiquette.$chiffre);
    }

    public function dechiffrer(string $chiffre, string $usage): string
    {
        if (!str_starts_with($chiffre, self::PREFIXE)) {
            throw new \RuntimeException('Secret chiffré illisible (format inconnu).');
        }
        $brut = base64_decode(substr($chiffre, \strlen(self::PREFIXE)), true);
        if (false === $brut || \strlen($brut) < 29) {
            throw new \RuntimeException('Secret chiffré illisible.');
        }
        $clair = openssl_decrypt(substr($brut, 28), self::ALGORITHME, $this->cle($usage), OPENSSL_RAW_DATA, substr($brut, 0, 12), substr($brut, 12, 16), $usage);
        if (false === $clair) {
            // Clé d'application changée, ou donnée altérée : on ne devine rien.
            throw new \RuntimeException('Secret chiffré illisible : la clé d\'application a peut-être changé.');
        }

        return $clair;
    }
}
