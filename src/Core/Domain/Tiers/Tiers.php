<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Tiers;

/** Personne physique ou organisation (SPECIFICATION.md §8). Données personnelles. */
final readonly class Tiers
{
    /** @param list<int> $qualites identifiants des valeurs de la liste core.qualite_tiers */
    public function __construct(
        public int $id,
        public TypeTiers $type,
        public string $nom,
        public ?string $prenom,
        public ?string $email,
        public ?string $telephone,
        public ?string $adresse,
        public ?string $identifiantExterne,
        public ?int $utilisateurId,
        public ?string $notes,
        public ?\DateTimeImmutable $consentementLe,
        public ?\DateTimeImmutable $anonymiseLe,
        public int $version,
        public array $qualites,
    ) {
    }

    public function estAnonymise(): bool
    {
        return null !== $this->anonymiseLe;
    }

    /** Nom affiché : « Prénom Nom » pour une personne, raison sociale pour une organisation. */
    public function nomComplet(): string
    {
        return null === $this->prenom || '' === $this->prenom ? $this->nom : $this->prenom.' '.$this->nom;
    }
}
