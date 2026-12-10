<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Securite;

/**
 * Nature d'un lien à usage unique envoyé par courriel (ADR 0044) : réinitialisation
 * du mot de passe (CORE-43) ou invitation d'un nouveau compte (CORE-44).
 */
enum NatureJeton: string
{
    case Reinitialisation = 'reinitialisation';
    case Invitation = 'invitation';

    /** Durée de validité du lien, en secondes : 1 heure, ou 7 jours pour une invitation. */
    public function dureeSecondes(): int
    {
        return match ($this) {
            self::Reinitialisation => 3600,
            self::Invitation => 7 * 86400,
        };
    }
}
