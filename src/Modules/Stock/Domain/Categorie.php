<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/** Catégorie d'objets au sein d'une famille (Vélo › Cargo). */
final readonly class Categorie
{
    public function __construct(
        public int $id,
        public int $familleId,
        public string $code,
        public string $libelle,
        public int $ordre,
        public bool $actif,
        public int $version,
    ) {
    }
}
