<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Fichier;

/** Photo rattachée à une fiche (polymorphe : entite_type qualifié, ex. « stock.objet »). */
final readonly class Photo
{
    public function __construct(
        public int $id,
        public int $fichierId,
        public string $uuid,
        public string $entiteType,
        public int $entiteId,
        public ?string $legende,
        public int $ordre,
        public bool $principale,
    ) {
    }
}
