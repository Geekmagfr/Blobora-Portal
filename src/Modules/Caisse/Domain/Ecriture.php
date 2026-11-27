<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Écriture comptable simplifiée (deux comptes), telle qu'exportée ou envoyée à Paheko (§7.4). */
final readonly class Ecriture
{
    public const RECETTE = 'REVENUE';
    public const VIREMENT = 'TRANSFER';

    public function __construct(
        public \DateTimeImmutable $date,
        public string $piece,
        public string $type,
        public string $libelle,
        public string $debit,
        public string $credit,
        public int $montantCentimes,
        public ?string $moyen = null,
        public ?string $caisse = null,
        public ?string $referencePaiement = null,
    ) {
    }
}
