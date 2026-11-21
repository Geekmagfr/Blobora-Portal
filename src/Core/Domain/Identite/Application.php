<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Identite;

use PortailAsso\Core\Domain\Securite\Role;

/**
 * Application connectée au fournisseur d'identité du portail (SPECIFICATION.md
 * §17.1) : Nextcloud, un wiki… Le secret n'est connu que par son empreinte.
 */
final class Application
{
    /** @param list<string> $adressesRetour */
    public function __construct(
        public readonly int $id,
        public readonly string $nom,
        public readonly string $clientId,
        public readonly array $adressesRetour,
        public readonly Role $roleMinimal,
        public readonly bool $active,
        public readonly int $version,
        public readonly \DateTimeImmutable $creeLe,
        /** Déconnexion « back-channel » (null : l'application n'est pas prévenue). */
        public readonly ?string $adresseDeconnexion = null,
    ) {
    }

    /** Le rôle de ce compte ouvre-t-il l'accès à l'application ? */
    public function autorise(Role $role): bool
    {
        return $role->inclut($this->roleMinimal);
    }

    /** @return list<string> origines (schéma + hôte + port) des adresses de retour */
    public function origines(): array
    {
        $origines = [];
        foreach ($this->adressesRetour as $adresse) {
            $origine = ReglesApplication::origineDe($adresse);
            if (null !== $origine) {
                $origines[$origine] = $origine;
            }
        }

        return array_values($origines);
    }
}
