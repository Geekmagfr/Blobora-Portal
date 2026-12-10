<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\NatureJeton;
use Blobora\Core\Domain\Securite\Session;
use Blobora\Core\Domain\Securite\Utilisateur;

/** Issue de l'enregistrement d'un nouveau mot de passe par le lien reçu (CORE-43). */
final class ResultatReinitialisation
{
    /** @param array<string, string> $erreurs erreurs de saisie par champ (clés de traduction) */
    private function __construct(
        public readonly ?Utilisateur $utilisateur,
        public readonly ?Session $session,
        public readonly ?string $jeton,
        public readonly array $erreurs,
        public readonly bool $lienInvalide,
        public readonly ?NatureJeton $nature = null,
    ) {
    }

    public static function reussie(Utilisateur $utilisateur, Session $session, string $jeton, NatureJeton $nature = NatureJeton::Reinitialisation): self
    {
        return new self($utilisateur, $session, $jeton, [], false, $nature);
    }

    /** @param array<string, string> $erreurs */
    public static function saisieRefusee(array $erreurs): self
    {
        return new self(null, null, null, $erreurs, false);
    }

    /** Lien inconnu, expiré, déjà utilisé ou annulé : un seul message, sans détail. */
    public static function lienInvalide(): self
    {
        return new self(null, null, null, [], true);
    }

    public function estReussie(): bool
    {
        return null !== $this->session;
    }
}
