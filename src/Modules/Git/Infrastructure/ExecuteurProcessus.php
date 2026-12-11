<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Infrastructure;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;

/**
 * Lance un programme de confiance sans shell et borne son exécution.
 *
 * - `proc_open` reçoit un tableau : binaire puis arguments séparés, jamais une ligne de commande ;
 * - environnement entièrement fourni par l'appelant (rien n'est hérité du processus PHP) ;
 * - entrée standard fermée dès le démarrage ;
 * - sorties lues sans blocage et plafonnées : au-delà, le processus est tué ;
 * - délai strict : au-delà, le processus est tué, y compris s'il a fermé
 *   ses sorties sans se terminer.
 */
final class ExecuteurProcessus
{
    private const TAILLE_BLOC = 8192;

    /** Intervalle de surveillance d'un processus qui a fermé ses sorties (microsecondes). */
    private const ATTENTE_FIN = 10_000;

    public function __construct(
        private readonly int $delaiSecondes,
        private readonly int $maxSortie,
        private readonly int $maxErreurs,
    ) {
    }

    /**
     * @param non-empty-list<string> $commande binaire absolu puis arguments
     * @param array<string, string> $environnement environnement complet du processus
     *
     * @throws ErreurGit OPERATION_TIMEOUT, OUTPUT_LIMIT_EXCEEDED ou GIT_UNAVAILABLE
     */
    public function executer(array $commande, string $repertoire, array $environnement): ResultatProcessus
    {
        if (!str_starts_with($commande[0], '/') || !is_file($commande[0]) || !is_executable($commande[0])) {
            throw new ErreurGit(CodeErreurGit::GitIndisponible);
        }

        $debut = hrtime(true);
        $echeance = $debut + $this->delaiSecondes * 1_000_000_000;
        $tubes = [];
        $processus = @proc_open(
            $commande,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $tubes,
            $repertoire,
            $environnement,
        );
        if (!\is_resource($processus)) {
            throw new ErreurGit(CodeErreurGit::GitIndisponible);
        }

        fclose($tubes[0]);
        /** @var array<int, resource> $ouverts */
        $ouverts = [1 => $tubes[1], 2 => $tubes[2]];
        foreach ($ouverts as $flux) {
            stream_set_blocking($flux, false);
        }
        $sorties = [1 => '', 2 => ''];
        $plafonds = [1 => $this->maxSortie, 2 => $this->maxErreurs];

        while ([] !== $ouverts) {
            $reste = $echeance - hrtime(true);
            if ($reste <= 0) {
                self::arreter($processus, $ouverts);
                throw new ErreurGit(CodeErreurGit::DelaiDepasse);
            }
            $lecture = array_values($ouverts);
            $ecriture = null;
            $exception = null;
            $prets = @stream_select($lecture, $ecriture, $exception, intdiv($reste, 1_000_000_000), intdiv($reste % 1_000_000_000, 1000));
            if (false === $prets) {
                self::arreter($processus, $ouverts);
                throw new ErreurGit(CodeErreurGit::EchecGit);
            }
            foreach ($lecture as $flux) {
                $canal = array_search($flux, $ouverts, true);
                if (false === $canal) {
                    continue;
                }
                $bloc = fread($flux, self::TAILLE_BLOC);
                if (false === $bloc || '' === $bloc) {
                    if (feof($flux)) {
                        fclose($flux);
                        unset($ouverts[$canal]);
                    }
                    continue;
                }
                $sorties[$canal] .= $bloc;
                if (\strlen($sorties[$canal]) > $plafonds[$canal]) {
                    self::arreter($processus, $ouverts);
                    throw new ErreurGit(CodeErreurGit::SortieTropVolumineuse, null, ['stream' => 1 === $canal ? 'stdout' : 'stderr']);
                }
            }
        }

        $code = self::attendreFin($processus, $echeance);

        return new ResultatProcessus($code, $sorties[1], $sorties[2], intdiv(hrtime(true) - $debut, 1_000_000));
    }

    /**
     * Attend la fin d'un processus dont les sorties sont closes, sans dépasser l'échéance :
     * proc_close() seul attendrait sans limite.
     *
     * @param resource $processus
     *
     * @throws ErreurGit OPERATION_TIMEOUT
     */
    private static function attendreFin($processus, int $echeance): int
    {
        while (true) {
            $etat = proc_get_status($processus);
            if (!$etat['running']) {
                // Le code n'est lu qu'une fois : proc_close() rendrait ensuite -1.
                $code = $etat['signaled'] ? 128 + $etat['termsig'] : $etat['exitcode'];
                proc_close($processus);

                return $code;
            }
            if (hrtime(true) >= $echeance) {
                self::arreter($processus, []);
                throw new ErreurGit(CodeErreurGit::DelaiDepasse);
            }
            usleep(self::ATTENTE_FIN);
        }
    }

    /**
     * @param resource $processus
     * @param array<int, resource> $ouverts
     */
    private static function arreter($processus, array $ouverts): void
    {
        proc_terminate($processus, 9);
        foreach ($ouverts as $flux) {
            fclose($flux);
        }
        proc_close($processus);
    }
}
