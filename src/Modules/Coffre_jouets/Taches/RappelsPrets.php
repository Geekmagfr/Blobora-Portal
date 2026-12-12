<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Taches;

use Blobora\Core\Taches\RapportTache;
use Blobora\Core\Taches\TacheReseauInterface;
use Blobora\Modules\Coffre_jouets\Service\GestionPrets;

/**
 * Rappel quotidien des prêts en retard (SPECIFICATION §4.5) : un courriel par auteur de
 * prêt, un même prêt au plus une fois par semaine, par la boîte d'envoi du noyau.
 */
final class RappelsPrets implements TacheReseauInterface
{
    public function __construct(private readonly GestionPrets $prets)
    {
    }

    public function nom(): string
    {
        return 'coffre_jouets.rappels';
    }

    public function libelle(): string
    {
        return 'coffre_jouets.taches.rappels';
    }

    public function icone(): string
    {
        return '🧸';
    }

    public function intervalle(): int
    {
        return 86400 - 600;
    }

    public function executer(): RapportTache
    {
        $bilan = $this->prets->rappeler();
        $phrases = array_filter([
            RapportTache::nombre($bilan['retards'], 'Aucun prêt en retard à rappeler.', '1 prêt en retard à rappeler.', '%d prêts en retard à rappeler.'),
            RapportTache::nombre($bilan['courriels'], '', '1 rappel programmé.', '%d rappels programmés.'),
            RapportTache::nombre($bilan['ignores'], '', '1 prêt sans rappel (courriels désactivés ou auteur sans adresse).', '%d prêts sans rappel (courriels désactivés ou auteur sans adresse).'),
        ]);

        return new RapportTache(implode(' ', $phrases));
    }
}
