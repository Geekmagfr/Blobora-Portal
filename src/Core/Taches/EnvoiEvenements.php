<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

use PortailAsso\Core\Service\EvenementsDiffuses;

/** Réessaie les événements diffusés en attente, puis purge les anciens (ADR 0024). */
final class EnvoiEvenements implements TacheInterface
{
    public function __construct(private readonly EvenementsDiffuses $evenements)
    {
    }

    public function nom(): string
    {
        return 'core.evenements';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.evenements';
    }

    public function intervalle(): int
    {
        return 300;
    }

    public function executer(): string
    {
        $bilan = $this->evenements->envoyerEnAttente(100);
        $purges = $this->evenements->purger();

        return sprintf('%d envoyé(s), %d en échec (réessai plus tard), %d abandonné(s), %d ancien(s) supprimé(s).', $bilan['envoyes'], $bilan['echecs'], $bilan['abandons'], $purges);
    }
}
