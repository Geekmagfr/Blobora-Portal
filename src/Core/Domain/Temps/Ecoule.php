<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Temps;

/**
 * Temps écoulé rédigé (« il y a 2 h », « hier ») : clé de traduction `core.temps.*` et paramètres.
 */
final class Ecoule
{
    /** @return array{0: string, 1: array<string, int|string>} */
    public static function depuis(\DateTimeImmutable $moment, \DateTimeImmutable $maintenant): array
    {
        $secondes = max(0, $maintenant->getTimestamp() - $moment->getTimestamp());

        return match (true) {
            $secondes < 60 => ['core.temps.a_l_instant', []],
            $secondes < 3600 => ['core.temps.minutes', ['nombre' => intdiv($secondes, 60)]],
            $secondes < 86400 => ['core.temps.heures', ['nombre' => intdiv($secondes, 3600)]],
            $secondes < 2 * 86400 => ['core.temps.hier', []],
            $secondes < 30 * 86400 => ['core.temps.jours', ['nombre' => intdiv($secondes, 86400)]],
            default => ['core.temps.le', ['date' => $moment->format('d/m/Y')]],
        };
    }
}
