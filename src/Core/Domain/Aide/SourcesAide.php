<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Aide;

/**
 * Dossiers d'aide déclarés : celui du noyau (« core ») et ceux des modules.
 * Chaque dossier contient un sous-dossier par langue (Aide/fr/).
 */
final class SourcesAide
{
    /**
     * @param array<string, string> $actives composant => dossier, noyau et modules actifs
     * @param array<string, string> $disponibles composant => dossier, noyau et tous les modules découverts
     */
    public function __construct(
        private readonly array $actives,
        private readonly array $disponibles,
    ) {
    }

    /** @return array<string, string> */
    public function actives(): array
    {
        return $this->actives;
    }

    /** @return array<string, string> */
    public function disponibles(): array
    {
        return $this->disponibles;
    }
}
