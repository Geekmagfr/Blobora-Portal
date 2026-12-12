<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Modules\Famille\Permissions;
use Blobora\Modules\Famille\Service\ReferentielFamille;

/** Tuile de l'accueil : les enfants visibles, avec leur âge. */
final class TuileFamille implements WidgetInterface
{
    public function __construct(private readonly ReferentielFamille $referentiel)
    {
    }

    public function id(): string
    {
        return 'famille.enfants';
    }

    public function titre(): string
    {
        return 'famille.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@famille/accueil/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function ordre(): int
    {
        return 12;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        $aujourdhui = new \DateTimeImmutable('today');
        $enfants = [];
        foreach ($this->referentiel->visibles($utilisateur) as $e) {
            $enfants[] = ['id' => $e->id, 'prenom' => $e->prenom, 'couleur' => $e->couleur, 'photo' => $e->photo, 'age' => $e->age($aujourdhui)];
        }

        return ['enfants' => $enfants];
    }
}
