<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Catalogue;

/**
 * Signature Ed25519 du catalogue des versions (ADR 0037), avec l'extension native
 * `sodium` (aucune dépendance ajoutée).
 *
 * - La **clé privée** reste sur le poste du mainteneur, dans un fichier JSON chiffré par
 *   une phrase secrète (Argon2id + secretbox). Elle n'est jamais sur le serveur ni dans GitHub.
 * - La **clé publique** (32 octets, base64) est livrée dans `src/Core/noyau.json`.
 * - La **signature** est détachée : `catalogue.json.sig` contient la signature base64 des
 *   octets exacts de `catalogue.json`.
 *
 * Utilisée par `bin/catalogue` (poste du mainteneur) et, en phase 44, par la vérification
 * quotidienne des portails installés.
 */
final class SignatureCatalogue
{
    public const FORMAT_CLE = 1;

    /**
     * Crée une paire de clés et chiffre la clé privée avec la phrase secrète.
     *
     * @return array{cle_publique: string, fichier: string} clé publique base64 et contenu du fichier de clé privée
     */
    public static function generer(string $phrase): array
    {
        self::exigerSodium();
        self::exigerPhrase($phrase);
        $paire = sodium_crypto_sign_keypair();
        $publique = sodium_crypto_sign_publickey($paire);
        $secrete = sodium_crypto_sign_secretkey($paire);

        $sel = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cle = self::deriver($phrase, $sel);
        $chiffree = sodium_crypto_secretbox($secrete, $nonce, $cle);
        sodium_memzero($secrete);
        sodium_memzero($cle);
        sodium_memzero($paire);

        $fichier = json_encode([
            'format' => self::FORMAT_CLE,
            'algorithme' => 'ed25519',
            'usage' => 'Signature du catalogue des versions de portail-asso. Clé privée chiffrée : ne jamais publier ce fichier.',
            'cle_publique' => base64_encode($publique),
            'sel' => base64_encode($sel),
            'nonce' => base64_encode($nonce),
            'cle_privee_chiffree' => base64_encode($chiffree),
            'cree_le' => gmdate('Y-m-d\TH:i:s\Z'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";

        return ['cle_publique' => base64_encode($publique), 'fichier' => $fichier];
    }

    /**
     * Signe le contenu exact d'un fichier.
     *
     * @return string signature base64
     *
     * @throws \RuntimeException phrase incorrecte ou fichier de clé invalide
     */
    public static function signer(string $contenu, string $fichierCle, string $phrase): string
    {
        self::exigerSodium();
        $donnees = self::lireFichierCle($fichierCle);
        $cle = self::deriver($phrase, self::base64($donnees['sel'], 'sel'));
        $secrete = sodium_crypto_secretbox_open(self::base64($donnees['cle_privee_chiffree'], 'cle_privee_chiffree'), self::base64($donnees['nonce'], 'nonce'), $cle);
        sodium_memzero($cle);
        if (false === $secrete) {
            throw new \RuntimeException('Phrase secrète incorrecte (ou fichier de clé abîmé).');
        }
        $signature = sodium_crypto_sign_detached($contenu, $secrete);
        sodium_memzero($secrete);

        return base64_encode($signature);
    }

    /** Vrai si la signature base64 correspond au contenu et à la clé publique base64. */
    public static function verifier(string $contenu, string $signature, string $clePublique): bool
    {
        self::exigerSodium();
        $signature = base64_decode(trim($signature), true);
        $cle = base64_decode(trim($clePublique), true);
        if (false === $signature || false === $cle || SODIUM_CRYPTO_SIGN_BYTES !== \strlen($signature) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== \strlen($cle)) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($signature, $contenu, $cle);
    }

    /** Empreinte lisible d'une clé publique, pour la comparer à voix haute : « 7F3A 21C0 … ». */
    public static function empreinte(string $clePublique): string
    {
        $octets = base64_decode(trim($clePublique), true);
        $hex = strtoupper(substr(hash('sha256', false === $octets ? $clePublique : $octets), 0, 32));

        return implode(' ', str_split($hex, 4));
    }

    /** Clé publique lue dans un fichier de clé privée (sans phrase secrète). */
    public static function clePubliqueDuFichier(string $fichierCle): string
    {
        return self::lireFichierCle($fichierCle)['cle_publique'];
    }

    /** @return array{cle_publique: string, sel: string, nonce: string, cle_privee_chiffree: string} */
    private static function lireFichierCle(string $contenu): array
    {
        try {
            $donnees = json_decode($contenu, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Fichier de clé illisible (JSON invalide).');
        }
        if (!\is_array($donnees) || self::FORMAT_CLE !== ($donnees['format'] ?? null) || 'ed25519' !== ($donnees['algorithme'] ?? null)) {
            throw new \RuntimeException('Fichier de clé d\'un format inconnu.');
        }
        foreach (['cle_publique', 'sel', 'nonce', 'cle_privee_chiffree'] as $champ) {
            if (!\is_string($donnees[$champ] ?? null)) {
                throw new \RuntimeException(sprintf('Fichier de clé incomplet (%s).', $champ));
            }
        }

        /* @var array{cle_publique: string, sel: string, nonce: string, cle_privee_chiffree: string} $donnees */
        return $donnees;
    }

    private static function deriver(string $phrase, string $sel): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            $phrase,
            $sel,
            SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE,
            SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }

    private static function base64(string $valeur, string $champ): string
    {
        $octets = base64_decode($valeur, true);
        if (false === $octets) {
            throw new \RuntimeException(sprintf('Fichier de clé abîmé (%s).', $champ));
        }

        return $octets;
    }

    private static function exigerPhrase(string $phrase): void
    {
        if (mb_strlen($phrase) < 12) {
            throw new \InvalidArgumentException('Phrase secrète trop courte : 12 caractères au minimum (une phrase de plusieurs mots est idéale).');
        }
    }

    private static function exigerSodium(): void
    {
        if (!\function_exists('sodium_crypto_sign_keypair')) {
            throw new \RuntimeException('Extension PHP sodium absente : installez-la (paquet php-sodium, ou incluse depuis PHP 7.2).');
        }
    }
}
