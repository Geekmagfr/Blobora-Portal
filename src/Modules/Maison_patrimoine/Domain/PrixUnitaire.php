<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Prix au kWh ou au m³ et parts de taxe, en cent-millièmes d'euro entiers (0,2516 € =
 * 25 160) : un tarif d'énergie s'écrit avec plus de deux décimales, toujours sans virgule
 * flottante (SPECIFICATION §3, §8).
 */
final class PrixUnitaire
{
    public const DECIMALES = 5;

    /** Plus grande valeur acceptée (DECIMAL(10,5)). */
    public const MAXIMUM = 9_999_999_999;

    /**
     * Lit « 0,2516 », « 0.25160 », « 4 » ; null si vide.
     *
     * @throws \InvalidArgumentException saisie invalide, nulle ou négative
     */
    public static function lire(string $saisie): ?int
    {
        $texte = str_replace(["\u{00A0}", "\u{202F}", ' ', '€'], '', trim($saisie));
        if ('' === $texte) {
            return null;
        }
        if (1 !== preg_match('/^(\d{1,5})(?:[.,](\d{1,5}))?$/', $texte, $m)) {
            throw new \InvalidArgumentException('prix');
        }
        $valeur = (int) $m[1] * 100_000 + (int) str_pad($m[2] ?? '0', self::DECIMALES, '0');
        if ($valeur < 1 || $valeur > self::MAXIMUM) {
            throw new \InvalidArgumentException('prix');
        }

        return $valeur;
    }

    /** Depuis une colonne DECIMAL(10,5) lue comme un texte. */
    public static function depuisBase(mixed $valeur): ?int
    {
        if (!\is_scalar($valeur) || 1 !== preg_match('/^(\d+)(?:\.(\d{1,5}))?$/', (string) $valeur, $m)) {
            return null;
        }

        return (int) $m[1] * 100_000 + (int) str_pad($m[2] ?? '0', self::DECIMALES, '0');
    }

    public static function versBase(?int $valeur): ?string
    {
        return null === $valeur ? null : \sprintf('%d.%05d', intdiv($valeur, 100_000), $valeur % 100_000);
    }

    /** « 0,2516 » : au moins deux décimales, sans zéro inutile au-delà. */
    public static function saisie(?int $valeur): string
    {
        if (null === $valeur) {
            return '';
        }
        $decimales = rtrim(\sprintf('%05d', $valeur % 100_000), '0');

        return intdiv($valeur, 100_000).','.str_pad($decimales, 2, '0');
    }

    /** « 0,2516 € ». */
    public static function afficher(?int $valeur): string
    {
        return null === $valeur ? '' : self::saisie($valeur)."\u{00A0}€";
    }
}
