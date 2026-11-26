<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Talk;

use PortailAsso\Core\Domain\Evenements\DestinationInterface;
use PortailAsso\Core\Domain\Evenements\EvenementDiffuse;
use PortailAsso\Modules\Messagerie\Infrastructure\DiffusionDepot;
use PortailAsso\Modules\Messagerie\Service\ReglagesMessagerie;

/**
 * Diffusion des événements dans les conversations Nextcloud Talk choisies
 * (ADR 0024, ADR 0025). L'adaptateur Talk est le seul endroit qui connaît
 * l'API de Talk : le remplacer par Zulip ou Matrix ne touche rien d'autre.
 */
final class DestinationTalk implements DestinationInterface
{
    public const ID = 'messagerie.talk';

    public function __construct(
        private readonly DiffusionDepot $diffusions,
        private readonly ReglagesMessagerie $reglages,
        private readonly ClientTalk $talk,
    ) {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function cibles(string $evenement): array
    {
        return $this->diffusions->conversations($evenement);
    }

    public function envoyer(EvenementDiffuse $evenement, string $cible, string $message): ?string
    {
        $adresse = $this->reglages->adresse();
        $secret = $this->reglages->secret();
        if ('' === $adresse || null === $secret) {
            return 'messagerie non configurée (adresse ou secret du robot manquant)';
        }

        return self::raison($this->talk->publier($adresse, $secret, $cible, $message, 'portail-evenement-'.$evenement->id));
    }

    /** Traduit la réponse de Talk en raison d'échec lisible (null : publié). */
    public static function raison(int $statut): ?string
    {
        return match (true) {
            201 === $statut, 200 === $statut => null,
            0 === $statut => 'Nextcloud injoignable',
            401 === $statut => 'HTTP 401 : robot non activé dans la conversation, ou secret différent',
            404 === $statut => 'HTTP 404 : conversation introuvable',
            429 === $statut => 'HTTP 429 : trop de refus, Talk bloque le robot quelques minutes',
            default => 'HTTP '.$statut,
        };
    }
}
