<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Tiers\LiensTiersInterface;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;

/**
 * Ce que la fiche d'un tiers montre du module (SPECIFICATION §14) : le nombre d'inscriptions
 * où il est établissement ou enseignant, sans le nom des enfants ; aucun engagement en cours.
 */
final class LiensTiersSco implements LiensTiersInterface
{
    public function __construct(private readonly InscriptionDepot $inscriptions)
    {
    }

    public function liens(int $tiersId): array
    {
        $elements = array_map(static fn (array $i): array => ['libelle' => trim($i['niveau'].' '.($i['classe'] ?? '')).' — '.$i['annee'], 'url' => '/vie-scolaire/inscriptions/'.$i['code']],
            $this->inscriptions->duTiers($tiersId));

        return [] === $elements ? [] : [['titre' => 'sco.tiers.inscriptions', 'elements' => $elements]];
    }

    public function engagementsEnCours(int $tiersId): array
    {
        return [];
    }
}
