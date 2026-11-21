<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Service\Identite\SujetOpaque;

/** Jetons d'accès (`oidc_jetons`), utilisés par l'application pour lire `userinfo`. */
final class DepotJetons implements AccessTokenRepositoryInterface
{
    public function __construct(
        private readonly Connexion $connexion,
        private readonly SujetOpaque $sujets,
    ) {
    }

    public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, ?string $userIdentifier = null): AccessTokenEntityInterface
    {
        if (null === $userIdentifier) {
            throw new \LogicException('Un jeton d\'accès est toujours délivré pour un compte.');
        }
        $jeton = new JetonOidc($this->sujets->pour($clientEntity->getIdentifier(), (int) $userIdentifier));
        $jeton->setClient($clientEntity);
        $jeton->setUserIdentifier($userIdentifier);
        foreach ($scopes as $portee) {
            $jeton->addScope($portee);
        }

        return $jeton;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        try {
            $this->connexion->pdo()->prepare(
                'INSERT INTO oidc_jetons (identifiant, application_id, utilisateur_id, expire_le) '
                .'SELECT :jeton, a.id, :utilisateur, :expire FROM applications_connectees a WHERE a.client_id = :client',
            )->execute([
                'jeton' => $accessTokenEntity->getIdentifier(),
                'utilisateur' => (int) $accessTokenEntity->getUserIdentifier(),
                'expire' => $accessTokenEntity->getExpiryDateTime()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                'client' => $accessTokenEntity->getClient()->getIdentifier(),
            ]);
            // Comptes déjà connectés à l'application : destinataires de la déconnexion back-channel.
            $this->connexion->pdo()->prepare(
                'INSERT INTO applications_comptes (application_id, utilisateur_id, premiere_connexion, derniere_connexion) '
                .'SELECT a.id, :utilisateur, UTC_TIMESTAMP(), UTC_TIMESTAMP() FROM applications_connectees a WHERE a.client_id = :client '
                .'ON DUPLICATE KEY UPDATE derniere_connexion = UTC_TIMESTAMP()',
            )->execute(['utilisateur' => (int) $accessTokenEntity->getUserIdentifier(), 'client' => $accessTokenEntity->getClient()->getIdentifier()]);
        } catch (\PDOException $e) {
            if ('23000' === $e->getCode()) {
                throw UniqueTokenIdentifierConstraintViolationException::create();
            }
            throw $e;
        }
    }

    public function revokeAccessToken(string $tokenId): void
    {
        $this->connexion->pdo()->prepare('UPDATE oidc_jetons SET revoque = 1 WHERE identifiant = :jeton')->execute(['jeton' => $tokenId]);
    }

    public function isAccessTokenRevoked(string $tokenId): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT revoque FROM oidc_jetons WHERE identifiant = :jeton');
        $requete->execute(['jeton' => $tokenId]);
        $revoque = $requete->fetchColumn();

        return false === $revoque || 1 === (int) $revoque;
    }

    /** @return array{application_id: int, utilisateur_id: int}|null */
    public function proprietaire(string $tokenId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT application_id, utilisateur_id FROM oidc_jetons WHERE identifiant = :jeton AND revoque = 0 AND expire_le > UTC_TIMESTAMP()');
        $requete->execute(['jeton' => $tokenId]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? ['application_id' => (int) $ligne['application_id'], 'utilisateur_id' => (int) $ligne['utilisateur_id']] : null;
    }
}
