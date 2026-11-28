<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Montants en centimes entiers (ADR 0030) : lecture d'une saisie « 12,50 » et affichage. */
final class Montant
{
    /** 100 000 € : au-delà, c'est sûrement une faute de frappe. */
    public const MAX_CENTIMES = 10_000_000;

    /** « 12,5 », « 12.50 », « 1 200 € » → centimes ; null si illisible, nul ou trop grand. */
    public static function lire(mixed $saisie): ?int
    {
        if (!\is_string($saisie) && !\is_int($saisie)) {
            return null;
        }
        $texte = str_replace([' ', "\u{00A0}", "\u{202F}", '€'], '', trim((string) $saisie));
        $texte = str_replace(',', '.', $texte);
        if (1 !== preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/', $texte, $m)) {
            return null;
        }
        $centimes = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
        if ($centimes <= 0 || $centimes > self::MAX_CENTIMES) {
            return null;
        }

        return $centimes;
    }

    /** Prix du Stock (« 12.50 ») → centimes, 0 si vide. */
    public static function depuisDecimal(?string $decimal): int
    {
        if (null === $decimal || 1 !== preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $decimal, $m)) {
            return 0;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** 1250 → « 12,50 € » (espace fine insécable avant l'euro). */
    public static function afficher(int $centimes): string
    {
        return number_format($centimes / 100, 2, ',', "\u{202F}")."\u{00A0}€";
    }

    /** 1250 → « 12,50 » : valeur d'un champ de formulaire. */
    public static function saisie(int $centimes): string
    {
        return number_format($centimes / 100, 2, ',', '');
    }

    /** 1250 → « 12.50 » : export comptable. */
    public static function decimal(int $centimes): string
    {
        return number_format($centimes / 100, 2, '.', '');
    }
}
