<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Paiement;

/** Encaissement demandé par un autre module (vente d'un objet…). */
final readonly class DemandeEncaissement
{
    /**
     * @param string $nature code de nature : vente, don, cotisation…
     * @param array<string, mixed> $paiement moyen, caisse, cheque_numero, cheque_banque
     */
    public function __construct(
        public string $nature,
        public int $montantCentimes,
        public ?int $tiersId,
        public \DateTimeImmutable $date,
        public string $entiteType,
        public int $entiteId,
        public ?string $libelle = null,
        public array $paiement = [],
    ) {
    }
}
