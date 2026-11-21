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

    /**
     * Engagements en cours qui empêchent de proposer l'anonymisation du tiers à la
     * fin de sa durée de conservation (prêt en cours, objet confié pas encore rendu…).
     *
     * @return list<string> clés de traduction, une par engagement
     */
    public function engagementsEnCours(int $tiersId): array;
}
