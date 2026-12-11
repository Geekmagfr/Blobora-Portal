<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Service;

use Blobora\Modules\Git\Domain\AnalyseurSortieGit;
use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;
use Blobora\Modules\Git\Domain\OperationGit;
use Blobora\Modules\Git\Domain\ReponseGit;
use Blobora\Modules\Git\Domain\RequeteGit;
use Blobora\Modules\Git\Infrastructure\ConfigurationGit;
use Blobora\Modules\Git\Infrastructure\DepotAutorise;
use Blobora\Modules\Git\Infrastructure\ExecuteurGit;

/**
 * Opérations de lecture du contrat Git Core v1 (GIT-01B).
 *
 * Chaque opération a sa table blanche d'arguments : aucune valeur venant de la
 * requête n'atteint la ligne de commande, hormis la limite d'historique, entier
 * borné puis formaté par le service. Le dépôt est désigné par son identifiant
 * logique et résolu par DepotAutorise avant tout processus.
 *
 * La permission, l'audit et le verrou par dépôt sont posés par l'appelant
 * (contrôleur de GIT-01C) avant d'appeler ce service.
 */
final class ConsultationGit
{
    /** Nombre maximal de branches renvoyées. */
    public const MAX_BRANCHES = 500;

    /** Nombre de commits renvoyés quand la requête ne précise pas de limite. */
    public const HISTORIQUE_PAR_DEFAUT = 20;

    public function __construct(
        private readonly ConfigurationGit $configuration,
        private readonly DepotAutorise $depots,
        private readonly ExecuteurGit $git,
    ) {
    }

    /**
     * Traite une requête décodée du contrat (tableau non fiable) ; ne lève jamais.
     *
     * @param array<mixed> $donnees
     */
    public function traiterTableau(array $donnees): ReponseGit
    {
        $debut = hrtime(true);
        try {
            $requete = RequeteGit::depuisTableau($donnees);
        } catch (ErreurGit $erreur) {
            $operation = $donnees['operation'] ?? '';
            $depot = $donnees['repository_id'] ?? null;

            return ReponseGit::echec(
                RequeteGit::identifiantSur($donnees['request_id'] ?? null),
                \is_string($operation) && 1 === preg_match('/^[a-z._]{1,80}$/', $operation) ? $operation : 'unknown',
                \is_string($depot) && 1 === preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/', $depot) ? $depot : null,
                $erreur,
                self::dureeMs($debut),
            );
        }

        return $this->traiter($requete);
    }

    /** Traite une requête validée ; ne lève jamais, toute erreur devient une réponse. */
    public function traiter(RequeteGit $requete): ReponseGit
    {
        $debut = hrtime(true);
        try {
            if (!$requete->operation->disponible()) {
                throw new ErreurGit(CodeErreurGit::OperationNonPriseEnCharge);
            }
            [$resultat, $avertissement] = $this->executer($requete);

            return ReponseGit::succes($requete, $resultat, self::dureeMs($debut), $avertissement);
        } catch (ErreurGit $erreur) {
            return ReponseGit::echec($requete->identifiant, $requete->operation->value, $requete->depot, $erreur, self::dureeMs($debut));
        }
    }

    /**
     * @return array{0: array<string, mixed>, 1: bool} résultat et présence d'un avertissement
     *
     * @throws ErreurGit
     */
    private function executer(RequeteGit $requete): array
    {
        if (OperationGit::ListerDepots === $requete->operation) {
            return [$this->listerDepots(), false];
        }

        $id = (string) $requete->depot;
        if (!\array_key_exists($id, $this->configuration->depots())) {
            throw new ErreurGit(CodeErreurGit::DepotIntrouvable);
        }
        $chemin = $this->depots->resoudre($id);
        $limites = $this->configuration->execution();

        switch ($requete->operation) {
            case OperationGit::InspecterDepot:
                $sortie = $this->git->executer($id, $chemin, ['status', '--porcelain=v2', '--branch', '--untracked-files=normal', '--ignore-submodules=all', '-z'])->sortie;

                return [AnalyseurSortieGit::statut($sortie), false];

            case OperationGit::ListerBranches:
                $sortie = $this->git->executer($id, $chemin, [
                    'for-each-ref',
                    '--count='.(self::MAX_BRANCHES + 1),
                    '--sort=refname',
                    '--format=%(refname)%00%(objectname)%00%(upstream)%00%(HEAD)',
                    'refs/heads/',
                ])->sortie;
                $resultat = AnalyseurSortieGit::branches($sortie, self::MAX_BRANCHES);

                return [$resultat, $resultat['truncated']];

            case OperationGit::ListerHistorique:
                $limite = min($requete->limite ?? self::HISTORIQUE_PAR_DEFAUT, $limites['max_history_entries']);
                if (!$this->aDesCommits($id, $chemin)) {
                    return [['commits' => [], 'has_more' => false], false];
                }
                $sortie = $this->git->executer($id, $chemin, [
                    'log',
                    '--no-color',
                    '--no-decorate',
                    '--no-show-signature',
                    '--max-count='.($limite + 1),
                    '--format=%H%x00%an%x00%aI%x00%s%x00',
                    'HEAD',
                    '--',
                ])->sortie;

                return [AnalyseurSortieGit::historique($sortie, $limite), false];

            case OperationGit::ResumerDifferences:
                if (!$this->aDesCommits($id, $chemin)) {
                    return [['base' => null, 'files' => [], 'totals' => ['files' => 0, 'added' => 0, 'deleted' => 0], 'truncated' => false], false];
                }
                $sortie = $this->git->executer($id, $chemin, [
                    'diff',
                    '--numstat',
                    '-z',
                    '--no-renames',
                    '--no-ext-diff',
                    '--no-textconv',
                    '--no-color',
                    '--ignore-submodules=all',
                    'HEAD',
                    '--',
                ])->sortie;
                $resultat = ['base' => 'HEAD'] + AnalyseurSortieGit::differences($sortie, $limites['max_diff_files']);

                return [$resultat, $resultat['truncated']];

            default:
                throw new ErreurGit(CodeErreurGit::OperationNonPriseEnCharge);
        }
    }

    /**
     * Liste les dépôts déclarés et leur disponibilité, sans lancer Git ni exposer de chemin.
     *
     * @return array{repositories: list<array{repository_id: string, available: bool, error_code: ?string}>}
     */
    private function listerDepots(): array
    {
        $depots = [];
        foreach (array_keys($this->configuration->depots()) as $id) {
            try {
                $this->depots->resoudre($id);
                $depots[] = ['repository_id' => $id, 'available' => true, 'error_code' => null];
            } catch (ErreurGit $erreur) {
                $depots[] = ['repository_id' => $id, 'available' => false, 'error_code' => $erreur->codeErreur()->value];
            }
        }

        return ['repositories' => $depots];
    }

    /** Un dépôt sans aucun commit n'a ni historique ni base de comparaison. */
    private function aDesCommits(string $id, string $chemin): bool
    {
        return $this->git->executer($id, $chemin, ['rev-parse', '--verify', '--quiet', 'HEAD^{commit}'], true)->reussi();
    }

    private static function dureeMs(int $debut): int
    {
        return intdiv(hrtime(true) - $debut, 1_000_000);
    }
}
