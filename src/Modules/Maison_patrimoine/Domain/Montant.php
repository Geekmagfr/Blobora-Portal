<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Montants en euros TTC, manipulés en centimes entiers : aucun calcul en virgule
 * flottante (SPECIFICATION §3). Un montant saisi est strictement positif.
 */
final class Montant
{
    /** Plus grand montant accepté (DECIMAL(10,2)). */
    public const MAXIMUM = 9_999_999_999;

    /**
     * Lit une saisie (« 12 », « 12,5 », « 1 234,56 », « 12.50 ») ; null si vide.
     *
     * @throws \InvalidArgumentException saisie invalide, nulle ou négative
     */
    public static function lire(string $saisie): ?int
    {
        $texte = str_replace(["\u{00A0}", "\u{202F}", ' ', '€'], '', trim($saisie));
        if ('' === $texte) {
            return null;
        }
        if (1 !== preg_match('/^(\d{1,12})(?:[.,](\d{1,2}))?$/', $texte, $m)) {
            throw new \InvalidArgumentException('montant');
        }
        $centimes = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
        if ($centimes < 1 || $centimes > self::MAXIMUM) {
            throw new \InvalidArgumentException('montant');
        }

        return $centimes;
    }

    /** Centimes depuis une colonne DECIMAL(10,2) (« 12.50 »), lue comme un texte. */
    public static function depuisBase(mixed $valeur): ?int
    {
        if (!\is_scalar($valeur) || 1 !== preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', (string) $valeur, $m)) {
            return null;
        }
        $centimes = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return '-' === $m[1] ? -$centimes : $centimes;
    }

    /** Valeur décimale avec un point (« -12.50 »), pour la base et l'export CSV. */
    public static function versBase(?int $centimes): ?string
    {
        return null === $centimes ? null : \sprintf('%s%d.%02d', $centimes < 0 ? '-' : '', intdiv(abs($centimes), 100), abs($centimes) % 100);
    }

    /** Saisie à réafficher dans un formulaire (« 12,50 »). */
    public static function saisie(?int $centimes): string
    {
        return null === $centimes ? '' : str_replace('.', ',', (string) self::versBase($centimes));
    }

    /** Affichage (« 1 234,50 € », « −12,00 € »). */
    public static function afficher(?int $centimes): string
    {
        if (null === $centimes) {
            return '';
        }
        $absolu = abs($centimes);

        return ($centimes < 0 ? '−' : '').number_format(intdiv($absolu, 100), 0, ',', "\u{202F}").','.\sprintf('%02d', $absolu % 100)."\u{00A0}€";
    }

    /** Dixièmes de pour cent de $part dans $total, arrondis au plus proche (−200 sur 12 000 → −17, soit −1,7 %). */
    public static function dixiemesDePourCent(int $part, int $total): int
    {
        if ($total <= 0) {
            throw new \InvalidArgumentException('total');
        }
        $dixiemes = intdiv(2 * abs($part) * 1000 + $total, 2 * $total);

        return $part < 0 ? -$dixiemes : $dixiemes;
    }

    /** « −1,7 % ». */
    public static function pourcentage(int $dixiemes): string
    {
        return ($dixiemes < 0 ? '−' : '').intdiv(abs($dixiemes), 10).','.(abs($dixiemes) % 10)."\u{00A0}%";
    }
}
