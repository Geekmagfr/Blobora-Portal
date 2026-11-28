<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

use PortailAsso\Core\Service\GestionCorbeille;

/**
 * Supprime définitivement les fiches restées dans la corbeille au-delà de la
 * durée de rétention réglée dans les paramètres (7, 30, 90 jours ou illimitée).
 */
final class PurgeCorbeille implements TacheInterface
{
    public function __construct(private readonly GestionCorbeille $corbeille)
    {
    }

    public function nom(): string
    {
        return 'core.purge_corbeille';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.purge_corbeille';
    }

    public function icone(): string
    {
        return '🗑';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        $n = $this->corbeille->purger(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return new RapportTache(RapportTache::nombre($n, 'Aucune fiche à supprimer.', '1 fiche supprimée définitivement de la corbeille.', '%d fiches supprimées définitivement de la corbeille.'));
    }
}
