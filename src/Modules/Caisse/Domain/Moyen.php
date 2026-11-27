<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Moyens de paiement (décision du 27/11/2026). */
enum Moyen: string
{
    case Especes = 'especes';
    case Cheque = 'cheque';
    case Virement = 'virement';
    case HelloAsso = 'helloasso';

    /** Espèces et chèques attendent dans une caisse avant la remise en banque. */
    public function passeParCaisse(): bool
    {
        return self::Especes === $this || self::Cheque === $this;
    }

    public function libelle(): string
    {
        return 'caisse.moyens.'.$this->value;
    }

    /** @return list<string> */
    public static function avecCaisse(): array
    {
        return array_values(array_map(static fn (self $m): string => $m->value, array_filter(self::cases(), static fn (self $m): bool => $m->passeParCaisse())));
    }
}
