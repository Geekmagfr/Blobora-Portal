<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;

/**
 * Réponse du point « jeton » : celle de league/oauth2-server (jeton d'accès)
 * complétée du jeton d'identité OpenID Connect, signé par le noyau (ADR 0023).
 */
final class ReponseJeton extends BearerTokenResponse
{
    private string $emetteur = '';

    public function __construct(
        private readonly JetonIdentite $jetons,
        private readonly ContexteOidc $contexte,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Connexion $connexion,
    ) {
    }

    public function pourEmetteur(string $emetteur): self
    {
        $this->emetteur = $emetteur;

        return $this;
    }

    /** @return array<string, mixed> */
    protected function getExtraParams(AccessTokenEntityInterface $accessToken): array
    {
        $portees = array_map(static fn (ScopeEntityInterface $s): string => $s->getIdentifier(), $accessToken->getScopes());
        $utilisateur = $this->utilisateurs->parId((int) $accessToken->getUserIdentifier());
        if (!\in_array('openid', $portees, true) || null === $utilisateur) {
            return [];
        }

        return ['id_token' => $this->jetons->creer($this->emetteur, $accessToken->getClient()->getIdentifier(), $utilisateur, $portees, $this->nonce(), new \DateTimeImmutable())];
    }

    private function nonce(): ?string
    {
        if (null === $this->contexte->codeEchange) {
            return null;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT nonce FROM oidc_codes WHERE identifiant = :code');
        $requete->execute(['code' => $this->contexte->codeEchange]);
        $nonce = $requete->fetchColumn();

        return \is_string($nonce) ? $nonce : null;
    }
}
