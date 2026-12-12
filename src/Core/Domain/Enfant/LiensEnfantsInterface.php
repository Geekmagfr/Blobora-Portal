<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

/**
 * Déclarée par un module qui référence des enfants du référentiel commun
 * (ModuleInterface::liensEnfants(), ADR 0056) : ce que la fiche de l'enfant
 * montre, et ce qui empêche de le supprimer. Le fournisseur du référentiel ne
 * lit jamais les tables des autres modules.
 */
interface LiensEnfantsInterface
{
    /**
     * @return list<array{titre: string, elements: list<array{libelle: string, url: string, detail?: string}>}>
     *                                                                                                          titre : clé de traduction
     */
    public function liens(int $enfantId): array;

    /**
     * Utilisations qui empêchent de mettre l'enfant à la corbeille et de le
     * supprimer définitivement (coffre actif, vêtements…).
     *
     * @return list<string> clés de traduction, une par utilisation
     */
    public function utilisations(int $enfantId): array;
}
