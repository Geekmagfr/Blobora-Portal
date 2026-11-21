<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Jeton d'identité OpenID Connect (RS256) : iss, sub opaque, aud, iat, exp,
 * auth_time, nonce, et selon les portées name et email. Rien d'autre
 * (SPECIFICATION.md §17.1).
 */
final class JetonIdentite
{
    public const DUREE_SECONDES = 600;

    public function __construct(
        private readonly ClesSignature $cles,
        private readonly SujetOpaque $sujets,
    ) {
    }

    /** @param list<string> $portees */
    public function creer(string $emetteur, string $clientId, Utilisateur $utilisateur, array $portees, ?string $nonce, \DateTimeImmutable $maintenant): string
    {
        $cle = $this->cles->active();
        $configuration = Configuration::forAsymmetricSigner(new Sha256(), InMemory::plainText($cle['privee']), InMemory::plainText($cle['publique']));
        $constructeur = $configuration->builder()
            ->withHeader('kid', $cle['kid'])
            ->issuedBy($emetteur)
            ->relatedTo($this->sujets->pour($clientId, $utilisateur->id))
            ->permittedFor($clientId)
            ->issuedAt($maintenant)
            ->expiresAt($maintenant->modify('+'.self::DUREE_SECONDES.' seconds'))
            ->withClaim('auth_time', $maintenant->getTimestamp());
        if (null !== $nonce && '' !== $nonce) {
            $constructeur = $constructeur->withClaim('nonce', $nonce);
        }
        foreach (self::revendications($utilisateur, $portees) as $nom => $valeur) {
            $constructeur = $constructeur->withClaim($nom, $valeur);
        }

        return $constructeur->getToken($configuration->signer(), $configuration->signingKey())->toString();
    }

    /**
     * Informations du compte selon les portées (aussi renvoyées par `userinfo`).
     *
     * @param list<string> $portees
     *
     * @return array<non-empty-string, string|bool>
     */
    public static function revendications(Utilisateur $utilisateur, array $portees): array
    {
        $valeurs = [];
        if (\in_array('profile', $portees, true)) {
            $valeurs['name'] = $utilisateur->nomAffiche;
        }
        if (\in_array('email', $portees, true) && null !== $utilisateur->email && '' !== $utilisateur->email) {
            $valeurs['email'] = $utilisateur->email;
            // Adresse saisie par un administrateur, jamais vérifiée par un courriel.
            $valeurs['email_verified'] = false;
        }

        return $valeurs;
    }
}
