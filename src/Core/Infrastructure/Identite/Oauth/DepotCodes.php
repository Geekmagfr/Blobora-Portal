<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Service\Identite\ContexteOidc;

/** Codes d'autorisation (`oidc_codes`) : 60 secondes, usage unique, avec le nonce de la demande. */
final class DepotCodes implements AuthCodeRepositoryInterface
{
    public function __construct(
        private readonly Connexion $connexion,
        private readonly ContexteOidc $contexte,
    ) {
    }

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new CodeOidc();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        try {
            $this->connexion->pdo()->prepare(
                'INSERT INTO oidc_codes (identifiant, application_id, utilisateur_id, nonce, expire_le) '
                .'SELECT :code, a.id, :utilisateur, :nonce, :expire FROM applications_connectees a WHERE a.client_id = :client',
            )->execute([
                'code' => $authCodeEntity->getIdentifier(),
                'utilisateur' => (int) $authCodeEntity->getUserIdentifier(),
                'nonce' => $this->contexte->nonce,
                'expire' => $authCodeEntity->getExpiryDateTime()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                'client' => $authCodeEntity->getClient()->getIdentifier(),
            ]);
        } catch (\PDOException $e) {
            if ('23000' === $e->getCode()) {
                throw UniqueTokenIdentifierConstraintViolationException::create();
            }
            throw $e;
        }
    }

    public function revokeAuthCode(string $codeId): void
    {
        $this->connexion->pdo()->prepare('UPDATE oidc_codes SET revoque = 1 WHERE identifiant = :code')->execute(['code' => $codeId]);
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT revoque FROM oidc_codes WHERE identifiant = :code');
        $requete->execute(['code' => $codeId]);
        $revoque = $requete->fetchColumn();

        return false === $revoque || 1 === (int) $revoque;
    }
}
