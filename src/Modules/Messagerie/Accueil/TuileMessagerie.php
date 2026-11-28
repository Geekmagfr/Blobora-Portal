<?php

declare(strict_types=1);

namespace Blobora\Modules\Messagerie\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Core\Service\EvenementsDiffuses;
use Blobora\Modules\Messagerie\Permissions;
use Blobora\Modules\Messagerie\Service\ReglagesMessagerie;
use Blobora\Modules\Messagerie\Talk\DestinationTalk;

/** Tuile de la messagerie sur l'accueil (ADR 0026) : lien vers Talk et dernières notifications publiées par le portail. */
final class TuileMessagerie implements WidgetInterface
{
    private const NOMBRE = 3;

    public function __construct(
        private readonly ReglagesMessagerie $reglages,
        private readonly EvenementsDiffuses $evenements,
        private readonly ModuleRegistry $modules,
    ) {
    }

    public function id(): string
    {
        return 'messagerie.resume';
    }

    public function titre(): string
    {
        return 'messagerie.navigation.messagerie';
    }

    public function gabarit(): string
    {
        return '@messagerie/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::ACCEDER;
    }

    public function ordre(): int
    {
        return 10;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        return [
            'configuree' => '' !== $this->reglages->adresse(),
            'envois' => array_values(array_filter($this->evenements->recents(DestinationTalk::ID, 10), static fn (array $e): bool => 'envoye' === $e['statut'])),
            'nombre' => self::NOMBRE,
            'libelles' => array_map(static fn (array $e): string => $e['libelle'], $this->modules->evenements()),
        ];
    }
}
