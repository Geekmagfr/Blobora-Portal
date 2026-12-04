<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\AFaireAnonymisation;
use Blobora\Core\Service\AFaireEnvironnement;
use Blobora\Core\Service\AFaireMisesAJour;
use Blobora\Core\Service\Navigation;
use Psr\Log\LoggerInterface;

/**
 * Accueil du portail et tableaux de bord des espaces (SPECIFICATION.md §20,
 * ADR 0026). L'accueil réunit ce que déclarent les modules actifs — « À faire »,
 * actions rapides, tuiles — et l'activité récente du journal ; le tableau de
 * bord détaillé d'un module est la page d'arrivée de son espace. Une source ou
 * un widget en erreur est remplacé par un message ; le reste s'affiche.
 */
final class AccueilController extends ControleurAbstrait
{
    /** Éléments « À faire » au plus, par source et au total. */
    private const A_FAIRE_PAR_SOURCE = 3;

    private const A_FAIRE_TOTAL = 8;

    private const ACTIVITE = 6;

    public function __construct(
        private readonly Vues $vues,
        private readonly ModuleRegistry $modules,
        private readonly Policy $policy,
        private readonly Container $conteneur,
        private readonly Navigation $navigation,
        private readonly JournalLecteur $journal,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function index(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        [$aFaire, $aFaireTotal, $aFaireErreur] = $this->aFaire($utilisateur);

        return $this->vues->reponse('accueil.html.twig', [
            'date' => new \DateTimeImmutable('today'),
            'actions' => $this->navigation->actionsRapides($utilisateur),
            'a_faire' => $aFaire,
            'a_faire_total' => $aFaireTotal,
            'a_faire_erreur' => $aFaireErreur,
            'tuiles' => $this->blocs($utilisateur, $this->modules->tuiles($this->conteneur)),
            'activite' => $this->policy->autorise($utilisateur, PermissionsNoyau::JOURNAL_CONSULTER) ? $this->journal->recents(self::ACTIVITE) : null,
            'aucun_module' => [] === $this->modules->actifs(),
        ], $requete);
    }

    public function espace(Request $requete, string $id): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $blocs = $this->blocs($utilisateur, $this->modules->widgetsDe($id, $this->conteneur));
        if ([] === $blocs) {
            throw HttpException::introuvable();
        }
        $espace = null;
        foreach ($this->navigation->construire($utilisateur, $requete->chemin(), $id)['espaces'] as $candidat) {
            if ($candidat['id'] === $id) {
                $espace = $candidat;
            }
        }

        return $this->vues->reponse('espace.html.twig', ['espace' => $espace, 'widgets' => $blocs], $requete);
    }

    /** Ajouter (bouton « + » du téléphone) : les actions rapides, en grand. */
    public function ajouter(Request $requete): Response
    {
        return $this->vues->reponse('navigation/ajouter.html.twig', ['actions' => $this->navigation->actionsRapides($this->utilisateur($requete))], $requete);
    }

    /** Plus (téléphone) : toute la navigation et le compte, sans script. */
    public function menu(Request $requete): Response
    {
        return $this->vues->reponse('navigation/menu.html.twig', [], $requete);
    }

    /**
     * @param list<WidgetInterface> $widgets
     *
     * @return list<array{id: string, titre: string, gabarit: ?string, donnees: array<string, mixed>, erreur: bool}>
     */
    private function blocs(Utilisateur $utilisateur, array $widgets): array
    {
        $blocs = [];
        foreach ($widgets as $widget) {
            if (null !== $widget->permission() && !$this->policy->autorise($utilisateur, $widget->permission())) {
                continue;
            }
            try {
                $blocs[] = ['id' => $widget->id(), 'titre' => $widget->titre(), 'gabarit' => $widget->gabarit(), 'donnees' => $widget->donnees($utilisateur), 'erreur' => false];
            } catch (\Throwable $e) {
                $this->logger->error('Widget {widget} en erreur : {message}', ['widget' => $widget->id(), 'message' => $e->getMessage(), 'exception' => $e]);
                $blocs[] = ['id' => $widget->id(), 'titre' => $widget->titre(), 'gabarit' => null, 'donnees' => [], 'erreur' => true];
            }
        }

        return $blocs;
    }

    /** @return array{0: list<ElementAFaire>, 1: int, 2: bool} éléments affichés, nombre total, au moins une source en erreur */
    private function aFaire(Utilisateur $utilisateur): array
    {
        /** @var list<AFaireInterface> $sources */
        $sources = [$this->conteneur->get(AFaireEnvironnement::class), $this->conteneur->get(AFaireAnonymisation::class), $this->conteneur->get(AFaireMisesAJour::class), ...$this->modules->aFaire($this->conteneur)];
        $elements = [];
        $total = 0;
        $erreur = false;
        foreach ($sources as $source) {
            if (null !== $source->permission() && !$this->policy->autorise($utilisateur, $source->permission())) {
                continue;
            }
            try {
                $trouves = $source->elements($utilisateur);
            } catch (\Throwable $e) {
                $this->logger->error('Source « À faire » {source} en erreur : {message}', ['source' => $source->id(), 'message' => $e->getMessage(), 'exception' => $e]);
                $erreur = true;
                continue;
            }
            $total += \count($trouves);
            array_push($elements, ...\array_slice($trouves, 0, self::A_FAIRE_PAR_SOURCE));
        }
        // Tri stable par urgence : à urgence égale, l'ordre des espaces est gardé.
        $rangs = array_map(static fn (ElementAFaire $e): int => $e->urgence->rang(), $elements);
        array_multisort($rangs, \SORT_ASC, array_keys($elements), \SORT_ASC, $elements);

        return [\array_slice($elements, 0, self::A_FAIRE_TOTAL), $total, $erreur];
    }
}
