<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Dépôt d'espèces et de chèques d'une caisse vers la banque. */
final readonly class Remise
{
    public function __construct(
        public int $id,
        public string $numero,
        public \DateTimeImmutable $date,
        public int $caisseId,
        public string $caisseLibelle,
        public ?string $reference,
        public int $especesCentimes,
        public int $chequesCentimes,
        public string $creeParNom,
        public \DateTimeImmutable $creeLe,
        public ?\DateTimeImmutable $annuleLe,
        public ?string $motifAnnulation,
    ) {
    }

    public function totalCentimes(): int
    {
        return $this->especesCentimes + $this->chequesCentimes;
    }

    public function estAnnulee(): bool
    {
        return null !== $this->annuleLe;
    }
}
