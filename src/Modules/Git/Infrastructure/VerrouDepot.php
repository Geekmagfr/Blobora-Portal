<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Infrastructure;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;

/**
 * Verrou applicatif par dépôt (GIT-01C, spécification §5).
 *
 * Un fichier par identifiant logique, dans un dossier du portail situé hors du
 * dépôt et de la racine Web (`var/git/verrous/`). Les lectures prennent un verrou
 * partagé : elles se croisent sans s'attendre, puisque Git y est lancé avec
 * `--no-optional-locks` et n'écrit rien dans le dépôt. Les opérations avec effets
 * de GIT-02 prendront le verrou exclusif, qui attend la fin des lectures et les
 * bloque pendant qu'il est tenu.
 *
 * L'attente est bornée : au-delà, l'opération est refusée avec OPERATION_TIMEOUT
 * (`details.reason = repository_locked`), code réessayable du contrat v1.
 */
final class VerrouDepot
{
    /** Pause entre deux tentatives, en microsecondes. */
    private const PAUSE = 20_000;

    public function __construct(
        private readonly string $dossier,
        private readonly int $attenteMaxMs = 3_000,
    ) {
    }

    /**
     * Exécute $travail sous verrou partagé (lecture).
     *
     * @template T
     *
     * @param callable(): T $travail
     *
     * @return T
     *
     * @throws ErreurGit dépôt verrouillé au-delà du délai d'attente
     */
    public function enLecture(string $depot, callable $travail): mixed
    {
        return $this->sous($depot, \LOCK_SH, $travail);
    }

    /**
     * Exécute $travail sous verrou exclusif (opérations avec effets, GIT-02).
     *
     * @template T
     *
     * @param callable(): T $travail
     *
     * @return T
     *
     * @throws ErreurGit dépôt verrouillé au-delà du délai d'attente
     */
    public function enEcriture(string $depot, callable $travail): mixed
    {
        return $this->sous($depot, \LOCK_EX, $travail);
    }

    /**
     * @template T
     *
     * @param callable(): T $travail
     *
     * @return T
     */
    private function sous(string $depot, int $mode, callable $travail): mixed
    {
        $fichier = $this->ouvrir($depot);
        try {
            $echeance = hrtime(true) + $this->attenteMaxMs * 1_000_000;
            while (!flock($fichier, $mode | \LOCK_NB)) {
                if (hrtime(true) >= $echeance) {
                    throw new ErreurGit(CodeErreurGit::DelaiDepasse, null, ['reason' => 'repository_locked']);
                }
                usleep(self::PAUSE);
            }
            try {
                return $travail();
            } finally {
                flock($fichier, \LOCK_UN);
            }
        } finally {
            fclose($fichier);
        }
    }

    /** @return resource */
    private function ouvrir(string $depot)
    {
        // L'identifiant vient de la configuration de confiance ; on le revérifie : il devient un nom de fichier.
        if (1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/', $depot) || str_contains($depot, '..')) {
            throw new ErreurGit(CodeErreurGit::RequeteInvalide);
        }
        if (!is_dir($this->dossier) && !@mkdir($this->dossier, 0o700, true) && !is_dir($this->dossier)) {
            throw new ErreurGit(CodeErreurGit::EchecGit, null, ['reason' => 'lock_unavailable']);
        }
        $fichier = @fopen($this->dossier.'/'.$depot.'.lock', 'c');
        if (false === $fichier) {
            throw new ErreurGit(CodeErreurGit::EchecGit, null, ['reason' => 'lock_unavailable']);
        }

        return $fichier;
    }
}
