<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Tiers;

/**
 * Déclarée par un module pour montrer, sur la fiche d'un tiers, ce qui le
 * concerne dans ses données (objets donnés, lieux, prêts…). Le noyau ne lit
 * jamais les tables des modules.
 */
interface LiensTiersInterface
{
    /**
     * @return list<array{titre: string, elements: list<array{libelle: string, url: string, detail?: string}>}>
     *                                                                                                          titre : clé de traduction
     */
    public function liens(int $tiersId): array;
}
