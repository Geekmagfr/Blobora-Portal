<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Journal;

/** Ligne du journal telle que lue pour l'affichage. */
final class Evenement
{
    /** @param array<string, mixed> $contexte */
    public function __construct(
        public readonly int $id,
        public readonly \DateTimeImmutable $le,
        public readonly ?int $utilisateurId,
        /** Nom actuel de l'auteur (« Utilisateur supprimé #n » après anonymisation), null pour le système. */
        public readonly ?string $auteur,
        public readonly string $entiteType,
        public readonly ?int $entiteId,
        public readonly ?string $entiteCode,
        public readonly string $type,
        public readonly ?string $champ,
        public readonly ?string $ancienneValeur,
        public readonly ?string $nouvelleValeur,
        public readonly ?string $commentaire,
        public readonly array $contexte,
    ) {
    }
}
