<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Maintenance;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Contrôle de cohérence de l'écran Maintenance (SPECIFICATION.md §22.4, ADR 0022).
 * Le noyau en fournit (fichiers) ; chaque module déclare les siens par Module::controles().
 */
interface ControleInterface
{
    /** Identifiant stable, préfixé par le composant : « stock.disponibilites ». */
    public function code(): string;

    /** Clé de traduction du libellé. */
    public function libelle(): string;

    /** Clé de traduction de l'explication (ce qui est vérifié, ce que fait la réparation). */
    public function aide(): string;

    /** Écarts constatés (lecture seule). */
    public function verifier(): Ecarts;

    /**
     * Corrigé chaque jour par la tâche de maintenance, sans intervention : réservé
     * aux caches recalculables (décision du 21/11/2026).
     */
    public function automatique(): bool;

    /**
     * Répare les écarts, dans une transaction, avec une ligne de journal.
     *
     * @return int nombre d'écarts corrigés
     */
    public function reparer(?Utilisateur $auteur): int;
}
