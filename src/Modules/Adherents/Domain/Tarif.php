<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Domain;

final readonly class Tarif
{
    public function __construct(
        public int $id,
        public string $libelle,
        public int $montantCentimes,
        public bool $actif,
        public int $version,
    ) {
    }
}
