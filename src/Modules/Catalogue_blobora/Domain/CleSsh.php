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

    /**
     * Génère une paire Ed25519 dédiée, au format OpenSSH, sans phrase (catalogue-blobora.md §4.2) :
     * libsodium seulement, sans `ssh-keygen`. La clé publique est la ligne à ajouter dans
     * `~/.ssh/authorized_keys` du compte du serveur.
     *
     * @return array{privee: string, publique: string}
     */
    public static function generer(string $commentaire): array
    {
        $commentaire = (string) preg_replace('/[^A-Za-z0-9 ._@:-]/', '', $commentaire);
        $paire = sodium_crypto_sign_keypair();
        $publique = sodium_crypto_sign_publickey($paire);
        $secrete = sodium_crypto_sign_secretkey($paire);
        $chaine = static fn (string $octets): string => pack('N', \strlen($octets)).$octets;
        $blob = $chaine('ssh-ed25519').$chaine($publique);
        $controle = random_bytes(4);
        $privee = $controle.$controle.$chaine('ssh-ed25519').$chaine($publique).$chaine($secrete).$chaine($commentaire);
        for ($i = 1; 0 !== \strlen($privee) % 8; ++$i) {
            $privee .= \chr($i);
        }
        $brut = "openssh-key-v1\0".$chaine('none').$chaine('none').$chaine('').pack('N', 1).$chaine($blob).$chaine($privee);
        sodium_memzero($secrete);
        sodium_memzero($paire);

        return [
            'privee' => "-----BEGIN OPENSSH PRIVATE KEY-----\n".chunk_split(base64_encode($brut), 70, "\n")."-----END OPENSSH PRIVATE KEY-----\n",
            'publique' => 'ssh-ed25519 '.base64_encode($blob).('' === $commentaire ? '' : ' '.$commentaire),
        ];
    }

    /**
     * Clé publique (« type base64 ») d'une clé privée au format OpenSSH : elle y est écrite en clair,
     * même quand la clé est protégée par une phrase. Null pour un autre format.
     */
    public static function clePublique(string $privee): ?string
    {
        if (1 !== preg_match('/-----BEGIN OPENSSH PRIVATE KEY-----(.+)-----END OPENSSH PRIVATE KEY-----/s', $privee, $m)) {
            return null;
        }
        $brut = base64_decode((string) preg_replace('/\s+/', '', $m[1]), true);
        $entete = "openssh-key-v1\0";
        if (false === $brut || !str_starts_with($brut, $entete)) {
            return null;
        }
        $position = \strlen($entete);
        $lire = static function () use ($brut, &$position): ?string {
            $longueur = unpack('N', substr($brut, $position, 4));
            if (!\is_array($longueur)) {
                return null;
            }
            $valeur = substr($brut, $position + 4, (int) $longueur[1]);
            $position += 4 + (int) $longueur[1];

            return $valeur;
        };
        $lire();
        $lire();
        $lire();
        $position += 4;
        $blob = $lire();
        if (null === $blob || \strlen($blob) < 4) {
            return null;
        }
        $type = substr($blob, 4, (int) (unpack('N', substr($blob, 0, 4))[1] ?? 0));

        return \in_array($type, self::TYPES_HOTE, true) || 'ssh-ed25519' === $type ? $type.' '.base64_encode($blob) : null;
    }

    /** Empreinte SHA256 d'une clé publique d'hôte, au format de `ssh-keygen -lf` (« SHA256:… »). */
    public static function empreinte(string $cleHote): string
    {
        [, $base64] = explode(' ', $cleHote, 2) + [1 => ''];

        return 'SHA256:'.rtrim(base64_encode(hash('sha256', (string) base64_decode($base64, true), true)), '=');
    }
}
