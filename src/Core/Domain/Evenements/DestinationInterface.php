<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Evenements;

/** Destination d'événements diffusés, déclarée par un module (ADR 0024). */
interface DestinationInterface
{
    /** Identifiant préfixé par le module (« messagerie.talk »). */
    public function id(): string;

    /**
     * Cibles abonnées à un événement (par exemple les conversations Talk) ;
     * une ligne de boîte d'envoi est créée par cible.
     *
     * @return list<string>
     */
    public function cibles(string $evenement): array;

    /**
     * Envoie ; ne lève pas d'exception pour un échec réseau.
     *
     * @return ?string null si envoyé, sinon la raison de l'échec (courte, sans secret)
     */
    public function envoyer(EvenementDiffuse $evenement, string $cible, string $message): ?string;
}
