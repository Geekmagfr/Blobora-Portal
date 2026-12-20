<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/**
 * Rappel de la veille (SPECIFICATION §4.5) : dû à partir de l'heure réglée, le jour
 * calendaire qui précède ; un rappel non parti avant minuit est abandonné.
 */
final class RappelVeille
{
    public const HEURE_DEFAUT = '18:00';

    public static function estDu(\DateTimeImmutable $maintenant, string $heure): bool
    {
        return (int) $maintenant->format('G') * 60 + (int) $maintenant->format('i') >= Horaire::minutes($heure);
    }

    /** Date que le rappel annonce : le lendemain. */
    public static function jourAnnonce(\DateTimeImmutable $maintenant): string
    {
        return $maintenant->setTime(0, 0)->modify('+1 day')->format('Y-m-d');
    }
}
