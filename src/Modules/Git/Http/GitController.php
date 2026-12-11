<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Http;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Http\ContexteSession;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\OperationGit;
use Blobora\Modules\Git\Domain\RequeteGit;
use Blobora\Modules\Git\Service\AccesGit;

/**
 * Pages de consultation des dépôts (GIT-01C), en lecture seule.
 *
 * La route exige déjà git.consulter (ou git.diagnostiquer) ; AccesGit le revérifie
 * avant de lancer quoi que ce soit. Le navigateur ne choisit que l'identifiant
 * logique du dépôt (contraint par la route) et un onglet parmi une liste fermée.
 */
final class GitController
{
    /** Onglet => opération de lecture correspondante. */
    public const VUES = [
        'etat' => OperationGit::InspecterDepot,
        'branches' => OperationGit::ListerBranches,
        'historique' => OperationGit::ListerHistorique,
        'modifications' => OperationGit::ResumerDifferences,
    ];

    /** Identifiant logique accepté dans l'adresse (format de ConfigurationGit). */
    public const MOTIF_DEPOT = '[a-z][a-z0-9_-]{1,63}';

    public function __construct(
        private readonly Vues $vues,
        private readonly AccesGit $acces,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $reponse = $this->acces->consulter($this->utilisateur($requete), RequeteGit::nouvelle(OperationGit::ListerDepots));

        return $this->vues->reponse('@git/liste.html.twig', [
            'reponse' => $reponse->versTableau(),
        ], $requete);
    }

    public function depot(Request $requete, string $depot): Response
    {
        $vue = $requete->query('vue');
        $vue = \is_string($vue) && isset(self::VUES[$vue]) ? $vue : 'etat';
        $reponse = $this->acces->consulter($this->utilisateur($requete), RequeteGit::nouvelle(self::VUES[$vue], $depot));
        $statut = match ($reponse->codeErreur()) {
            CodeErreurGit::DepotIntrouvable => 404,
            CodeErreurGit::OperationInterdite => 403,
            default => 200,
        };

        return $this->vues->reponse('@git/depot.html.twig', [
            'depot' => $depot,
            'vue' => $vue,
            'vues' => array_keys(self::VUES),
            'reponse' => $reponse->versTableau(),
        ], $requete, $statut);
    }

    public function diagnostic(Request $requete): Response
    {
        $diagnostic = $this->acces->diagnostiquer($this->utilisateur($requete));

        return $this->vues->reponse('@git/diagnostic.html.twig', [
            'reponse' => $diagnostic['reponse']->versTableau(),
            'configuration' => $diagnostic['configuration'],
        ], $requete, CodeErreurGit::OperationInterdite === $diagnostic['reponse']->codeErreur() ? 403 : 200);
    }

    private function utilisateur(Request $requete): ?Utilisateur
    {
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);

        return $contexte instanceof ContexteSession ? $contexte->utilisateur() : null;
    }
}
