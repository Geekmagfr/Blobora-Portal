<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Accueil;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\AFaireInterface;
use PortailAsso\Core\Kernel\Module\ElementAFaire;
use PortailAsso\Core\Kernel\Module\Urgence;
use PortailAsso\Core\Service\EvenementsDiffuses;
use PortailAsso\Modules\Messagerie\Permissions;
use PortailAsso\Modules\Messagerie\Talk\DestinationTalk;

/** « À faire » des administrateurs de la messagerie : notifications abandonnées, à renvoyer depuis les réglages. */
final class AFaireMessagerie implements AFaireInterface
{
    public function __construct(private readonly EvenementsDiffuses $evenements)
    {
    }

    public function id(): string
    {
        return 'messagerie.envois_abandonnes';
    }

    public function permission(): string
    {
        return Permissions::CONFIGURER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $abandonnes = \count(array_filter($this->evenements->recents(DestinationTalk::ID), static fn (array $e): bool => 'abandonne' === $e['statut']));

        return 0 === $abandonnes ? [] : [new ElementAFaire(Urgence::Attention, 'messagerie.a_faire.etiquette', 'messagerie.a_faire.abandonnes', ['nombre' => $abandonnes],
            '/admin/messagerie#envois', 'messagerie.a_faire.action')];
    }
}
