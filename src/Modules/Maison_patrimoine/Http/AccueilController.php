<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;
use Blobora\Modules\Maison_patrimoine\Domain\EtatJalon;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FiltresChantiers;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PhotoChantierDepot;
use Blobora\Modules\Maison_patrimoine\Service\GestionChantiers;
use Blobora\Modules\Maison_patrimoine\Service\GestionCouts;
use Blobora\Modules\Maison_patrimoine\Service\GestionJalons;
use Blobora\Modules\Maison_patrimoine\Service\PresentationCouts;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;
use Blobora\Modules\Maison_patrimoine\Service\SuiviEquipements;

/** Espace « Maison & Patrimoine » (SPECIFICATION §4.6). */
final class AccueilController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly JalonDepot $jalons,
        private readonly PhotoChantierDepot $photos,
        private readonly PhotoService $service,
        private readonly GestionCouts $couts,
        private readonly SuiviEquipements $suivi,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function page(Request $requete): Response
    {
        $jour = Saisie::aujourdhui();
        $enCours = $this->chantiers->tous(FiltresChantiers::conditions(['etat' => EtatChantier::EnCours->value]));
        $ids = array_map(static fn (array $c): int => (int) $c['id'], $enCours);
        $recentes = [];
        foreach ($this->photos->recentes(6) as $p) {
            $photo = $this->service->photo((int) $p['photo_id']);
            if (null !== $photo) {
                $recentes[] = $p + ['uuid' => $photo->uuid];
            }
        }

        return $this->vues->reponse('@maison_patrimoine/accueil/page.html.twig', [
            'chantiers' => $enCours,
            'avancements' => array_map(GestionJalons::avancement(...), $this->jalons->desChantiers($ids)),
            'principales' => $this->service->principales(GestionChantiers::TYPE, $ids),
            'jalons' => GestionJalons::avecEtat($this->jalons->prevusJusquAu($jour->modify('+'.EtatJalon::JOURS_PROCHES.' days')->format('Y-m-d'))),
            'a_prevoir' => $this->suivi->aPrevoir(),
            'photos' => $recentes,
            'total' => $this->finances($requete) ? PresentationCouts::bilan($this->couts->consolider($this->chantiers->tous())['total']) : null,
        ], $requete);
    }
}
