<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Enfant\LiensEnfantsInterface;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;

/**
 * Ce que la fiche d'un enfant du référentiel commun montre du Vestiaire (VDE-03, ADR 0056) :
 * ses vêtements ; un vêtement (même à la corbeille) empêche de supprimer l'enfant.
 */
final class LiensEnfantsVestiaire implements LiensEnfantsInterface
{
    public function __construct(private readonly VetementDepot $vetements)
    {
    }

    public function liens(int $enfantId): array
    {
        $elements = array_map(static fn (array $v): array => ['libelle' => $v['titre'], 'url' => '/vestiaire-enfants/vetements/'.$v['code']], $this->vetements->deLEnfant($enfantId));

        return [] === $elements ? [] : [['titre' => 'vestiaire_enfants.liens_enfant.titre', 'elements' => $elements]];
    }

    public function utilisations(int $enfantId): array
    {
        return 0 === $this->vetements->nombreDeLEnfant($enfantId) ? [] : ['vestiaire_enfants.liens_enfant.utilise'];
    }
}
