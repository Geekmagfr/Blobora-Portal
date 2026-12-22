<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Période officielle, début inclusif et reprise des cours exclusive. */
final readonly class PeriodeScolaire
{
    public function __construct(
        public string $zone,
        public string $anneeScolaire,
        public string $nom,
        public \DateTimeImmutable $debut,
        public \DateTimeImmutable $reprise,
        public string $source,
    ) {
        if ($reprise <= $debut) {
            throw new \InvalidArgumentException('Période scolaire invalide.');
        }
    }

    public function contient(\DateTimeImmutable $date): bool
    {
        $jour = $date->format('Y-m-d');

        return $jour >= $this->debut->format('Y-m-d') && $jour < $this->reprise->format('Y-m-d');
    }
}
