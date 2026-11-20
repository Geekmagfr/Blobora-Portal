<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/** Lieu de stockage (atelier, garage, chez un bénévole…). */
final readonly class Lieu
{
    public function __construct(
        public int $id,
        public string $nom,
        public int $typeId,
        public ?string $adresse,
        public ?int $tiersId,
        public ?string $commentaire,
        public bool $actif,
        public int $version,
    ) {
    }
}
