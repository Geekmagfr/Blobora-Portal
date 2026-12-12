<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Règles de calcul du tableau de bord (SPECIFICATION §4.6.2), sans base de données.
 *
 * Une ligne décrit un jouet hors corbeille :
 * id, coffre (int), prix et indicatif (centimes ou null), mode ('neuf' | 'occasion' | null),
 * occasion (code de la valeur de liste ou null), date (AAAA-MM-JJ ou null), possession (bool),
 * direct (achat direct, bool), proches (list<array{id: int, part: ?int}>).
 *
 * Montants en centimes, pourcentages arrondis à l'unité.
 *
 * @phpstan-type Ligne array{id: int, coffre: int, prix: ?int, indicatif: ?int, mode: ?string, occasion: ?string, date: ?string, possession: bool, direct: bool, proches: list<array{id: int, part: ?int}>}
 * @phpstan-type Mesures array{montant: int, indicatif: int, nombre: int}
 * @phpstan-type Contribution array{montant: int, indicatif: int, nombre: int, coffres: array<int, Mesures>}
 */
final class Statistiques
{
    public const OCCASIONS = ['noel', 'anniversaire', 'autres', 'hors'];

    public const MODES = ['neuf', 'occasion', 'inconnu'];

    public const DIRECT = 'direct';

    public const INCONNUE = 'inconnue';

    /** Groupe d'occasion du tableau de bord (§4.6.1). */
    public static function groupeOccasion(?string $code): string
    {
        return match ($code) {
            'noel' => 'noel',
            'anniversaire' => 'anniversaire',
            null, '', 'sans_occasion' => 'hors',
            default => 'autres',
        };
    }

    /**
     * Applique les critères à cocher. Un critère vide ne filtre pas.
     *
     * @param list<Ligne> $lignes
     * @param array{coffres?: list<int>, annees?: list<string>, occasions?: list<string>, modes?: list<string>, tous?: bool} $c
     *
     * @return list<Ligne>
     */
    public static function filtrer(array $lignes, array $c): array
    {
        return array_values(array_filter($lignes, static function (array $l) use ($c): bool {
            if (!($c['tous'] ?? false) && !$l['possession']) {
                return false;
            }
            if ([] !== ($c['coffres'] ?? []) && !\in_array($l['coffre'], $c['coffres'], true)) {
                return false;
            }
            $annee = null === $l['date'] ? self::INCONNUE : substr($l['date'], 0, 4);
            if ([] !== ($c['annees'] ?? []) && !\in_array($annee, $c['annees'], true)) {
                return false;
            }
            if ([] !== ($c['occasions'] ?? []) && !\in_array(self::groupeOccasion($l['occasion']), $c['occasions'], true)) {
                return false;
            }

            return [] === ($c['modes'] ?? []) || \in_array($l['mode'] ?? 'inconnu', $c['modes'], true);
        }));
    }

    /**
     * Bandeau du haut (§4.6.3).
     *
     * @param list<Ligne> $lignes
     *
     * @return array{nombre: int, depense: int, sans_prix: int, indicatif: int, sans_indicatif: int, ecart: ?int, remise: ?int, comparables: int}
     */
    public static function indicateurs(array $lignes): array
    {
        $r = ['nombre' => \count($lignes), 'depense' => 0, 'sans_prix' => 0, 'indicatif' => 0, 'sans_indicatif' => 0, 'ecart' => null, 'remise' => null, 'comparables' => 0];
        $sommeIndicatifs = 0;
        $sommePrix = 0;
        foreach ($lignes as $l) {
            null === $l['prix'] ? ++$r['sans_prix'] : $r['depense'] += $l['prix'];
            null === $l['indicatif'] ? ++$r['sans_indicatif'] : $r['indicatif'] += $l['indicatif'];
            if (null !== $l['prix'] && null !== $l['indicatif']) {
                ++$r['comparables'];
                $sommeIndicatifs += $l['indicatif'];
                $sommePrix += $l['prix'];
            }
        }
        if ($r['comparables'] > 0) {
            $r['ecart'] = $sommeIndicatifs - $sommePrix;
            $r['remise'] = $sommeIndicatifs > 0 ? (int) round($r['ecart'] * 100 / $sommeIndicatifs) : null;
        }

        return $r;
    }

    /**
     * Contribution de chaque proche (clé = identifiant du tiers), de l'achat direct
     * et de l'origine inconnue, au total et par coffre. Le montant d'un proche est la
     * somme de ses parts ; sa valeur indicative, le prix indicatif partagé à parts
     * égales ; un jouet compte pour 1 chez chacun de ses proches.
     *
     * @param list<Ligne> $lignes
     *
     * @return array<int|string, Contribution>
     */
    public static function contributions(array $lignes): array
    {
        $r = [];
        $ajouter = static function (int|string $cle, int $coffre, int $montant, int $indicatif) use (&$r): void {
            $r[$cle] ??= ['montant' => 0, 'indicatif' => 0, 'nombre' => 0, 'coffres' => []];
            $r[$cle]['coffres'][$coffre] ??= ['montant' => 0, 'indicatif' => 0, 'nombre' => 0];
            foreach (['montant' => $montant, 'indicatif' => $indicatif, 'nombre' => 1] as $mesure => $valeur) {
                $r[$cle][$mesure] += $valeur;
                $r[$cle]['coffres'][$coffre][$mesure] += $valeur;
            }
        };
        foreach ($lignes as $l) {
            if ([] === $l['proches']) {
                $ajouter($l['direct'] ? self::DIRECT : self::INCONNUE, $l['coffre'], $l['prix'] ?? 0, $l['indicatif'] ?? 0);
                continue;
            }
            $n = \count($l['proches']);
            $egales = null === $l['prix'] ? array_fill(0, $n, 0) : Repartition::egale($l['prix'], $n);
            $indicatifs = null === $l['indicatif'] ? array_fill(0, $n, 0) : Repartition::egale($l['indicatif'], $n);
            foreach ($l['proches'] as $i => $p) {
                $ajouter($p['id'], $l['coffre'], null === $l['prix'] ? 0 : ($p['part'] ?? $egales[$i]), $indicatifs[$i]);
            }
        }

        return $r;
    }

