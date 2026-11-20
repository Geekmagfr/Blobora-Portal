<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Fichier;

final class Fichier
{
    public function __construct(
        public readonly int $id,
        public readonly string $uuid,
        public readonly string $chemin,
        public readonly ?string $cheminMiniature,
        public readonly string $typeMime,
        public readonly int $tailleOctets,
        public readonly ?int $largeur,
        public readonly ?int $hauteur,
        public readonly string $sha256,
        public readonly int $nbReferences,
        public readonly bool $public,
    ) {
    }
}
