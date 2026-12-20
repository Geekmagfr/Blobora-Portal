<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/**
 * Adresse d'un lien scolaire (SPECIFICATION §6) : `https://` seulement, avec un hôte,
 * sans identifiant ni mot de passe dans l'adresse. Tout autre schéma est refusé.
 */
final class AdresseLien
{
    public const LONGUEUR_MAX = 500;

    /** Adresse nettoyée, ou null si elle est refusée. */
    public static function valider(string $texte): ?string
    {
        $adresse = trim($texte);
        if ('' === $adresse || mb_strlen($adresse) > self::LONGUEUR_MAX || 1 === preg_match('/\s/u', $adresse)) {
            return null;
        }
        $parties = parse_url($adresse);
        if (!\is_array($parties) || 'https' !== strtolower($parties['scheme'] ?? '') || '' === ($parties['host'] ?? '')
            || isset($parties['user']) || isset($parties['pass']) || false === filter_var($adresse, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $adresse;
    }
}
