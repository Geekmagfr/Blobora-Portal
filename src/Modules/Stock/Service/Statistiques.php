<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Modules\Stock\Domain\Statistiques\Reemploi;
use PortailAsso\Modules\Stock\Infrastructure\StatistiquesDepot;

/** Statistiques simples d'une année (SPECIFICATION.md §20 ; décisions du 21/11/2026). */
final class Statistiques
{
    public function __construct(private readonly StatistiquesDepot $depot)
    {
    }

    /** @return list<int> */
    public function annees(): array
    {
        return $this->depot->annees((int) date('Y'));
    }

    /**
     * @return array{mois: list<array<string, mixed>>, total: array<string, mixed>, pieces: list<array<string, string>>}
     */
    public function annee(int $annee): array
    {
        $entrees = $this->depot->entrees($annee);
        $sorties = $this->depot->sorties($annee);
        $prets = $this->depot->prets($annee);
        $interventions = $this->depot->interventions($annee);
        $consommations = $this->depot->consommations($annee);

        $lignes = [];
        $typesAnnee = [];
        $centimesAnnee = 0;
        foreach (range(1, 12) as $m) {
            $types = $sorties[$m]['types'] ?? [];
            foreach ($types as $type => $n) {
                $typesAnnee[$type] = ($typesAnnee[$type] ?? 0) + $n;
            }
            $centimesAnnee += $sorties[$m]['centimes'] ?? 0;
            $lignes[] = self::ligne($m, $entrees[$m] ?? 0, $types, $sorties[$m]['centimes'] ?? 0, $prets[$m] ?? 0, $interventions[$m] ?? 0, $consommations[$m] ?? 0);
        }

        return [
            'mois' => $lignes,
            'total' => self::ligne(0, array_sum($entrees), $typesAnnee, $centimesAnnee, array_sum($prets), array_sum($interventions), array_sum($consommations)),
            'pieces' => $this->depot->piecesConsommees($annee),
        ];
    }

    /**
     * @param array<string, int> $types
     *
     * @return array<string, mixed>
     */
    private static function ligne(int $mois, int $entrees, array $types, int $centimes, int $prets, int $interventions, int $consommations): array
    {
        return [
            'mois' => $mois,
            'entrees' => $entrees,
            'sorties' => array_sum($types),
            'vendus' => $types['vendu'] ?? 0,
            'donnes' => $types['donne'] ?? 0,
            'autres_sorties' => array_sum($types) - ($types['vendu'] ?? 0) - ($types['donne'] ?? 0),
            'montant' => number_format($centimes / 100, 2, '.', ''),
            'reemploi' => Reemploi::taux($types),
            'prets' => $prets,
            'interventions' => $interventions,
            'consommations' => $consommations,
        ];
    }
}
