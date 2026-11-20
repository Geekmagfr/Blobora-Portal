<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Listes;

/**
 * Valeur d'une liste. Une valeur « système » est requise par la logique d'un
 * module (ex. état « Hors service ») : renommable, jamais désactivée ni supprimée.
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
    ) {
    }

    public function estFusionnee(): bool
    {
        return null !== $this->fusionneDansId;
    }
}
