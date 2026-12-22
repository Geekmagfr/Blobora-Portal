<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Résidence et décomptes équivalents pour une date civile. */
final readonly class JourCalcule
{
    public function __construct(
        public \DateTimeImmutable $date,
        public float $joursA,
        public float $joursB,
        public ?string $parentNuit,
        public bool $connu = true,
    ) {
        if ($joursA < 0 || $joursB < 0 || $joursA > 1.05 || $joursB > 1.05) {
            throw new \InvalidArgumentException('Parts de journée invalides.');
        }
    }
}
