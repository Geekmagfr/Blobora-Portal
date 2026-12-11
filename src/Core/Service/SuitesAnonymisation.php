<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\AnonymisationCompteInterface;
use Blobora\Core\Domain\Securite\Utilisateur;

/** Ce que les modules actifs font à l'anonymisation d'un compte (dans la transaction de GestionComptes). */
final class SuitesAnonymisation
{
    /** @param list<AnonymisationCompteInterface> $suites */
    public function __construct(private readonly array $suites = [])
    {
    }

    public function appliquer(int $utilisateurId, Utilisateur $auteur): void
    {
        foreach ($this->suites as $suite) {
            $suite->anonymiser($utilisateurId, $auteur);
        }
    }
}
