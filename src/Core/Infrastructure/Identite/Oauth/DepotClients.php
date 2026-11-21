<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use PortailAsso\Core\Infrastructure\Identite\ApplicationDepot;
use PortailAsso\Core\Service\Authentification;

/** Applications connectées actives, authentifiées par leur secret (haché). */
final class DepotClients implements ClientRepositoryInterface
{
    public function __construct(private readonly ApplicationDepot $applications)
    {
    }

    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface
    {
        $application = $this->applications->parClientId($clientIdentifier);

        return null !== $application && $application->active ? new ClientOidc($application) : null;
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        $application = $this->applications->parClientId($clientIdentifier);
        $empreinte = $this->applications->empreinteSecret($clientIdentifier);
        if (null === $application || !$application->active || null === $empreinte || 'authorization_code' !== $grantType || null === $clientSecret || '' === $clientSecret) {
            // Vérification factice : même durée que le client existe ou non.
            password_verify((string) $clientSecret, Authentification::empreinteFactice());

            return false;
        }

        return password_verify($clientSecret, $empreinte);
    }
}
