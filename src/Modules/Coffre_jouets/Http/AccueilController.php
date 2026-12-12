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

/**
 * Page d'accueil de l'espace (SPECIFICATION §4.7) : coffres, nombre de jouets, derniers
 * jouets ajoutés (le tableau de bord des montants arrive avec JOU-04).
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
    ) {
        parent::__construct($policy, $photos, $jouets);
    }

    public function page(Request $requete): Response
    {
        $recents = $this->jouets->recents(8);

        return $this->vues->reponse('@coffre_jouets/accueil/page.html.twig', [
            'coffres' => $this->coffres->tous(),
            'recents' => $recents,
            'miniatures' => $this->miniatures($recents),
            'statuts' => $this->jouets->nombresParStatut(),
            'a_completer' => $this->jouets->nombreACompleter(),
            'famille' => $this->enfants->disponible(),
        ], $requete);
    }
}
