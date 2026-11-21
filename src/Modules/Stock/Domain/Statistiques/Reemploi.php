<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Statistiques;

/**
 * Taux de réemploi (décision du 21/11/2026) : parmi les objets sortis sur la
 * période, part de ceux qui ont été vendus ou donnés. Détruits, perdus ou volés,
 * transférés et rendus au propriétaire comptent dans les sorties, pas dans le réemploi.
 */
final class Reemploi
{
    public const TYPES_REEMPLOI = ['vendu', 'donne'];

    /**
     * @param array<string, int> $sortiesParType code du type de sortie => nombre
     *
     * @return ?float pourcentage (0 à 100, une décimale), null sans sortie
     */
    public static function taux(array $sortiesParType): ?float
    {
        $sorties = array_sum($sortiesParType);
        if (0 === $sorties) {
            return null;
        }
        $reemploi = 0;
        foreach (self::TYPES_REEMPLOI as $type) {
            $reemploi += $sortiesParType[$type] ?? 0;
        }

        return round(100 * $reemploi / $sorties, 1);
    }
}
