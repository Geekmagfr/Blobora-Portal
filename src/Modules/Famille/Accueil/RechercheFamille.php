<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\RechercheInterface;
use Blobora\Core\Kernel\Module\ResultatRecherche;
use Blobora\Modules\Famille\Permissions;
use Blobora\Modules\Famille\Service\ReferentielFamille;

/** Recherche globale : prénom, parmi les enfants visibles du compte (archivés compris). */
final class RechercheFamille implements RechercheInterface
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
        return 'famille.navigation.enfants';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        $cherche = mb_strtolower(trim($texte));
        $resultats = [];
        foreach ($this->referentiel->visibles($utilisateur, true) as $e) {
            if ('' !== $cherche && str_contains(mb_strtolower($e->prenom), $cherche)) {
                $resultats[] = new ResultatRecherche($e->prenom, '', '/famille/enfants/'.$e->id, mb_strtolower($e->prenom) === $cherche);
                if (\count($resultats) >= $limite) {
                    break;
                }
            }
        }

        return $resultats;
    }
}
