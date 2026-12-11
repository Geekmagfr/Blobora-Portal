<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Taches;

use Blobora\Core\Taches\RapportTache;
use Blobora\Core\Taches\TacheInterface;
use Blobora\Modules\Famille\Service\AnonymisationFamille;

/**
 * Rattrapage quotidien : retire les rattachements et les liens de compte d'enfant
 * des comptes anonymisés pendant que le module Famille était désactivé.
 */
final class RattrapageAnonymisations implements TacheInterface
{
    public function __construct(private readonly AnonymisationFamille $anonymisation)
    {
    }

    public function nom(): string
    {
        return 'famille.rattrapage_anonymisations';
    }

    public function libelle(): string
    {
        return 'famille.taches.rattrapage';
    }

    public function icone(): string
    {
        return '👪';
    }

    public function intervalle(): int
    {
        return 86400 - 600;
    }

    public function executer(): RapportTache
    {
        return new RapportTache(RapportTache::nombre($this->anonymisation->rattraper(), 'Aucun compte anonymisé encore rattaché à un enfant.',
            '1 compte anonymisé détaché des enfants.', '%d comptes anonymisés détachés des enfants.'));
    }
}
