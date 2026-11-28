<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Adhesion;

/** Sans module d'adhésions : personne n'est signalé, rien n'est proposé. */
final class AucuneAdhesion implements AdhesionsInterface
{
    public function disponible(): bool
    {
        return false;
    }

    public function statuts(array $tiersIds): array
    {
        return [];
    }

    public function adresseAdherer(int $tiersId, string $retour): ?string
    {
        return null;
    }
}
