<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Inventaire;

/**
 * Sort d'un écart à la clôture (décision du 20/11/2026) : un objet attendu non
 * trouvé est déclaré perdu, déplacé vers un autre lieu ou laissé (à revérifier) ;
 * un objet trouvé ici sans y être attendu y est rangé (ramené) ou laissé.
 */
enum DecisionInventaire: string
{
    case Perdu = 'perdu';
    case Deplace = 'deplace';
    case Ramene = 'ramene';
    case Laisse = 'laisse';

    /** @return list<self> */
    public static function pourManquant(bool $confie): array
    {
        // Un objet confié ne « sort » pas : il se rend à son propriétaire (phase 13).
        return $confie ? [self::Deplace, self::Laisse] : [self::Perdu, self::Deplace, self::Laisse];
    }

    /** @return list<self> */
    public static function pourTrouveAilleurs(): array
    {
        return [self::Ramene, self::Laisse];
    }
}
