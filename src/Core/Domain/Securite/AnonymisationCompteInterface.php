<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Securite;

/**
 * Déclarée par un module qui rattache des données à un compte du portail
 * (ModuleInterface::anonymisationComptes(), FAM-01) : appelée pendant
 * l'anonymisation d'un compte, dans la même transaction, pour que le module
 * retire ses propres liens vers ce compte et journalise ce qu'il fait.
 */
interface AnonymisationCompteInterface
{
    public function anonymiser(int $utilisateurId, Utilisateur $auteur): void;
}
