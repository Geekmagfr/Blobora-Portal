<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\Planning;
use Blobora\Modules\Sco\Service\Rappels;

/** Vues « Aujourd'hui », « Demain » (« Préparer le cartable ») et « Semaine » (SPECIFICATION §4.4). */
final class PlanningController extends ControleurSco
{
    /** Heure à partir de laquelle l'entrée de l'espace montre le lendemain. */
    public const HEURE_DEMAIN = 17;

    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly Planning $planning,
        private readonly Rappels $rappels,
        private readonly Policy $policy,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    /** Entrée de l'espace : « Aujourd'hui », puis « Demain » à partir de 17 h. */
    public function accueil(Request $requete): Response
    {
        return (int) (new \DateTimeImmutable())->format('G') >= self::HEURE_DEMAIN ? $this->demain($requete) : $this->aujourdhui($requete);
    }

    public function aujourdhui(Request $requete): Response
    {
        return $this->invitation($requete) ?? $this->jour($requete, new \DateTimeImmutable('today'), 'aujourdhui');
    }

    public function demain(Request $requete): Response
    {
        return $this->invitation($requete) ?? $this->jour($requete, new \DateTimeImmutable('tomorrow'), 'demain');
    }

    public function semaine(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $jour = self::dateSaisie($requete->query('date')) ?? new \DateTimeImmutable('today');
        $semaine = $this->planning->semaine($this->utilisateur($requete), $jour);
        $lundi = \Blobora\Modules\Sco\Domain\SemaineAlternee::lundi($jour);

        return $this->vues->reponse('@sco/planning/semaine.html.twig', ['vue' => 'semaine', 'enfants' => $semaine, 'lundi' => $lundi,
            'precedente' => $lundi->modify('-7 days')->format('Y-m-d'), 'suivante' => $lundi->modify('+7 days')->format('Y-m-d'),
            'peut_creer' => $this->policy->autorise($this->utilisateur($requete), Permissions::CREER)], $requete);
    }

    /** Préférence du compte : recevoir ou non le rappel de la veille. */
    public function rappel(Request $requete): Response
    {
        $compte = $this->utilisateur($requete);
        $coupe = '1' === $requete->post('couper');
        $this->rappels->couper($compte->id, $coupe);

        return $this->rediriger($requete, '/vie-scolaire/demain', $coupe ? 'sco.rappel.messages.coupe' : 'sco.rappel.messages.active');
    }

    private function jour(Request $requete, \DateTimeImmutable $jour, string $vue): Response
    {
        $compte = $this->utilisateur($requete);

        return $this->vues->reponse('@sco/planning/jour.html.twig', ['vue' => $vue, 'jour' => $jour, 'cartes' => $this->planning->jour($compte, $jour),
            'peut_creer' => $this->policy->autorise($compte, Permissions::CREER), 'rappel_coupe' => $this->rappels->estCoupe($compte->id),
            'aucun_enfant' => [] === $this->enfants->visibles($compte)], $requete);
    }
}
