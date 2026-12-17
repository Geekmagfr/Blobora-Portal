<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Rythme des échéances d'un frais fixe (SPECIFICATION §8). */
enum Periodicite: string
{
    case Mensuelle = 'mensuelle';
    case Bimestrielle = 'bimestrielle';
    case Trimestrielle = 'trimestrielle';
    case Semestrielle = 'semestrielle';
    case Annuelle = 'annuelle';

    public function mois(): int
    {
        return match ($this) {
            self::Mensuelle => 1,
            self::Bimestrielle => 2,
            self::Trimestrielle => 3,
            self::Semestrielle => 6,
            self::Annuelle => 12,
        };
    }
}
