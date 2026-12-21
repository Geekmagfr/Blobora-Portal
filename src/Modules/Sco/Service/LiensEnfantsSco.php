<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Enfant\LiensEnfantsInterface;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\LienDepot;

/** Ce que la fiche d'un enfant du référentiel commun montre du module : ses inscriptions ; une inscription empêche de supprimer l'enfant. */
final class LiensEnfantsSco implements LiensEnfantsInterface
{
    public function __construct(
        private readonly InscriptionDepot $inscriptions,
        private readonly LienDepot $liensScolaires,
    ) {
    }

    public function liens(int $enfantId): array
    {
        $elements = array_map(static fn (array $i): array => ['libelle' => trim($i['niveau'].' '.($i['classe'] ?? '')), 'url' => '/vie-scolaire/inscriptions/'.$i['code'], 'detail' => (string) $i['annee']],
            $this->inscriptions->desEnfants([$enfantId]));

        return [] === $elements ? [] : [['titre' => 'sco.enfants.inscriptions', 'elements' => $elements]];
    }

    public function utilisations(int $enfantId): array
    {
        return $this->inscriptions->nombreDeLEnfant($enfantId) + $this->liensScolaires->nombreDeLEnfant($enfantId) > 0 ? ['sco.enfants.utilise'] : [];
    }
}
