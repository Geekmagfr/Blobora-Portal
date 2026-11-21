<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Tiers;

/**
 * Durées de conservation des données des tiers (SPECIFICATION.md §21) :
 * réglables par qualité, 3 ans par défaut après la dernière interaction (à
 * défaut, après la création). Un tiers qui a plusieurs qualités suit la plus
 * longue de leurs durées.
 */
final class ConservationTiers
{
    public const PARAMETRE = 'rgpd.retention_jours_par_qualite';

    /** Durées proposées, en années. */
    public const ANNEES = [1, 2, 3, 5, 10];

    public const ANNEES_PAR_DEFAUT = 3;

    public static function jours(int $annees): int
    {
        return $annees * 365;
    }

    /**
     * Durées réglées par code de qualité, en jours (valeurs inconnues ignorées).
     *
     * @return array<string, int>
     */
    public static function depuisParametre(mixed $valeur): array
    {
        $durees = [];
        foreach (\is_array($valeur) ? $valeur : [] as $code => $jours) {
            if (\is_string($code) && \is_int($jours) && \in_array($jours, array_map(self::jours(...), self::ANNEES), true)) {
                $durees[$code] = $jours;
            }
        }

        return $durees;
    }

    /**
     * Durée qui s'applique à un tiers, en jours.
     *
     * @param list<string> $qualites codes de qualité du tiers
     * @param array<string, int> $durees
     */
    public static function dureePour(array $qualites, array $durees): int
    {
        $defaut = self::jours(self::ANNEES_PAR_DEFAUT);
        if ([] === $qualites) {
            return $defaut;
        }

        return max(array_map(static fn (string $q): int => $durees[$q] ?? $defaut, $qualites));
    }

    /** Fin de conservation : dernière interaction (ou création) + durée. */
    public static function echeance(\DateTimeImmutable $reference, int $jours): \DateTimeImmutable
    {
        return $reference->modify('+'.$jours.' days');
    }
}
