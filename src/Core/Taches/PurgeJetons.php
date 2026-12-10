<?php

declare(strict_types=1);

namespace Blobora\Core\Taches;

use Blobora\Core\Infrastructure\Persistence\JetonReinitialisationDepot;

/**
 * Supprime les liens « Mot de passe oublié » créés depuis plus de 30 jours, avec
 * l'adresse IP de la demande (donnée personnelle, PRIVACY.md ; CORE-43).
 */
final class PurgeJetons implements TacheInterface
{
    public function __construct(private readonly JetonReinitialisationDepot $jetons)
    {
    }

    public function nom(): string
    {
        return 'core.jetons.purger';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.purge_jetons';
    }

    public function icone(): string
    {
        return '🔗';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        return new RapportTache(RapportTache::nombre($this->jetons->purger(30), 'Aucun lien à supprimer.', '1 lien « Mot de passe oublié » supprimé.', '%d liens « Mot de passe oublié » supprimés.'));
    }
}
