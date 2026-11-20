<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Corbeille;

/** Fiche placée dans la corbeille, telle que la corbeille du noyau la présente. */
final readonly class ElementCorbeille
{
    public function __construct(
        public string $type,
        public int $id,
        public string $code,
        public string $libelle,
        public \DateTimeImmutable $supprimeLe,
        public ?string $detail = null,
    ) {
    }
}
