<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Tiers;

/** Saisie d'un tiers validée et normalisée par ReglesTiers. */
final readonly class SaisieTiers
{
    /** @param list<int> $qualites */
    public function __construct(
        public TypeTiers $type,
        public string $nom,
        public ?string $prenom,
        public ?string $email,
        public ?string $telephone,
        public ?string $adresse,
        public ?string $identifiantExterne,
        public ?string $notes,
        public array $qualites,
        public bool $informee,
    ) {
    }
}
