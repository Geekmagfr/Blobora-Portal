<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\DemandeDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\PretDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\GestionRegroupements;

/**
 * Accueil de l'espace Garde-robe (Garde-Robe : page d'accueil et tableau de bord) :
 * recherche, raccourcis, chiffres, répartition par foyer, prêts en cours, demandes
 * reçues, derniers vêtements, ensembles et lots.
 */
final class AccueilController extends ControleurVestiaire
{
    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly VetementDepot $vetements,
        private readonly PretDepot $prets,
        private readonly DemandeDepot $demandes,
        private readonly RegroupementDepot $regroupements,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function page(Request $requete): Response
    {
        $foyer = $this->foyer($requete);
        $recents = $this->vetements->recents(8);
        $ensembles = $this->regroupements->liste(TypeRegroupement::Ensemble);
        $lots = $this->regroupements->liste(TypeRegroupement::Lot);

        return $this->vues->reponse('@vestiaire_enfants/accueil/page.html.twig', [
            'chiffres' => $this->vetements->chiffres(GestionPrets::aujourdhui()),
            'foyer' => $foyer,
            'foyers' => $this->annuaire(),
            'lots_prets' => \array_slice($this->prets->lotsActifs('tous', GestionPrets::aujourdhui()), 0, 6),
            'demandes' => null === $foyer ? [] : $this->demandes->recues($foyer, true, 10),
            'recents' => $recents,
            'miniatures' => $this->miniatures($recents),
            'ensembles' => $ensembles,
            'lots' => $lots,
            'miniatures_regroupements' => $this->miniatures([...$ensembles, ...$lots], GestionRegroupements::TYPE),
            'aujourdhui' => GestionPrets::aujourdhui(),
        ], $requete);
    }
}
