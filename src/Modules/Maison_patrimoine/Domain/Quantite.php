<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Volumes relevés, en millièmes d'unité entiers (kWh ou m³) : aucun calcul en virgule flottante.
 * Valorisation au centime avec un prix en cent-millièmes d'euro (PrixUnitaire).
 */
final class Quantite
{
    /**
     * « 12 », « 12,5 », « 1 234,567 », « 1234.5 » ; null si vide. Zéro permis.
     *
     * @throws \InvalidArgumentException illisible, négative ou trop grande
     */
    public static function lire(string $saisie): ?int
    {
        $t = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim($saisie));
        if ('' === $t) {
            return null;
        }
        if (1 !== preg_match('/^(\d{1,9})(?:[.,](\d{1,3}))?$/', $t, $m)) {
            throw new \InvalidArgumentException('quantite');
        }

        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '0', 3, '0');
    }

    public static function depuisBase(mixed $valeur): int
    {
        if (!\is_scalar($valeur) || 1 !== preg_match('/^(\d+)(?:\.(\d{1,3}))?$/', (string) $valeur, $m)) {
            return 0;
        }

        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '0', 3, '0');
    }

    public static function versBase(int $milliemes): string
    {
        return \sprintf('%d.%03d', intdiv($milliemes, 1000), $milliemes % 1000);
    }

    /** Saisie à réafficher (« 1234,5 »). */
    public static function saisie(int $milliemes): string
    {
        return rtrim(rtrim(str_replace('.', ',', self::versBase($milliemes)), '0'), ',');
    }

    /** Affichage avec trois décimales au plus, sans zéros inutiles (« 1 234,5 »). */
    public static function afficher(int $milliemes): string
    {
        $signe = $milliemes < 0 ? '−' : '';
        $absolu = abs($milliemes);
        $decimales = rtrim(\sprintf('%03d', $absolu % 1000), '0');

        return $signe.number_format(intdiv($absolu, 1000), 0, ',', "\u{202F}").('' === $decimales ? '' : ','.$decimales);
    }

    /** Centimes d'une quantité à un prix en cent-millièmes d'euro, arrondis au plus proche. */
    public static function valeur(int $milliemes, int $prix): int
    {
        // millièmes × cent-millièmes = 1e-8 € ; un centime vaut 1e6 de ces unités.
        $produit = $milliemes * $prix;
        $centimes = intdiv($produit, 1_000_000);
        $reste = $produit % 1_000_000;
        if (abs($reste) * 2 >= 1_000_000) {
            $centimes += $produit < 0 ? -1 : 1;
        }

        return $centimes;
    }
}
