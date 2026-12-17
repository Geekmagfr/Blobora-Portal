<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Énergies d'un tarif (SPECIFICATION §8). Les heures pleines et creuses n'existent que pour l'électricité. */
enum Energie: string
{
    case Electricite = 'electricite';
    case Gaz = 'gaz';
    case Eau = 'eau';
    case RachatSolaire = 'rachat_solaire';

    /** Unité du prix : kWh, ou m³ pour l'eau. */
    public function unite(): string
    {
        return self::Eau === $this ? 'm3' : 'kwh';
    }

    /** @return list<OptionTarifaire> */
    public function options(): array
    {
        return self::Electricite === $this ? OptionTarifaire::cases() : [OptionTarifaire::Base];
    }
}
