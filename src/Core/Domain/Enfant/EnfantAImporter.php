<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

/**
 * Enfant qu'un module reprend dans le référentiel commun (ImportEnfantsInterface,
 * ADR 0057). Valeur sans règle : le module qui fournit le référentiel valide.
 */
final readonly class EnfantAImporter
{
    /**
     * @param ?string $dateNaissance AAAA-MM-JJ, ou null si inconnue
     * @param ?string $couleur couleur de la palette du référentiel ; null : la première libre
     * @param ?\DateTimeImmutable $corbeille date de mise à la corbeille chez l'appelant, conservée ; null : hors corbeille
     * @param list<int> $comptes comptes à rattacher (les comptes inexistants ou anonymisés sont ignorés)
     */
    public function __construct(
        public string $prenom,
        public ?string $dateNaissance,
        public ?string $couleur = null,
        public bool $actif = true,
        public ?\DateTimeImmutable $corbeille = null,
        public bool $isDemo = false,
        public array $comptes = [],
    ) {
    }
}
