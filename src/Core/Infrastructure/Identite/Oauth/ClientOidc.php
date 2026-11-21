<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\Traits\ClientTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use PortailAsso\Core\Domain\Identite\Application;

/** Application connectée vue par league/oauth2-server : toujours confidentielle, code d'autorisation seulement. */
final class ClientOidc implements ClientEntityInterface
{
    use ClientTrait;
    use EntityTrait;

    public function __construct(public readonly Application $application)
    {
        $this->setIdentifier($application->clientId);
        $this->name = $application->nom;
        $this->redirectUri = $application->adressesRetour;
        $this->isConfidential = true;
    }

    public function supportsGrantType(string $grantType): bool
    {
        return 'authorization_code' === $grantType;
    }
}
