<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Ce que mesure un compteur (SPECIFICATION §10.1). Production et injection solaires sont distinctes. */
enum Fluide: string
{
    case Electricite = 'electricite';
    case Gaz = 'gaz';
    case Eau = 'eau';
    case SolaireProduction = 'solaire_production';
    case SolaireInjection = 'solaire_injection';

    /** @return list<string> unités permises : le gaz se lit en m³ ou en kWh */
    public function unites(): array
    {
        return match ($this) {
            self::Eau => ['m3'],
            self::Gaz => ['m3', 'kwh'],
            default => ['kwh'],
        };
    }

    /** Énergie du tarif qui valorise ce fluide dans cette unité, ou null (production, gaz en m³). */
    public function energie(string $unite): ?Energie
    {
        $energie = match ($this) {
            self::Electricite => Energie::Electricite,
            self::Gaz => Energie::Gaz,
            self::Eau => Energie::Eau,
            self::SolaireInjection => Energie::RachatSolaire,
            self::SolaireProduction => null,
        };

        return null !== $energie && $energie->unite() === $unite ? $energie : null;
    }
}
