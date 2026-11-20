<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/**
 * Règles de saisie des référentiels du Stock (sans accès aux données) :
 * chaque méthode renvoie la valeur normalisée ou lève ReferentielInvalide
 * avec la clé de traduction de l'erreur.
 */
final class ReglesReferentiels
{
    public const LIBELLE_MAX = 100;

    public const ADRESSE_MAX = 500;

    public static function libelle(mixed $saisie): string
    {
        $libelle = self::texte($saisie);
        if ('' === $libelle || mb_strlen($libelle) > self::LIBELLE_MAX) {
            throw new ReferentielInvalide('stock.referentiels.erreurs.libelle');
        }

        return $libelle;
    }

    /** Préfixe de code : 2 à 10 lettres majuscules ou chiffres, commençant par une lettre (VELO, ACC, TROT). */
    public static function prefixe(mixed $saisie): string
    {
        $prefixe = strtoupper(self::texte($saisie));
        if (1 !== preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $prefixe)) {
            throw new ReferentielInvalide('stock.referentiels.erreurs.prefixe');
        }

        return $prefixe;
    }

    public static function texteLibre(mixed $saisie, int $maximum = self::ADRESSE_MAX): ?string
    {
        $texte = \is_string($saisie) ? trim(str_replace("\r\n", "\n", $saisie)) : '';
        if (mb_strlen($texte) > $maximum) {
            throw new ReferentielInvalide('stock.referentiels.erreurs.trop_long');
        }

        return '' === $texte ? null : $texte;
    }

    private static function texte(mixed $saisie): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', \is_string($saisie) ? $saisie : ''));
    }
}
