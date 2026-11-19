<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http;

use PortailAsso\Core\Domain\Securite\Session;
use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Contexte de la requête courante : utilisateur connecté, session, jeton
 * anti-CSRF et messages « flash » (affichés une fois après une redirection).
 * Posé en attribut de requête « contexte » par SessionMiddleware.
 */
final class ContexteSession
{
    public const ATTRIBUT = 'contexte';

    /** @var list<array{type: string, cle: string, parametres: array<string, scalar>}> */
    private array $nouveauxMessages = [];

    private bool $messagesLus = false;

    /** Session ouverte pendant cette requête (connexion) : le middleware pose le cookie. */
    private ?string $jetonANouveauCookie = null;

    private bool $aDeconnecter = false;

    public function __construct(
        private ?Utilisateur $utilisateur,
        private ?Session $session,
        private string $jetonCsrf,
    ) {
    }

    public function utilisateur(): ?Utilisateur
    {
        return $this->utilisateur;
    }

    public function session(): ?Session
    {
        return $this->session;
    }

    public function estConnecte(): bool
    {
        return null !== $this->utilisateur;
    }

    public function jetonCsrf(): string
    {
        return $this->jetonCsrf;
    }

    public function ouvrir(Utilisateur $utilisateur, Session $session, string $jetonCookie): void
    {
        $this->utilisateur = $utilisateur;
        $this->session = $session;
        $this->jetonCsrf = $session->jetonCsrf;
        $this->jetonANouveauCookie = $jetonCookie;
        $this->aDeconnecter = false;
    }

    public function fermer(): void
    {
        $this->utilisateur = null;
        $this->session = null;
        $this->aDeconnecter = true;
    }

    public function jetonANouveauCookie(): ?string
    {
        return $this->jetonANouveauCookie;
    }

    public function aDeconnecter(): bool
    {
        return $this->aDeconnecter;
    }

    /** @param array<string, scalar> $parametres */
    public function message(string $type, string $cle, array $parametres = []): void
    {
        $this->nouveauxMessages[] = ['type' => $type, 'cle' => $cle, 'parametres' => $parametres];
    }

    /**
     * Messages à afficher (enregistrés lors de la requête précédente, puis ceux de celle-ci) ;
     * ils sont consommés.
     *
     * @return list<array{type: string, cle: string, parametres: array<string, scalar>}>
     */
    public function messagesAAfficher(): array
    {
        $this->messagesLus = true;
        $anciens = $this->session?->donnees['messages'] ?? [];
        $messages = [...(\is_array($anciens) ? array_values($anciens) : []), ...$this->nouveauxMessages];
        $this->nouveauxMessages = [];

        /** @var list<array{type: string, cle: string, parametres: array<string, scalar>}> $messages */
        return $messages;
    }

    /**
     * Messages à conserver pour la requête suivante, ou null si rien ne change.
     *
     * @return list<array{type: string, cle: string, parametres: array<string, scalar>}>|null
     */
    public function messagesAConserver(): ?array
    {
        $anciens = $this->session?->donnees['messages'] ?? [];
        $anciens = \is_array($anciens) ? array_values($anciens) : [];
        if (!$this->messagesLus && [] === $this->nouveauxMessages) {
            return null;
        }
        /** @var list<array{type: string, cle: string, parametres: array<string, scalar>}> $resultat */
        $resultat = $this->messagesLus ? $this->nouveauxMessages : [...$anciens, ...$this->nouveauxMessages];
        if ($resultat === $anciens) {
            return null;
        }

        return $resultat;
    }
}
