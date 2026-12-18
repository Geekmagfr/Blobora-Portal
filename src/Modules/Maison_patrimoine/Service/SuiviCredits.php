<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Modules\Maison_patrimoine\Domain\EcheancierCredit;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CreditDepot;

/** Lecture des crédits : échéances en vigueur et indicateurs à la date du jour (SPECIFICATION §9.2). */
final class SuiviCredits
{
    public function __construct(
        private readonly CreditDepot $credits,
        private readonly TiersDepot $tiers,
    ) {
    }

    /** @return list<array<string, mixed>> crédits hors corbeille avec leurs indicateurs */
    public function liste(string $aujourdhui): array
    {
        $echeanciers = $this->credits->tousLesEcheanciers();

        return array_map(fn (array $c): array => $c + [
            'indicateurs' => EcheancierCredit::indicateurs(EcheancierCredit::enVigueur($echeanciers[(int) $c['id']] ?? []), $aujourdhui),
            'etablissement' => null === $c['tiers_id'] ? null : $this->tiers->nomDe((int) $c['tiers_id']),
        ], $this->credits->tous());
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array{echeanciers: list<array<string, mixed>>, lignes: list<\Blobora\Modules\Maison_patrimoine\Domain\LigneEcheance>, indicateurs: array<string, mixed>, etablissement: ?string}
     */
    public function fiche(array $c, string $aujourdhui): array
    {
        $echeanciers = $this->credits->echeanciers((int) $c['id']);
        $lignes = EcheancierCredit::enVigueur($echeanciers);

        return [
            'echeanciers' => array_map(static fn (array $e): array => ['id' => $e['id'], 'nature' => $e['nature'], 'date_effet' => $e['date_effet'], 'ecart_confirme' => $e['ecart_confirme'],
                'nombre' => \count($e['lignes'])], $echeanciers),
            'lignes' => $lignes,
            'indicateurs' => EcheancierCredit::indicateurs($lignes, $aujourdhui),
            'etablissement' => null === $c['tiers_id'] ? null : $this->tiers->nomDe((int) $c['tiers_id']),
        ];
    }
}
