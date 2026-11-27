<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Infrastructure;

use PortailAsso\Core\Domain\Tiers\LiensTiersInterface;
use PortailAsso\Modules\Caisse\Domain\Montant;

/** Sur la fiche d'un tiers : ce qu'il a payé (encaissements, annulés compris). */
final class LiensTiersCaisse implements LiensTiersInterface
{
    public function __construct(private readonly EncaissementDepot $encaissements)
    {
    }

    public function liens(int $tiersId): array
    {
        return [['titre' => 'caisse.tiers.encaissements', 'elements' => array_map(static fn (array $e): array => [
            'libelle' => $e['numero'].' — '.$e['nature'].' — '.Montant::afficher($e['montant']).($e['annule'] ? ' (annulé)' : ''),
            'url' => '/caisse/encaissements/'.$e['numero'],
            'detail' => (new \DateTimeImmutable($e['date']))->format('d/m/Y'),
        ], $this->encaissements->pourTiers($tiersId))]];
    }

    public function engagementsEnCours(int $tiersId): array
    {
        return [];
    }
}
