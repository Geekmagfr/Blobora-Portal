<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Pret;

/** Champs d'un prêt validés par ReglesPret (l'emprunteur et les objets sont vérifiés par le service). */
final readonly class SaisiePret
{
    public function __construct(
        public \DateTimeImmutable $dateDebut,
        public \DateTimeImmutable $dateRetourPrevue,
        public ?string $cautionMontant,
        public ?int $cautionModeId,
        public ?string $commentaire,
    ) {
    }

    /** Date de début future : réservation ; sinon l'objet part tout de suite. */
    public function estReservation(\DateTimeImmutable $aujourdhui): bool
    {
        return $this->dateDebut->format('Y-m-d') > $aujourdhui->format('Y-m-d');
    }
}
