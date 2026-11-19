<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\Session;
use PortailAsso\Core\Domain\Securite\Utilisateur;

final class ResultatConnexion
{
    private function __construct(
        public readonly ?Utilisateur $utilisateur,
        public readonly ?Session $session,
        public readonly ?string $jeton,
        /** Clé de traduction en cas d'échec. */
        public readonly ?string $erreur,
    ) {
    }

    public static function reussie(Utilisateur $utilisateur, Session $session, string $jeton): self
    {
        return new self($utilisateur, $session, $jeton, null);
    }

    public static function echec(string $erreur): self
    {
        return new self(null, null, null, $erreur);
    }

    public function estReussie(): bool
    {
        return null === $this->erreur;
    }
}
