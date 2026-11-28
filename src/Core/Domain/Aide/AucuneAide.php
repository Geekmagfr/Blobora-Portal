<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Aide;

use Blobora\Core\Domain\Securite\Utilisateur;

/** Sans module Aide : aucun bouton, aucun lien d'aide. */
final class AucuneAide implements FournisseurAideInterface
{
    public function contexte(?Utilisateur $utilisateur, ?string $route, ?string $composant): ?array
    {
        return null;
    }

    public function centre(?Utilisateur $utilisateur): ?string
    {
        return null;
    }

    public function url(?Utilisateur $utilisateur, string $cle): ?string
    {
        return null;
    }
}
