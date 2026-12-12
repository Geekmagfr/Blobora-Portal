<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Console;

use Blobora\Core\Kernel\Console\CommandeInterface;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Modules\Vestiaire_enfants\Service\RepriseEnfants;

/**
 * `bin/console vestiaire_enfants:reprendre-enfants` : lance la reprise des enfants du
 * Vestiaire dans le référentiel commun (VDE-03), comme la tâche planifiée. Code de sortie
 * 1 si une erreur empêche de terminer.
 */
final class ReprendreEnfants implements CommandeInterface
{
    public function __construct(private readonly RepriseEnfants $reprise, private readonly Traducteur $traducteur)
    {
    }

    public function nom(): string
    {
        return 'vestiaire_enfants:reprendre-enfants';
    }

    public function description(): string
    {
        return 'Reprend les enfants du Vestiaire dans le module Famille (idempotent)';
    }

    public function executer(array $arguments, \Closure $ecrire): int
    {
        $bilan = $this->reprise->reprendre(null);
        $ecrire(\sprintf('Enfants créés : %d · rapprochés : %d · anciennes fiches vidées : %d', $bilan['crees'], $bilan['rapproches'], $bilan['vides']));
        foreach ($bilan['erreurs'] as $cle) {
            $ecrire($this->traducteur->t($cle));
        }
        $ecrire($bilan['termine'] ? 'Reprise terminée : le Vestiaire lit les enfants de Famille.' : 'Reprise inachevée : relancez la commande après avoir corrigé la cause.');

        return $bilan['termine'] ? 0 : 1;
    }
}
