<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Dates saisies, au format AAAA-MM-JJ du champ `date` du navigateur. */
final class Dates
{
    /**
     * Date valide, ou null si la saisie est vide.
     *
     * @throws \InvalidArgumentException date impossible, ou hors de 1900 à 2199
     */
    public static function lire(string $saisie): ?string
    {
        if ('' === $saisie) {
            return null;
        }
        if (1 !== preg_match('/^(19\d{2}|2[01]\d{2})-(\d{2})-(\d{2})$/', $saisie, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \InvalidArgumentException('date');
        }

        return $saisie;
    }

    /** Vrai si la fin précède le début, quand les deux sont connus. */
    public static function inversees(?string $debut, ?string $fin): bool
    {
        return null !== $debut && null !== $fin && $fin < $debut;
    }
}
