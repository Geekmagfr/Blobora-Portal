<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Somme reçue, jamais modifiée (ADR 0030) : seules l'annulation et la remise la changent. */
final readonly class Encaissement
{
    public function __construct(
        public int $id,
        public string $numero,
        public \DateTimeImmutable $date,
        public int $montantCentimes,
        public int $natureId,
        public string $natureCode,
        public string $natureLibelle,
        public Moyen $moyen,
        public ?string $chequeNumero,
        public ?string $chequeBanque,
        public ?int $caisseId,
        public ?string $caisseLibelle,
        public ?int $tiersId,
        public ?string $tiersNom,
        public ?string $commentaire,
        public ?string $entiteType,
        public ?int $entiteId,
        public int $encaissePar,
        public string $encaisseParNom,
        public \DateTimeImmutable $creeLe,
        public ?int $remiseId,
        public ?string $remiseNumero,
        public ?\DateTimeImmutable $annuleLe,
        public ?string $annuleParNom,
        public ?string $motifAnnulation,
    ) {
    }

    public function estAnnule(): bool
    {
        return null !== $this->annuleLe;
    }

    public function estRemis(): bool
    {
        return null !== $this->remiseId;
    }
}
