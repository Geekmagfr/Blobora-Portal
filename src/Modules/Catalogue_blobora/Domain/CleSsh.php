<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Domain;

/**
 * Lecture des clés SSH, sans dépendance (catalogue-blobora.md §4.2) : une clé privée protégée par une
 * phrase se garde (elle ne sert à rien seule) ; une clé sans phrase est un secret utilisable seul, qui
 * n'est gardé que si l'administrateur l'a demandé. La clé publique de l'hôte est vérifiée à chaque
 * connexion : son empreinte se compare à celle que donne `ssh-keygen -lf`.
 */
final class CleSsh
{
    private const TYPES_HOTE = ['ssh-ed25519', 'ecdsa-sha2-nistp256', 'ecdsa-sha2-nistp384', 'ecdsa-sha2-nistp521', 'rsa-sha2-512', 'rsa-sha2-256', 'ssh-rsa'];

    /** Vrai pour une clé privée SSH reconnaissable (format OpenSSH ou PEM). */
    public static function clePriveeValide(string $contenu): bool
    {
        return 1 === preg_match('/^-----BEGIN (OPENSSH|RSA|EC) PRIVATE KEY-----\n[A-Za-z0-9+\/=\n:,\- ]+\n-----END \1 PRIVATE KEY-----\n$/', str_replace("\r\n", "\n", trim($contenu))."\n");
    }

    /** Vrai si la clé privée est protégée par une phrase. */
    public static function protegee(string $contenu): bool
    {
        if (str_contains($contenu, 'ENCRYPTED')) {
            return true;
        }
        if (1 !== preg_match('/-----BEGIN OPENSSH PRIVATE KEY-----(.+)-----END OPENSSH PRIVATE KEY-----/s', $contenu, $m)) {
            return false;
        }
        $brut = base64_decode((string) preg_replace('/\s+/', '', $m[1]), true);
        $entete = "openssh-key-v1\0";
        if (false === $brut || !str_starts_with($brut, $entete) || \strlen($brut) < \strlen($entete) + 4) {
            return false;
        }
        $longueur = unpack('N', substr($brut, \strlen($entete), 4));
        $chiffrement = substr($brut, \strlen($entete) + 4, \is_array($longueur) ? (int) $longueur[1] : 0);

        return 'none' !== $chiffrement;
    }

    /**
     * Clé publique de l'hôte, sur une ligne : « type base64 » (sortie de `ssh-keyscan -t ed25519 hôte`,
     * sans le nom de l'hôte). Renvoie la ligne normalisée, ou null si elle n'est pas lisible.
     */
    public static function cleHote(string $saisie): ?string
    {
        foreach (preg_split('/\R/', trim($saisie)) ?: [] as $ligne) {
            $morceaux = preg_split('/\s+/', trim($ligne)) ?: [];
            // Une ligne de ssh-keyscan commence par le nom de l'hôte : on le retire.
            if (isset($morceaux[1]) && !\in_array($morceaux[0], self::TYPES_HOTE, true) && \in_array($morceaux[1], self::TYPES_HOTE, true)) {
                array_shift($morceaux);
            }
            if (\count($morceaux) >= 2 && \in_array($morceaux[0], self::TYPES_HOTE, true) && false !== base64_decode($morceaux[1], true)) {
                return $morceaux[0].' '.$morceaux[1];
            }
        }

        return null;
    }

    /** Empreinte SHA256 d'une clé publique d'hôte, au format de `ssh-keygen -lf` (« SHA256:… »). */
    public static function empreinte(string $cleHote): string
    {
        [, $base64] = explode(' ', $cleHote, 2) + [1 => ''];

        return 'SHA256:'.rtrim(base64_encode(hash('sha256', (string) base64_decode($base64, true), true)), '=');
    }
}