    /**
     * Podium (§4.6.4) : proches classés selon une mesure (« Achat direct » et « Origine
     * inconnue » exclus), avec l'écart direct de chacun avec le premier, en valeur et
     * en pourcentage de la valeur de l'autre proche.
     *
     * @param array<int|string, Contribution> $contributions
     *
     * @return list<array{cle: int, valeur: int, ecart: int, pourcentage: ?int}>
     */
    public static function podium(array $contributions, string $mesure = 'montant', ?int $coffre = null): array
    {
        $valeurs = [];
        foreach ($contributions as $cle => $c) {
            if (!\is_int($cle)) {
                continue;
            }
            $v = null === $coffre ? $c[$mesure] : ($c['coffres'][$coffre][$mesure] ?? 0);
            if ($v > 0 || (null !== $coffre && isset($c['coffres'][$coffre]))) {
                $valeurs[$cle] = $v;
            }
        }
        uksort($valeurs, static fn (int $a, int $b): int => [$valeurs[$b], $a] <=> [$valeurs[$a], $b]);
        $premier = null === array_key_first($valeurs) ? 0 : $valeurs[array_key_first($valeurs)];
        $r = [];
        foreach ($valeurs as $cle => $v) {
            $r[] = ['cle' => $cle, 'valeur' => $v, 'ecart' => $premier - $v, 'pourcentage' => $v > 0 ? (int) round(($premier - $v) * 100 / $v) : null];
        }

        return $r;
    }

    /**
     * Duel de deux proches, coffre par coffre : écart = a − b.
     *
     * @param array<int|string, Contribution> $contributions
     * @param list<int> $coffres
     *
     * @return list<array{coffre: ?int, a: int, b: int, ecart: int, pourcentage: ?int}> une ligne par coffre, puis le total (coffre null)
     */
    public static function duel(array $contributions, int $a, int $b, array $coffres, string $mesure = 'montant'): array
    {
        $r = [];
        foreach ([...$coffres, null] as $coffre) {
            $va = null === $coffre ? ($contributions[$a][$mesure] ?? 0) : ($contributions[$a]['coffres'][$coffre][$mesure] ?? 0);
            $vb = null === $coffre ? ($contributions[$b][$mesure] ?? 0) : ($contributions[$b]['coffres'][$coffre][$mesure] ?? 0);
            $r[] = ['coffre' => $coffre, 'a' => $va, 'b' => $vb, 'ecart' => $va - $vb, 'pourcentage' => $vb > 0 ? (int) round(($va - $vb) * 100 / $vb) : null];
        }

        return $r;
    }

    /**
     * Dépensé et prix indicatif par enfant (coffre) ou par mode d'acquisition (§4.6.5).
     *
     * @param list<Ligne> $lignes
     *
     * @return array<int|string, array{depense: int, indicatif: int, nombre: int}>
     */
    public static function parDimension(array $lignes, string $dimension): array
    {
        $r = [];
        foreach ($lignes as $l) {
            $cle = 'mode' === $dimension ? ($l['mode'] ?? 'inconnu') : $l['coffre'];
            $r[$cle] ??= ['depense' => 0, 'indicatif' => 0, 'nombre' => 0];
            $r[$cle]['depense'] += $l['prix'] ?? 0;
            $r[$cle]['indicatif'] += $l['indicatif'] ?? 0;
            ++$r[$cle]['nombre'];
        }

        return $r;
    }

    /**
     * Répartition des dépenses par groupe d'occasion (anneau).
     *
     * @param list<Ligne> $lignes
     *
     * @return array<string, array{depense: int, nombre: int}>
     */
    public static function parOccasion(array $lignes): array
    {
        $r = array_fill_keys(self::OCCASIONS, ['depense' => 0, 'nombre' => 0]);
        foreach ($lignes as $l) {
            $g = self::groupeOccasion($l['occasion']);
            $r[$g]['depense'] += $l['prix'] ?? 0;
            ++$r[$g]['nombre'];
        }

        return $r;
    }

    /**
     * Chronologie : montant et nombre de jouets obtenus par période et par coffre ;
     * les jouets sans date sont laissés de côté.
     *
     * @param list<Ligne> $lignes
     *
     * @return array<string, array<int, array{montant: int, nombre: int}>> période (AAAA ou AAAA-MM) triée
     */
    public static function chronologie(array $lignes, string $periode = 'annee'): array
    {
        $r = [];
        foreach ($lignes as $l) {
            if (null === $l['date']) {
                continue;
            }
            $cle = 'mois' === $periode ? substr($l['date'], 0, 7) : substr($l['date'], 0, 4);
            $r[$cle][$l['coffre']] ??= ['montant' => 0, 'nombre' => 0];
            $r[$cle][$l['coffre']]['montant'] += $l['prix'] ?? 0;
            ++$r[$cle][$l['coffre']]['nombre'];
        }
        ksort($r);

        return $r;
    }
}
