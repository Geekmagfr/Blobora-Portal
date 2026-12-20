<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/** Semaine où a lieu un créneau : toutes, ou seulement la semaine A ou la semaine B. */
enum Semaine: string
{
    case Toutes = 'toutes';
    case A = 'A';
    case B = 'B';

    /** Deux créneaux peuvent-ils tomber la même semaine ? (A et B jamais) */
    public function rencontre(self $autre): bool
    {
        return self::Toutes === $this || self::Toutes === $autre || $this === $autre;
    }

    /** Le créneau a-t-il lieu une semaine de cette lettre (null : pas d'alternance) ? */
    public function aLieu(?self $lettre): bool
    {
        return self::Toutes === $this || null === $lettre || $this === $lettre;
    }
}
