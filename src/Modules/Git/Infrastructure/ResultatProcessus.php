<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Infrastructure;

/** Sortie bornée d'un processus terminé dans les délais. */
final class ResultatProcessus
{
    public function __construct(
        public readonly int $codeSortie,
        public readonly string $sortie,
        public readonly string $erreurs,
        public readonly int $dureeMs,
    ) {
    }

    public function reussi(): bool
    {
        return 0 === $this->codeSortie;
    }
}
