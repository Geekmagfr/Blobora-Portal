<?php

declare(strict_types=1);

namespace Blobora\Core\Taches;

use Blobora\Core\Service\EvenementsDiffuses;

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

    public function icone(): string
    {
        return '💬';
    }

    public function intervalle(): int
    {
        return 300;
    }

    public function executer(): RapportTache
    {
        $bilan = $this->evenements->envoyerEnAttente(100);
        $purges = $this->evenements->purger();

        $phrases = array_filter([
            RapportTache::nombre($bilan['envoyes'], '', '1 notification envoyée.', '%d notifications envoyées.'),
            RapportTache::nombre($bilan['echecs'], '', '1 envoi en échec, nouvel essai plus tard.', '%d envois en échec, nouvel essai plus tard.'),
            RapportTache::nombre($bilan['abandons'], '', '1 envoi abandonné après plusieurs essais.', '%d envois abandonnés après plusieurs essais.'),
            RapportTache::nombre($bilan['retenus'], '', '1 envoi retenu (environnement hors production).', '%d envois retenus (environnement hors production).'),
            RapportTache::nombre($purges, '', '1 ancien envoi effacé.', '%d anciens envois effacés.'),
        ]);

        // Un envoi abandonné ne repartira pas seul : une personne doit vérifier la destination.
        return new RapportTache([] === $phrases ? 'Rien à envoyer.' : implode(' ', $phrases), $bilan['abandons'] > 0);
    }
}
