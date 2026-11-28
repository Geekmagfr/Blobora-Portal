<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

use PortailAsso\Core\Service\Maintenance\GestionMaintenance;

/**
 * Maintenance quotidienne : corrige les caches recalculables (disponibilités,
 * quantités, compteurs de références) et recherche les fichiers orphelins, qui
 * ne seront supprimés que par un administrateur après le délai de grâce.
 */
final class Maintenance implements TacheInterface
{
    public function __construct(private readonly GestionMaintenance $maintenance)
    {
    }

    public function nom(): string
    {
        return 'core.maintenance';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.maintenance';
    }

    public function icone(): string
    {
        return '🔧';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        return $this->maintenance->quotidien(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }
}
