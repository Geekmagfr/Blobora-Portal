<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\Planning;
use Blobora\Modules\Sco\Service\Saisie;

/** Tuile de l'accueil (SPECIFICATION §4.6) : par enfant, heures du jour, signalements et fournitures du lendemain. */
final class TuileSco implements WidgetInterface
{
    public function __construct(private readonly Planning $planning)
    {
    }

    public function id(): string
    {
        return 'sco.jour';
    }

    public function titre(): string
    {
        return 'sco.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@sco/accueil/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function ordre(): int
    {
        return 14;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        $aujourdhui = Saisie::aujourdhui();
        $demain = [];
        foreach ($this->planning->jour($utilisateur, $aujourdhui->modify('+1 day')) as $carte) {
            $demain[$carte['enfant']->id] = $carte;
        }
        $cartes = [];
        foreach ($this->planning->jour($utilisateur, $aujourdhui) as $carte) {
            if ($carte['inscrit'] || ($demain[$carte['enfant']->id]['inscrit'] ?? false)) {
                $cartes[] = ['aujourdhui' => $carte, 'demain' => $demain[$carte['enfant']->id] ?? null];
            }
        }

        return ['cartes' => $cartes];
    }
}
