<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Domain;

final readonly class Adhesion
{
    public function __construct(
        public int $id,
        public int $tiersId,
        public string $tarifLibelle,
        public int $montantCentimes,
        public \DateTimeImmutable $payeLe,
        public \DateTimeImmutable $debut,
        public \DateTimeImmutable $fin,
        public ?string $encaissementNumero,
        public ?\DateTimeImmutable $annuleLe,
        public ?string $motifAnnulation,
    ) {
    }

    public function estAnnulee(): bool
    {
        return null !== $this->annuleLe;
    }
}
