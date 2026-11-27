<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Accueil;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\WidgetInterface;
use PortailAsso\Modules\Adherents\Infrastructure\AdhesionDepot;
use PortailAsso\Modules\Adherents\Permissions;
use PortailAsso\Modules\Adherents\Service\ReglagesAdherents;

/** Tuile des adhérents : à jour, nouveaux du mois, à renouveler (§4.5). */
final class TuileAdherents implements WidgetInterface
{
    public function __construct(private readonly AdhesionDepot $adhesions, private readonly ReglagesAdherents $reglages)
    {
    }

    public function id(): string
    {
        return 'adherents.resume';
    }

    public function titre(): string
    {
        return 'adherents.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@adherents/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::VOIR;
    }

    public function ordre(): int
    {
        return 10;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        $jour = new \DateTimeImmutable('today');

        return $this->adhesions->compteurs($jour) + [
            'a_renouveler' => $this->adhesions->rechercher(['statut' => 'a_renouveler'], $jour, $this->reglages->seuilJours(), 1, 1)[1],
        ];
    }
}
