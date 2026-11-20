<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Intervention;

/** Champs d'une intervention validés par ReglesIntervention (les listes sont vérifiées par le service). */
final readonly class SaisieIntervention
{
    public function __construct(
        public int $typeId,
        public int $prioriteId,
        public string $description,
        public bool $bloquante,
        public ?\DateTimeImmutable $datePrevue,
    ) {
    }
}
