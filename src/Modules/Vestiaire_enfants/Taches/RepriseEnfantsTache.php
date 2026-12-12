<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Taches;

use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Taches\RapportTache;
use Blobora\Core\Taches\TacheInterface;
use Blobora\Modules\Vestiaire_enfants\Service\RepriseEnfants;

/**
 * Reprise automatique des enfants du Vestiaire dans le référentiel commun (VDE-03, §3.2) :
 * lancée par le planificateur (cron, adresse /cron/{jeton} ou connexion d'un gestionnaire),
 * donc aussi sur un hébergement sans shell. Sans réseau. Ne fait plus rien une fois la
 * reprise terminée.
 */
final class RepriseEnfantsTache implements TacheInterface
{
    public function __construct(private readonly RepriseEnfants $reprise, private readonly Traducteur $traducteur)
    {
    }

    public function nom(): string
    {
        return 'vestiaire_enfants.reprise_enfants';
    }

    public function libelle(): string
    {
        return 'vestiaire_enfants.taches.reprise_enfants';
    }

    public function icone(): string
    {
        return '🧒';
    }

    public function intervalle(): int
    {
        return 300;
    }

    public function executer(): RapportTache
    {
        $bilan = $this->reprise->reprendre(null);
        if ($bilan['termine'] && 0 === $bilan['traites'] && 0 === $bilan['vides']) {
            return new RapportTache('Reprise des enfants déjà terminée : rien à faire.');
        }
        $phrases = array_filter([
            RapportTache::nombre($bilan['crees'], '', '1 enfant créé dans Famille.', '%d enfants créés dans Famille.'),
            RapportTache::nombre($bilan['rapproches'], '', '1 enfant rapproché d\'un enfant existant.', '%d enfants rapprochés d\'enfants existants.'),
            $bilan['termine'] ? 'Reprise terminée : le Vestiaire lit désormais les enfants de Famille.' : '',
            ...array_map(fn (string $cle): string => $this->traducteur->t($cle), $bilan['erreurs']),
        ]);

        return new RapportTache('' === implode('', $phrases) ? 'Aucun enfant à reprendre.' : implode(' ', $phrases), [] !== $bilan['erreurs']);
    }
}
