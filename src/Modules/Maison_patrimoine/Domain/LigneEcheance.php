<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Une échéance d'un échéancier : montants en centimes, capital restant dû facultatif. */
final readonly class LigneEcheance
{
    public function __construct(
        public string $date,
        public int $capital = 0,
        public int $interets = 0,
        public int $assurance = 0,
        public ?int $restantDu = null,
        public ?int $numero = null,
    ) {
    }

    public function total(): int
    {
        return $this->capital + $this->interets + $this->assurance;
    }
}
