<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Identite;

use Blobora\Core\Domain\Securite\Role;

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
        /** Profil déclaré par un module (« wiki.bookstack », ADR 0049) ; null : profil par défaut. */
        public readonly ?string $profil = null,
        /** Module qui a proposé la création de l'application ; null : créée à la main. */
        public readonly ?string $moduleOrigine = null,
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
