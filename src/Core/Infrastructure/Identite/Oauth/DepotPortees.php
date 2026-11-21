<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Service\Identite\ContexteOidc;

/**
 * Portées OpenID Connect acceptées : openid (obligatoire), profile, email, groups.
 *
 * Au point « jeton », le code est **réclamé** ici de façon atomique (avant
 * qu'un jeton soit émis) : deux échanges simultanés du même code ne peuvent
 * pas réussir tous les deux.
 */
final class DepotPortees implements ScopeRepositoryInterface
{
    public const PORTEES = ['openid', 'profile', 'email', 'groups'];

    public function __construct(
        private readonly Connexion $connexion,
        private readonly ContexteOidc $contexte,
    ) {
    }

    public function getScopeEntityByIdentifier(string $identifier): ?ScopeEntityInterface
    {
        return \in_array($identifier, self::PORTEES, true) ? new PorteeOidc($identifier) : null;
    }

    public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, ?string $userIdentifier = null, ?string $authCodeId = null): array
    {
        $retenues = array_values(array_filter($scopes, static fn (ScopeEntityInterface $s): bool => \in_array($s->getIdentifier(), self::PORTEES, true)));
        if (!\in_array('openid', array_map(static fn (ScopeEntityInterface $s): string => $s->getIdentifier(), $retenues), true)) {
            throw OAuthServerException::invalidScope('openid');
        }
        if (null !== $authCodeId) {
            $reclame = $this->connexion->pdo()->prepare('UPDATE oidc_codes SET revoque = 1 WHERE identifiant = :code AND revoque = 0 AND expire_le > UTC_TIMESTAMP()');
            $reclame->execute(['code' => $authCodeId]);
            if (1 !== $reclame->rowCount()) {
                throw OAuthServerException::invalidGrant('Authorization code has been revoked');
            }
            $this->contexte->codeEchange = $authCodeId;
        }

        return $retenues;
    }
}
