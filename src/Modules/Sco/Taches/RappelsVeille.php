<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Taches;

use Blobora\Core\Taches\RapportTache;
use Blobora\Core\Taches\TacheInterface;
use Blobora\Modules\Sco\Service\Rappels;

/** Rappel de la veille (SPECIFICATION §4.5) : passe toutes les 15 minutes, n'envoie qu'à partir de l'heure réglée. */
final class RappelsVeille implements TacheInterface
{
    public function __construct(private readonly Rappels $rappels)
    {
    }

    public function nom(): string
    {
        return 'sco.rappels';
    }

    public function libelle(): string
    {
        return 'sco.taches.rappels';
    }

    public function icone(): string
    {
        return '🎒';
    }

    public function intervalle(): int
    {
        return 900;
    }

    public function executer(): RapportTache
    {
        $bilan = $this->rappels->preparer(new \DateTimeImmutable());
        if (!$bilan['du']) {
            return new RapportTache('Pas encore l\'heure du rappel de la veille.');
        }

        return new RapportTache(implode(' ', array_filter([
            RapportTache::nombre($bilan['courriels'], 'Aucun rappel à programmer.', '1 rappel programmé.', '%d rappels programmés.'),
            RapportTache::nombre($bilan['ignores'], '', '1 rappel non programmé (courriels désactivés ou adresse invalide).', '%d rappels non programmés (courriels désactivés ou adresse invalide).'),
        ])));
    }
}
