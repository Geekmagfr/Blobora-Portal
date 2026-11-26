<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\AFaireInterface;
use PortailAsso\Core\Kernel\Module\ElementAFaire;
use PortailAsso\Core\Kernel\Module\Urgence;

/** Rappel RGPD des gestionnaires (SPECIFICATION.md §21) dans « À faire » : tiers dont la durée de conservation est écoulée. */
final class AFaireAnonymisation implements AFaireInterface
{
    public function __construct(private readonly ConservationDonnees $conservation)
    {
    }

    public function id(): string
    {
        return 'core.anonymisation';
    }

    public function permission(): string
    {
        return PermissionsNoyau::TIERS_ANONYMISER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $nombre = $this->conservation->nombreAAnonymiser(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return 0 === $nombre ? [] : [new ElementAFaire(Urgence::Attention, 'core.a_faire.etiquettes.rgpd', 'core.rgpd.rappel', ['nombre' => $nombre], '/tiers/a-anonymiser', 'core.a_faire.actions.voir')];
    }
}
