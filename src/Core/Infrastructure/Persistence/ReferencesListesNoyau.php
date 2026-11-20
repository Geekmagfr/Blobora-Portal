<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Listes\ReferencesListesInterface;

/** Références des tables du noyau aux listes de valeurs : qualités des tiers. */
final class ReferencesListesNoyau implements ReferencesListesInterface
{
    public function __construct(private readonly TiersDepot $tiers)
    {
    }

    public function utilisations(int $valeurId): int
    {
        return $this->tiers->utilisationsQualite($valeurId);
    }

    public function remplacer(int $ancienne, int $nouvelle): int
    {
        return $this->tiers->remplacerQualite($ancienne, $nouvelle);
    }
}
