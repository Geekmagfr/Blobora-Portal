<?php

declare(strict_types=1);

namespace Blobora\Core\Taches;

use Blobora\Core\Service\Courriels;

/**
 * Envoie les courriels en attente, réessaie ceux en échec, puis purge les anciens (ADR 0042).
 * Tâche réseau : jamais lancée à la connexion d'une personne (le serveur SMTP peut être lent).
 */
final class EnvoiCourriels implements TacheReseauInterface
{
    public function __construct(private readonly Courriels $courriels)
    {
    }

    public function nom(): string
    {
        return 'core.courriels';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.courriels';
    }

    public function icone(): string
    {
        return '✉️';
    }

    public function intervalle(): int
    {
        return 300;
    }

    public function executer(): RapportTache
    {
        $bilan = $this->courriels->envoyerEnAttente(100);
        $purges = $this->courriels->purger();

        $phrases = array_filter([
            RapportTache::nombre($bilan['envoyes'], '', '1 courriel envoyé.', '%d courriels envoyés.'),
            RapportTache::nombre($bilan['echecs'], '', '1 courriel en échec, nouvel essai plus tard.', '%d courriels en échec, nouvel essai plus tard.'),
            RapportTache::nombre($bilan['abandons'], '', '1 courriel abandonné après plusieurs essais.', '%d courriels abandonnés après plusieurs essais.'),
            RapportTache::nombre($bilan['retenus'], '', '1 courriel retenu (environnement hors production).', '%d courriels retenus (environnement hors production).'),
            RapportTache::nombre($purges, '', '1 ancien courriel effacé.', '%d anciens courriels effacés.'),
        ]);

        // Un courriel abandonné ne repartira pas seul : une personne doit vérifier les réglages d'envoi.
        return new RapportTache([] === $phrases ? 'Aucun courriel à envoyer.' : implode(' ', $phrases), $bilan['abandons'] > 0);
    }
}
