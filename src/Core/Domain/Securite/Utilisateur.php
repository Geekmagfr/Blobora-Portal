<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Securite;

final class Utilisateur
{
    public function __construct(
        public readonly int $id,
        public readonly string $identifiant,
        public readonly string $nomAffiche,
        public readonly ?string $email,
        public readonly Role $role,
        public readonly bool $actif,
        public readonly bool $doitChangerMotDePasse,
        public readonly ?\DateTimeImmutable $derniereConnexion,
        public readonly ?\DateTimeImmutable $anonymiseLe,
        public readonly int $version,
        /** Compte de démonstration (SPECIFICATION.md §22.5) : ce qu'il crée part avec la démo. */
        public readonly bool $estDemo = false,
    ) {
    }

    public function estAdministrateur(): bool
    {
        return Role::Admin === $this->role;
    }

    public function estAnonymise(): bool
    {
        return null !== $this->anonymiseLe;
    }
}
