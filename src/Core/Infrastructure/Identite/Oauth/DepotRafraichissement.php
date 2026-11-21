<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

/**
 * Aucun jeton de rafraîchissement (ADR 0023) : l'application garde sa propre
 * session et renvoie la personne au portail quand elle expire.
 */
final class DepotRafraichissement implements RefreshTokenRepositoryInterface
{
    public function getNewRefreshToken(): ?RefreshTokenEntityInterface
    {
        return null;
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
    }

    public function revokeRefreshToken(string $tokenId): void
    {
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        return true;
    }
}
