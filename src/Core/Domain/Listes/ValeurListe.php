<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Listes;

/**
 * Valeur d'une liste. Une valeur « système » est requise par la logique d'un
 * module (ex. état « Hors service ») : renommable, jamais désactivée ni supprimée.
 * Une valeur « fournie par un module » (qualités des tiers, ADR 0055) n'est proposée
 * que si un module actif la déclare.
 */
final readonly class ValeurListe
{
    public function __construct(
        public int $id,
        public int $listeId,
        public string $code,
        public string $libelle,
        public ?string $couleur,
        public int $ordre,
        public bool $actif,
        public bool $systeme,
        public ?int $fusionneDansId,
        public int $version,
        public bool $fournieParModule = false,
    ) {
    }

    public function estFusionnee(): bool
    {
        return null !== $this->fusionneDansId;
    }
}
