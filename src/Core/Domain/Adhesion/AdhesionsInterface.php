<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Adhesion;

/**
 * Statut d'adhésion d'un tiers, pour un autre module (alerte du prêt, §4.6 de
 * modules/adherents/SPECIFICATION.md) sans connaître le module Adhérents.
 * Le noyau fournit une implémentation vide ; le module Adhérents la remplace.
 */
interface AdhesionsInterface
{
    public const A_JOUR = 'a_jour';
    public const EXPIRE_BIENTOT = 'expire_bientot';
    public const EXPIREE = 'expiree';
    public const JAMAIS = 'jamais';

    /** Un module d'adhésions est-il actif ? */
    public function disponible(): bool;

    /**
     * Statut de chaque tiers demandé (tous présents dans la réponse).
     *
     * @param list<int> $tiersIds
     *
     * @return array<int, array{code: string, a_jour: bool, fin: ?string}> fin : Y-m-d de la dernière adhésion
     */
    public function statuts(array $tiersIds): array;

    /** Formulaire « Adhérer » pour ce tiers, qui revient ensuite à l'adresse interne donnée. */
    public function adresseAdherer(int $tiersId, string $retour): ?string;
}
