<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FiltresChantiers;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Permissions;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;

/** Tuile de l'accueil (SPECIFICATION §4.6) : chantiers en cours et prochain jalon, sans montant. */
final class TuileMaison implements WidgetInterface
{
    public function __construct(
        private readonly ChantierDepot $chantiers,
        private readonly JalonDepot $jalons,
    ) {
    }

    public function id(): string
    {
        return 'maison_patrimoine.chantiers';
    }

    public function titre(): string
    {
        return 'maison_patrimoine.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@maison_patrimoine/accueil/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function ordre(): int
    {
        return 15;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        return [
            'en_cours' => $this->chantiers->rechercher(FiltresChantiers::conditions(['etat' => EtatChantier::EnCours->value]), 1, 1)['total'],
            'prochain' => $this->jalons->prochain(Saisie::aujourdhui()->format('Y-m-d')),
        ];
    }
}
