<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Proportions de deux photos comparées (SPECIFICATION §4.5.2). */
final class Cadrage
{
    /** Vrai si les proportions (largeur / hauteur) diffèrent de plus de 10 % ; faux si une taille est inconnue. */
    public static function differe(?int $largeurA, ?int $hauteurA, ?int $largeurB, ?int $hauteurB): bool
    {
        if (null === $largeurA || null === $hauteurA || null === $largeurB || null === $hauteurB || min($largeurA, $hauteurA, $largeurB, $hauteurB) < 1) {
            return false;
        }
        $a = $largeurA * $hauteurB;
        $b = $largeurB * $hauteurA;

        return 10 * max($a, $b) > 11 * min($a, $b);
    }
}
