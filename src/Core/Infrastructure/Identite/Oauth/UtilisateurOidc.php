<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\UserEntityInterface;

/** Compte du portail transmis à league/oauth2-server par son numéro interne (jamais publié tel quel). */
final class UtilisateurOidc implements UserEntityInterface
{
    public function __construct(private readonly int $id)
    {
    }

    public function getIdentifier(): string
    {
        return (string) $this->id;
    }
}
