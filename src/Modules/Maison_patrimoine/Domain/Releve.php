<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Un relevé : date, valeur en millièmes (index ou consommation du jour), changement de compteur. */
final readonly class Releve
{
    public function __construct(
        public string $date,
        public int $valeur,
        public bool $changement = false,
    ) {
    }
}
