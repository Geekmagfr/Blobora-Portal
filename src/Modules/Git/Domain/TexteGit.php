<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Domain;

/**
 * Assainit une donnée produite par Git (nom de branche, de fichier, message, auteur).
 *
 * Ces données viennent du dépôt et ne sont pas fiables : UTF-8 vérifié (octets
 * invalides remplacés), caractères de contrôle retirés, longueur bornée.
 * L'échappement HTML reste à la charge du rendu (Twig).
 */
final class TexteGit
{
    public const MAX_NOM = 255;
    public const MAX_CHEMIN = 1024;
    public const MAX_MESSAGE = 500;

    public static function nettoyer(string $texte, int $longueurMax): string
    {
        $texte = mb_scrub($texte, 'UTF-8');
        $texte = (string) preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\x{2028}\x{2029}]/u', '', $texte);

        return mb_substr($texte, 0, $longueurMax, 'UTF-8');
    }

    /** Empreinte de commit (SHA-1 ou SHA-256) en hexadécimal minuscule, sinon null. */
    public static function empreinte(string $texte): ?string
    {
        $texte = trim($texte);

        return 1 === preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/', $texte) ? $texte : null;
    }
}
