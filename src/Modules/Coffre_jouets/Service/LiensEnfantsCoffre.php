<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Enfant\LiensEnfantsInterface;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;

/**
 * Ce que la fiche d'un enfant du référentiel commun montre du Coffre à jouets (ADR 0056) :
 * son coffre ; un coffre (même archivé) empêche de supprimer l'enfant.
 */
final class LiensEnfantsCoffre implements LiensEnfantsInterface
{
    public function __construct(private readonly CoffreDepot $coffres)
    {
    }

    public function liens(int $enfantId): array
    {
        $elements = [];
        foreach ($this->coffres->deLEnfant($enfantId) as $id) {
            $coffre = $this->coffres->parId($id);
            if (null !== $coffre) {
                $elements[] = ['libelle' => $coffre['nom'], 'url' => '/coffre-jouets/jouets?coffre[]='.$id, 'detail' => (string) $coffre['nb_jouets']];
            }
        }

        return [] === $elements ? [] : [['titre' => 'coffre_jouets.enfants.coffres', 'elements' => $elements]];
    }

    public function utilisations(int $enfantId): array
    {
        return [] === $this->coffres->deLEnfant($enfantId) ? [] : ['coffre_jouets.enfants.utilise'];
    }
}
