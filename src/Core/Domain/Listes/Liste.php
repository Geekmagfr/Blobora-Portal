<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Listes;

/** Liste de valeurs administrable (états, destinations, qualités…). */
final readonly class Liste
{
    public function __construct(
        public int $id,
        public string $code,
        public string $libelle,
        public ?string $aide,
        public string $composant,
    ) {
    }
}
