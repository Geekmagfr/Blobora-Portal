<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Evenements;

/**
 * Événement à diffuser (SPECIFICATION.md §17.3) : jamais de donnée personnelle,
 * seulement un code, une désignation et un lien vers la fiche (relatif au portail).
 */
final class EvenementDiffuse
{
    /** @param array{code?: string, designation?: string, lien?: string} $donnees */
    public function __construct(
        public readonly int $id,
        public readonly string $evenement,
        public readonly array $donnees,
        public readonly int $tentatives,
    ) {
    }
}
