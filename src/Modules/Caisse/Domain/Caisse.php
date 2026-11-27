<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Endroit où espèces et chèques attendent la remise en banque. */
final readonly class Caisse
{
    public function __construct(
        public int $id,
        public string $libelle,
        public ?string $compte,
        public bool $parDefaut,
        public bool $actif,
        public int $version,
    ) {
    }
}
