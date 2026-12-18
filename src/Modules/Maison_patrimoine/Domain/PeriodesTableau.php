<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Périodes du tableau de bord quotidien (SPECIFICATION §10.1) : aujourd'hui, hier, le mois en
 * cours jusqu'à aujourd'hui, et la même période un an plus tôt (du 1er au même quantième, ramené
 * au dernier jour du mois si besoin), pour comparer à durée égale.
 */
final class PeriodesTableau
{
    /** @return array{aujourdhui: array{0: string, 1: string}, hier: array{0: string, 1: string}, mois: array{0: string, 1: string}, an_passe: array{0: string, 1: string}} */
    public static function depuis(string $aujourdhui): array
    {
        $jour = new \DateTimeImmutable($aujourdhui);
        $hier = $jour->modify('-1 day')->format('Y-m-d');
        $debutMois = $jour->modify('first day of this month')->format('Y-m-d');
        $debutAnPasse = $jour->modify('first day of this month')->modify('-1 year');
        $finAnPasse = $debutAnPasse->setDate((int) $debutAnPasse->format('Y'), (int) $debutAnPasse->format('m'), min((int) $jour->format('d'), (int) $debutAnPasse->format('t')));

        return [
            'aujourdhui' => [$aujourdhui, $aujourdhui],
            'hier' => [$hier, $hier],
            'mois' => [$debutMois, $aujourdhui],
            'an_passe' => [$debutAnPasse->format('Y-m-d'), $finAnPasse->format('Y-m-d')],
        ];
    }

    /** Nombre de jours d'une période, bornes comprises. */
    public static function jours(string $du, string $au): int
    {
        return (int) (new \DateTimeImmutable($du))->diff(new \DateTimeImmutable($au))->days + 1;
    }
}
