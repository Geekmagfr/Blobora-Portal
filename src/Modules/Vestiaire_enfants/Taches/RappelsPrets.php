<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Taches;

use Blobora\Core\Taches\RapportTache;
use Blobora\Core\Taches\TacheReseauInterface;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;

/**
 * Rappel quotidien des prêts en retard (Garde-Robe : `loans:remind`) : un courriel
 * par propriétaire, un même prêt au plus une fois par semaine. Les courriels
 * passent par la boîte d'envoi du noyau ; tâche « réseau » par prudence (jamais
 * lancée à la connexion d'une personne).
 */
final class RappelsPrets implements TacheReseauInterface
{
    public function __construct(private readonly GestionPrets $prets)
    {
    }

    public function nom(): string
    {
        return 'vestiaire_enfants.rappels';
    }

    public function libelle(): string
    {
        return 'vestiaire_enfants.taches.rappels';
    }

    public function icone(): string
    {
        return '👕';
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
            RapportTache::nombre($bilan['ignores'], '', '1 prêt sans rappel (courriels désactivés ou propriétaire sans adresse).', '%d prêts sans rappel (courriels désactivés ou propriétaire sans adresse).'),
        ]);

        return new RapportTache(implode(' ', $phrases));
    }
}
