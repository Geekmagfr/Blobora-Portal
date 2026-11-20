<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Pret;

/** Prêt à un tiers, d'un ou plusieurs objets (une ligne par objet). */
final readonly class Pret
{
    public function __construct(
        public int $id,
        public int $tiersId,
        public StatutPret $statut,
        public \DateTimeImmutable $dateDebut,
        public \DateTimeImmutable $dateRetourPrevue,
        public ?\DateTimeImmutable $remisLe,
        public ?\DateTimeImmutable $dateCloture,
        public ?string $cautionMontant,
        public ?int $cautionModeId,
        public ?\DateTimeImmutable $cautionRendueLe,
        public ?string $commentaire,
        public int $creePar,
        public int $version,
        public \DateTimeImmutable $creeLe,
    ) {
    }

    public function code(): string
    {
        return self::codeDe($this->id);
    }

    /** Code lisible d'un prêt, utilisé aussi dans le journal (« P-12 »). */
    public static function codeDe(int $id): string
    {
        return 'P-'.$id;
    }

    /** En cours et date de retour prévue dépassée. */
    public function enRetard(\DateTimeImmutable $aujourdhui): bool
    {
        return StatutPret::EnCours === $this->statut && $this->dateRetourPrevue->format('Y-m-d') < $aujourdhui->format('Y-m-d');
    }

    /** Réservation dont la date de début est arrivée : l'objet est à remettre. */
    public function aRemettre(\DateTimeImmutable $aujourdhui): bool
    {
        return StatutPret::Reserve === $this->statut && $this->dateDebut->format('Y-m-d') <= $aujourdhui->format('Y-m-d');
    }

    public function cautionARendre(): bool
    {
        return null !== $this->cautionMontant && null === $this->cautionRendueLe;
    }
}
