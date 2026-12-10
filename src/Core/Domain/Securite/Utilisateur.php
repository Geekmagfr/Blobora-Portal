<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Securite;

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

    /**
     * Le compte peut-il recevoir un lien « Mot de passe oublié » (mot-de-passe-oublie.md §3.2) ?
     * Actif, non anonymisé, hors démonstration, avec une adresse de courriel ; administrateurs compris.
     */
    public function peutRecevoirUnLien(): bool
    {
        return $this->actif && !$this->estAnonymise() && !$this->estDemo && null !== $this->email && '' !== $this->email;
    }
}
