<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Réglages valables un par un, mais qui ne donnent pas un ouvrage constructible. */
final class PlanImpossible extends \DomainException
{
    /**
     * @param string $motif suffixe de `maison_patrimoine.cahier.impossible.*`
     * @param array<string, scalar> $parametres
     */
    public function __construct(public readonly string $motif, public readonly string $champ, public readonly array $parametres = [])
    {
        parent::__construct($motif);
    }
}
