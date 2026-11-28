<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Infrastructure;

use PortailAsso\Core\Domain\Tiers\LiensTiersInterface;
use PortailAsso\Modules\Caisse\Domain\Montant;

/** Sur la fiche d'un tiers : ses adhésions, et le lien vers sa fiche d'adhérent. */
final class LiensTiersAdherents implements LiensTiersInterface
{
    public function __construct(private readonly AdhesionDepot $adhesions, private readonly AnnuaireDepot $annuaire)
    {
    }

    public function liens(int $tiersId): array
    {
        return [['titre' => 'adherents.tiers.adhesions', 'elements' => array_map(static fn ($a): array => [
            'libelle' => $a->debut->format('d/m/Y').' → '.$a->fin->format('d/m/Y').' — '.Montant::afficher($a->montantCentimes).($a->estAnnulee() ? ' (annulée)' : ''),
            'url' => '/adherents/'.$tiersId,
            'detail' => $a->tarifLibelle,
        ], $this->adhesions->duTiers($tiersId))], ['titre' => 'adherents.tiers.annuaire', 'elements' => null === ($fiche = $this->annuaire->fiche($tiersId)) ? [] : [[
            'libelle' => 'Accord du '.$fiche->accordLe->format('d/m/Y').('soi' === $fiche->accordPar ? ' (par la personne)' : ' ('.$fiche->accordMoyen.')'),
            'url' => '/annuaire/personnes/'.$tiersId,
            'detail' => $fiche->texte ?? '',
        ]]]];
    }

    public function engagementsEnCours(int $tiersId): array
    {
        return [];
    }
}
