<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Pourquoi on reçoit l'argent ; chaque nature a son compte de produit. */
final readonly class Nature
{
    public const DON = 'don';
    public const VENTE = 'vente';
    public const COTISATION = 'cotisation';

    public function __construct(
        public int $id,
        public string $code,
        public string $libelle,
        public ?string $compte,
        public bool $libre,
        public bool $nomObligatoire,
        public bool $systeme,
        public bool $actif,
        public int $version,
    ) {
    }
}
