<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use Defuse\Crypto\Encoding;
use Defuse\Crypto\Key;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\ResourceServer;
use PortailAsso\Core\Infrastructure\Identite\Oauth\DepotClients;
use PortailAsso\Core\Infrastructure\Identite\Oauth\DepotCodes;
use PortailAsso\Core\Infrastructure\Identite\Oauth\DepotJetons;
use PortailAsso\Core\Infrastructure\Identite\Oauth\DepotPortees;
use PortailAsso\Core\Infrastructure\Identite\Oauth\DepotRafraichissement;
use PortailAsso\Core\Infrastructure\Securite\Chiffreur;

/**
 * Assemble league/oauth2-server (ADR 0023) : seul le flux « code
 * d'autorisation » est enregistré ; code de 60 s, jeton d'accès de 10 min,
 * aucun jeton de rafraîchissement.
 */
final class ServeurIdentite
{
    public const DUREE_CODE = 'PT60S';

    public const DUREE_JETON = 'PT10M';

    public function __construct(
        private readonly DepotClients $clients,
        private readonly DepotJetons $jetons,
        private readonly DepotPortees $portees,
        private readonly DepotCodes $codes,
        private readonly ClesSignature $cles,
        private readonly Chiffreur $chiffreur,
        private readonly ReponseJeton $reponse,
    ) {
    }

    public function autorisation(string $emetteur): AuthorizationServer
    {
        $serveur = new AuthorizationServer(
            $this->clients,
            $this->jetons,
            $this->portees,
            new CryptKey($this->cles->active()['privee'], null, false),
            $this->cleChiffrement(),
            $this->reponse->pourEmetteur($emetteur),
        );
        $serveur->setDefaultScope('openid');
        $serveur->enableGrantType(
            new AuthCodeGrant($this->codes, new DepotRafraichissement(), new \DateInterval(self::DUREE_CODE)),
            new \DateInterval(self::DUREE_JETON),
        );

        return $serveur;
    }

    public function ressources(): ResourceServer
    {
        return new ResourceServer($this->jetons, new CryptKey($this->cles->active()['publique'], null, false));
    }

    /** Clé de chiffrement des codes d'autorisation (defuse), dérivée de app.cle. */
    private function cleChiffrement(): Key
    {
        return Key::loadFromAsciiSafeString(Encoding::saveBytesToChecksummedAsciiSafeString(Key::KEY_CURRENT_VERSION, $this->chiffreur->cle('oidc.codes')));
    }
}
