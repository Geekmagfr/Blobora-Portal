<?php

declare(strict_types=1);

namespace Blobora\Core\Taches;

use Blobora\Core\Service\MiseAJour\MiseAJourPortail;

/**
 * Tâche quotidienne « core.mises_a_jour.historique » (docs/specifications/mises-a-jour.md §9.1, §16) :
 * reporte dans l'historique et le journal les mises à jour terminées par la page de secours, puis
 * supprime les sauvegardes de mise à jour de plus de 7 jours (3 au plus).
 */
final class EntretienMisesAJour implements TacheInterface
{
    public function __construct(private readonly MiseAJourPortail $misesAJour)
    {
    }

    public function nom(): string
    {
        return 'core.mises_a_jour.historique';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.mises_a_jour';
    }

    public function icone(): string
    {
        return '🗂';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        $resultat = $this->misesAJour->entretenir(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return new RapportTache(sprintf('%d mise(s) à jour reportée(s) dans l\'historique, %d sauvegarde(s) ancienne(s) supprimée(s).', $resultat['rattrapees'], $resultat['supprimees']));
    }
}
