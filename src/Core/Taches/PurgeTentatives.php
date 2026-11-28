<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

use PortailAsso\Core\Infrastructure\Persistence\TentativeDepot;

/** Supprime les tentatives de connexion de plus de 30 jours (seules données contenant une adresse IP). */
final class PurgeTentatives implements TacheInterface
{
    public function __construct(private readonly TentativeDepot $tentatives)
    {
    }

    public function nom(): string
    {
        return 'core.purge_tentatives';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.purge_tentatives';
    }

    public function icone(): string
    {
        return '🚪';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        return new RapportTache(RapportTache::nombre($this->tentatives->purger(30), 'Aucune tentative à supprimer.', '1 tentative de connexion supprimée.', '%d tentatives de connexion supprimées.'));
    }
}
