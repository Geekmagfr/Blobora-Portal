<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Securite\Chiffreur;

/**
 * Clé RSA de signature des jetons (table `oidc_cles`). Créée à la première
 * utilisation ; la clé privée n'est conservée que chiffrée (Chiffreur).
 */
final class ClesSignature
{
    private const USAGE = 'oidc.cle_privee';

    /** @var array{kid: string, privee: string, publique: string}|null */
    private ?array $active = null;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly Chiffreur $chiffreur,
    ) {
    }

    /** @return array{kid: string, privee: string, publique: string} */
    public function active(): array
    {
        if (null !== $this->active) {
            return $this->active;
        }
        $ligne = $this->connexion->pdo()->query('SELECT kid, cle_publique, cle_privee FROM oidc_cles WHERE retiree_le IS NULL ORDER BY cree_le DESC LIMIT 1')->fetch();
        if (!\is_array($ligne)) {
            $ligne = $this->generer();
        }

        return $this->active = [
            'kid' => (string) $ligne['kid'],
            'privee' => $this->chiffreur->dechiffrer((string) $ligne['cle_privee'], self::USAGE),
            'publique' => (string) $ligne['cle_publique'],
        ];
    }

    /**
     * Clés publiques à publier (JWKS) : l'active et celles retirées depuis moins de 24 h.
     *
     * @return list<array<string, string>>
     */
    public function jwks(): array
    {
        $this->active();
        $cles = [];
        foreach ($this->connexion->pdo()->query('SELECT kid, cle_publique FROM oidc_cles WHERE retiree_le IS NULL OR retiree_le > UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY cree_le DESC')->fetchAll() as $ligne) {
            $details = openssl_pkey_get_details(openssl_pkey_get_public((string) $ligne['cle_publique']) ?: throw new \RuntimeException('Clé publique illisible.'));
            if (!\is_array($details) || !isset($details['rsa']['n'], $details['rsa']['e'])) {
                continue;
            }
            $cles[] = [
                'kty' => 'RSA',
                'use' => 'sig',
                'alg' => 'RS256',
                'kid' => (string) $ligne['kid'],
                'n' => self::base64url((string) $details['rsa']['n']),
                'e' => self::base64url((string) $details['rsa']['e']),
            ];
        }

        return $cles;
    }

    /** @return array{kid: string, cle_publique: string, cle_privee: string} */
    private function generer(): array
    {
        $cle = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        if (false === $cle || !openssl_pkey_export($cle, $privee)) {
            throw new \RuntimeException('Impossible de générer la clé de signature (extension openssl).');
        }
        $details = openssl_pkey_get_details($cle);
        if (!\is_array($details) || !\is_string($details['key'] ?? null)) {
            throw new \RuntimeException('Impossible de lire la clé de signature générée.');
        }
        $ligne = ['kid' => bin2hex(random_bytes(8)), 'cle_publique' => $details['key'], 'cle_privee' => $this->chiffreur->chiffrer((string) $privee, self::USAGE)];
        $this->connexion->pdo()->prepare('INSERT INTO oidc_cles (kid, cle_publique, cle_privee, cree_le) VALUES (:kid, :cle_publique, :cle_privee, UTC_TIMESTAMP())')->execute($ligne);

        return $ligne;
    }

    private static function base64url(string $octets): string
    {
        return rtrim(strtr(base64_encode($octets), '+/', '-_'), '=');
    }
}
