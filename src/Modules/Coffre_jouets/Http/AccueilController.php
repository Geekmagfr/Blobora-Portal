<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\PretDepot;
use Blobora\Modules\Coffre_jouets\Permissions;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;

/**
 * Page d'accueil de l'espace (SPECIFICATION §4.7) : coffres, nombre de jouets, derniers
 * jouets ajoutés ; pour qui voit les montants, le tableau de bord (§4.6) à la place.
 */
final class AccueilController extends ControleurCoffre
{
    public function __construct(
        Policy $policy,
        PhotoService $photos,
        JouetDepot $jouets,
        private readonly Vues $vues,
        private readonly CoffreDepot $coffres,
        private readonly EnfantsInterface $enfants,
        private readonly TableauController $tableau,
        private readonly PretDepot $prets,
    ) {
        parent::__construct($policy, $photos, $jouets);
    }

    public function page(Request $requete): Response
    {
        if ($this->montants($requete)) {
            return $this->tableau->rendu($requete);
        }
        $recents = $this->jouets->recents(8);

        return $this->vues->reponse('@coffre_jouets/accueil/page.html.twig', [
            'coffres' => $this->coffres->tous(),
            'recents' => $recents,
            'retards' => $this->policy->autorise($this->utilisateur($requete), Permissions::PRETER) ? $this->prets->nombreEnRetard(GestionJouets::aujourdhui()->format('Y-m-d')) : 0,
            'miniatures' => $this->miniatures($recents),
            'statuts' => $this->jouets->nombresParStatut(),
            'a_completer' => $this->jouets->nombreACompleter(),
            'famille' => $this->enfants->disponible(),
        ], $requete);
    }
}
