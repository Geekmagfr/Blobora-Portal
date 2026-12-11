<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Infrastructure;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;

/**
 * Exécute le binaire Git de confiance dans un dépôt déjà résolu.
 *
 * Les arguments viennent uniquement des tables blanches de ConsultationGit.
 * Chaque appel désactive ce qui pourrait lancer un programme ou écrire sans
 * nécessité : pager, hooks, fsmonitor, verrous facultatifs, configuration
 * système et globale. L'environnement est reconstruit de zéro : aucune
 * variable du processus PHP (secrets, GIT_DIR…) n'est transmise.
 *
 * Git 2.32 ou plus récent est requis (GIT_CONFIG_GLOBAL).
 */
final class ExecuteurGit
{
    /** Options globales placées avant la sous-commande, pour tous les appels. */
    private const OPTIONS_SURETE = [
        '--no-pager',
        '--no-optional-locks',
        '-c', 'core.pager=cat',
        '-c', 'core.fsmonitor=false',
        '-c', 'core.hooksPath=/dev/null',
        '-c', 'core.quotePath=false',
        '-c', 'core.untrackedCache=false',
        '-c', 'color.ui=false',
        '-c', 'log.showSignature=false',
        '-c', 'gc.auto=0',
        '-c', 'maintenance.auto=false',
        '-c', 'protocol.allow=never',
    ];

    private readonly ExecuteurProcessus $processus;

    public function __construct(private readonly ConfigurationGit $configuration, ?ExecuteurProcessus $processus = null)
    {
        $limites = $configuration->execution();
        $this->processus = $processus ?? new ExecuteurProcessus(
            $limites['timeout_seconds'],
            $limites['max_stdout_bytes'],
            $limites['max_stderr_bytes'],
        );
    }

    /**
     * @param string $idDepot identifiant logique déjà validé
     * @param string $depot chemin canonique rendu par DepotAutorise
     * @param list<string> $arguments sous-commande et arguments issus d'une table blanche
     * @param bool $tolererEchec rendre le résultat même si Git sort en erreur (test d'existence)
     *
     * @throws ErreurGit
     */
    public function executer(string $idDepot, string $depot, array $arguments, bool $tolererEchec = false): ResultatProcessus
    {
        $commande = [$this->configuration->binaireGit(), ...self::OPTIONS_SURETE];
        if ($this->configuration->accepteAutreProprietaire($idDepot)) {
            $commande[] = '-c';
            $commande[] = 'safe.directory='.$depot;
        }

        $resultat = $this->processus->executer([...$commande, ...$arguments], $depot, self::environnement($depot));
        if ($resultat->reussi() || ($tolererEchec && !str_contains(strtolower($resultat->erreurs), 'dubious ownership'))) {
            return $resultat;
        }

        throw self::classer($resultat);
    }

    /**
     * Environnement complet transmis à Git.
     *
     * @return array<string, string>
     */
    public static function environnement(string $depot): array
    {
        return [
            'PATH' => '/usr/bin:/bin',
            'HOME' => sys_get_temp_dir(),
            'LANG' => 'C',
            'LC_ALL' => 'C',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_OPTIONAL_LOCKS' => '0',
            'GIT_PAGER' => 'cat',
            'PAGER' => 'cat',
            'GIT_CEILING_DIRECTORIES' => \dirname($depot),
        ];
    }

    /** Traduit un échec de Git en code stable, sans jamais reprendre sa sortie. */
    private static function classer(ResultatProcessus $resultat): ErreurGit
    {
        $erreurs = strtolower($resultat->erreurs);
        if (str_contains($erreurs, 'dubious ownership')) {
            return new ErreurGit(CodeErreurGit::EchecGit, null, ['reason' => 'repository_owner_mismatch']);
        }
        if (str_contains($erreurs, 'not a git repository')) {
            return new ErreurGit(CodeErreurGit::DepotNonGit);
        }

        return new ErreurGit(CodeErreurGit::EchecGit, null, ['exit_code' => $resultat->codeSortie]);
    }
}
