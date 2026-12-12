<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Montants en euros, manipulés en centimes (entiers) pour que les calculs soient exacts
 * au centime (SPECIFICATION §4.2.2, §4.6.2). Positifs ou nuls, deux décimales au plus.
 */
final class Montant
{
    /** Plus grand montant accepté (DECIMAL(10,2)). */
    public const MAXIMUM = 9_999_999_99;

    /**
     * Lit une saisie (« 12 », « 12,5 », « 1 234,56 », « 12.50 ») ; null si vide.
     *
     * @throws \InvalidArgumentException saisie invalide
     */
    public static function lire(string $saisie): ?int
    {
        $texte = str_replace(["\u{00A0}", "\u{202F}", ' ', '€'], '', trim($saisie));
        if ('' === $texte) {
            return null;
        }
        if (1 !== preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', $texte, $m)) {
            throw new \InvalidArgumentException('montant');
        }
        $centimes = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
        if ($centimes > self::MAXIMUM) {
            throw new \InvalidArgumentException('montant');
        }

        return $centimes;
    }

    /** Centimes depuis la colonne DECIMAL (« 12.50 »). */
    public static function depuisBase(mixed $valeur): ?int
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }

        return (int) round((float) $valeur * 100);
    }

    /** Valeur à enregistrer dans une colonne DECIMAL(10,2). */
    public static function versBase(?int $centimes): ?string
    {
        return null === $centimes ? null : \sprintf('%d.%02d', intdiv($centimes, 100), $centimes % 100);
    }

    /** Saisie à réafficher dans un formulaire (« 12,50 »). */
    public static function saisie(?int $centimes): string
    {
        return null === $centimes ? '' : \sprintf('%d,%02d', intdiv(abs($centimes), 100), abs($centimes) % 100);
    }

    /** Affichage (« 1 234,50 € », « −12,00 € »). */
    public static function afficher(?int $centimes): string
    {
        if (null === $centimes) {
            return '';
        }
        $signe = $centimes < 0 ? '−' : '';
        $absolu = abs($centimes);

        return $signe.number_format(intdiv($absolu, 100), 0, ',', "\u{202F}").','.\sprintf('%02d', $absolu % 100)."\u{00A0}€";
    }
}
