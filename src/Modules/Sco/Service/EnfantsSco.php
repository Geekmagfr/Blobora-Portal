<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Modules\Sco\Permissions;

/**
 * Enfants vus par le module (SPECIFICATION §3.2) : ceux que le référentiel commun déclare
 * visibles du compte ; jamais d'autre.
 */
final class EnfantsSco
{
    public function __construct(
        private readonly EnfantsInterface $enfants,
        private readonly Policy $policy,
    ) {
    }

    public function disponible(): bool
    {
        return $this->enfants->disponible();
    }

    /** @return array<int, Enfant> id => enfant actif visible */
    public function visibles(Utilisateur $compte): array
    {
        $visibles = [];
        foreach ($this->enfants->disponible() ? $this->enfants->visibles($compte) : [] as $e) {
            $visibles[$e->id] = $e;
        }

        return $visibles;
    }

    public function enfant(Utilisateur $compte, int $id): ?Enfant
    {
        return $this->enfants->disponible() ? $this->enfants->enfant($compte, $id) : null;
    }

    /** Le compte peut-il écrire pour cet enfant ? Gestionnaire, ou parent rattaché avec `sco.modifier`. */
    public function peutGerer(Utilisateur $compte, Enfant $enfant): bool
    {
        return $this->policy->autorise($compte, Permissions::GERER)
            || ($this->policy->autorise($compte, Permissions::MODIFIER) && $enfant->estRattache($compte->id));
    }

    /** Ce compte est-il le compte personnel de cet enfant ? */
    public function estLeCompteDe(Utilisateur $compte, int $enfantId): bool
    {
        return $this->enfants->disponible() && $this->enfants->enfantDuCompte($compte->id) === $enfantId;
    }
}
