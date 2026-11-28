<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Securite;

/**
 * Rôles globaux du portail (SPECIFICATION.md §17), hiérarchiques : un rôle
 * reçoit toutes les permissions des rôles inférieurs.
 */
enum Role: string
{
    case Lecteur = 'lecteur';
    case Contributeur = 'contributeur';
    case Gestionnaire = 'gestionnaire';
    case Admin = 'admin';

    public function rang(): int
    {
        return match ($this) {
            self::Lecteur => 1,
            self::Contributeur => 2,
            self::Gestionnaire => 3,
            self::Admin => 4,
        };
    }

    public function inclut(self $autre): bool
    {
        return $this->rang() >= $autre->rang();
    }

    /** @return list<self> ce rôle et tous les rôles inférieurs */
    public function rolesInclus(): array
    {
        return array_values(array_filter(self::cases(), fn (self $r): bool => $this->inclut($r)));
    }
}
