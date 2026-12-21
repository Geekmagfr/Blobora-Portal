<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

use Blobora\Core\Domain\Securite\Utilisateur;

/** Sans module qui fournit l'hébergement : aucun jour connu, rien n'est affiché. */
final class AucunHebergementEnfants implements HebergementEnfantsInterface
{
    public function disponible(): bool
    {
        return false;
    }

    public function hebergements(Utilisateur $compte, int $enfantId, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        return [];
    }
}
