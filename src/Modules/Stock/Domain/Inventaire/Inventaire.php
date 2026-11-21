<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Inventaire;

/** Inventaire d'un lieu (SPECIFICATION.md §12.3). */
final readonly class Inventaire
{
    public function __construct(
        public int $id,
        public int $lieuId,
        public StatutInventaire $statut,
        public ?string $commentaire,
        public int $ouvertPar,
        public \DateTimeImmutable $ouvertLe,
        public ?\DateTimeImmutable $closLe,
        public int $version,
    ) {
    }

    public function code(): string
    {
        return self::codeDe($this->id);
    }

    public static function codeDe(int $id): string
    {
        return 'INV-'.str_pad((string) $id, 6, '0', \STR_PAD_LEFT);
    }

    public function estEnCours(): bool
    {
        return StatutInventaire::EnCours === $this->statut;
    }
}
