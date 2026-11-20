<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Regroupement;

/** Ensemble (kit prêté ou vendu ensemble) ou lot (groupe de travail temporaire), SPECIFICATION.md §13. */
enum TypeRegroupement: string
{
    case Ensemble = 'ensemble';
    case Lot = 'lot';

    /** Préfixe du code lisible : « ENS-000003 », « LOT-000007 ». */
    public function prefixe(): string
    {
        return self::Ensemble === $this ? 'ENS' : 'LOT';
    }

    public static function depuisCode(string $code): ?self
    {
        return match (strtoupper(substr($code, 0, 4))) {
            'ENS-' => self::Ensemble,
            'LOT-' => self::Lot,
            default => null,
        };
    }
}
