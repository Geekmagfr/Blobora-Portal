<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/**
 * Semaine A ou B d'une date (SPECIFICATION §4.2) : calculée à partir du lundi de la
 * semaine de référence A, jamais saisie. Les semaines alternent sans interruption.
 */
final class SemaineAlternee
{
    public static function lundi(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $jour = $date->setTime(0, 0);

        return $jour->modify('-'.((int) $jour->format('N') - 1).' days');
    }

    public static function lettre(\DateTimeImmutable $referenceA, \DateTimeImmutable $date): Semaine
    {
        $ecart = (int) self::lundi($referenceA)->diff(self::lundi($date))->format('%r%a');
        $semaines = intdiv(abs($ecart), 7);

        return 0 === $semaines % 2 ? Semaine::A : Semaine::B;
    }
}
