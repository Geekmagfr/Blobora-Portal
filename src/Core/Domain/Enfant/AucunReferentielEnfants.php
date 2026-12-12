<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

use Blobora\Core\Domain\Securite\Utilisateur;

/** Sans module qui fournit le référentiel : aucun enfant, rien n'est proposé. */
final class AucunReferentielEnfants implements EnfantsInterface
{
    public function disponible(): bool
    {
        return false;
    }

    public function visibles(Utilisateur $compte, bool $archives = false): array
    {
        return [];
    }

    public function enfant(Utilisateur $compte, int $id): ?Enfant
    {
        return null;
    }

    public function peutVoir(Utilisateur $compte, int $id): bool
    {
        return false;
    }

    public function estRattache(int $id, int $utilisateurId): bool
    {
        return false;
    }

    public function enfantDuCompte(int $utilisateurId): ?int
    {
        return null;
    }

    public function adresseGestion(): ?string
    {
        return null;
    }
}
