<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Couleurs des coffres : la palette contrastée du Vestiaire des enfants (chaque teinte
 * offre un contraste d'au moins 4,5:1 avec du texte blanc, RGAA). Libellés :
 * coffre_jouets.palette.<code sans #>.
 */
final class Palette
{
    public const COULEURS = ['#2f6f5e', '#1d4b7a', '#0e7490', '#6d28d9', '#be185d', '#b42318', '#9a4d00', '#7c6400', '#5b4636', '#4b5563'];

    public static function valide(string $couleur): bool
    {
        return \in_array(strtolower($couleur), self::COULEURS, true);
    }

    /**
     * Première couleur pas encore utilisée (sinon la première).
     *
     * @param list<string> $utilisees
     */
    public static function suggerer(array $utilisees): string
    {
        foreach (self::COULEURS as $c) {
            if (!\in_array($c, $utilisees, true)) {
                return $c;
            }
        }

        return self::COULEURS[0];
    }

    /** Rapport de contraste avec le blanc (contrôlé par les tests). */
    public static function contrasteAvecBlanc(string $hex): float
    {
        $rgb = array_map(static fn (string $h): float => hexdec($h) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = array_map(static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);
        $l = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];

        return 1.05 / ($l + 0.05);
    }
}
