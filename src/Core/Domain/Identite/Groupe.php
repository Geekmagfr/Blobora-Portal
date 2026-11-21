<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Identite;

/** Groupe libre (Bureau, Atelier…), transmis aux applications connectées (SPECIFICATION.md §17.2). */
final class Groupe
{
    public function __construct(
        public readonly int $id,
        public readonly string $nom,
        public readonly ?string $description,
        public readonly bool $actif,
        public readonly int $version,
        public readonly int $nombreMembres,
    ) {
    }
}
