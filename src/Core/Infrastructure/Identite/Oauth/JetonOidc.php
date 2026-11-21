<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\Traits\AccessTokenTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\TokenEntityTrait;

/**
 * Jeton d'accès (JWT signé par league/oauth2-server). Son « sub » est
 * l'identifiant opaque propre à l'application, jamais le numéro interne du
 * compte (SPECIFICATION.md §17.1).
 */
final class JetonOidc implements AccessTokenEntityInterface
{
    use AccessTokenTrait;
    use EntityTrait;
    use TokenEntityTrait;

    public function __construct(private readonly string $sujet)
    {
    }

    /** Remplace la méthode du trait : le « sub » publié est opaque. */
    private function getSubjectIdentifier(): string
    {
        return $this->sujet;
    }
}
