<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Infrastructure;

use PortailAsso\Core\Domain\Tiers\LiensTiersInterface;
use PortailAsso\Modules\Caisse\Domain\Montant;

/** Sur la fiche d'un tiers : ses adhésions, et le lien vers sa fiche d'adhérent. */
final class LiensTiersAdherents implements LiensTiersInterface
{
    public function __construct(private readonly AdhesionDepot $adhesions)
    {
    }

    public function liens(int $tiersId): array
    {
        return [['titre' => 'adherents.tiers.adhesions', 'elements' => array_map(static fn ($a): array => [
            'libelle' => $a->debut->format('d/m/Y').' → '.$a->fin->format('d/m/Y').' — '.Montant::afficher($a->montantCentimes).($a->estAnnulee() ? ' (annulée)' : ''),
            'url' => '/adherents/'.$tiersId,
            'detail' => $a->tarifLibelle,
        ], $this->adhesions->duTiers($tiersId))]];
    }

    public function engagementsEnCours(int $tiersId): array
    {
        return [];
    }
}
