<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Intervention;

/** Intervention sur un objet (de l'association ou confié). */
final readonly class Intervention
{
    public function __construct(
        public int $id,
        public int $objetId,
        public int $typeId,
        public string $description,
        public int $prioriteId,
        public StatutIntervention $statut,
        public bool $bloquante,
        public ?int $demandeurId,
        public ?int $intervenantId,
        public ?\DateTimeImmutable $datePrevue,
        public ?\DateTimeImmutable $dateRealisation,
        public ?int $tempsPasseMin,
        public ?string $commentaireCloture,
        public ?int $etatApresId,
        public int $creePar,
        public int $version,
        public \DateTimeImmutable $creeLe,
    ) {
    }

    public function code(): string
    {
        return self::codeDe($this->id);
    }

    /** Code lisible, utilisé aussi dans le journal (« I-12 »). */
    public static function codeDe(int $id): string
    {
        return 'I-'.$id;
    }

    /** Ouverte, avec une date prévue dépassée. */
    public function enRetard(\DateTimeImmutable $aujourdhui): bool
    {
        return $this->statut->estOuverte() && null !== $this->datePrevue && $this->datePrevue->format('Y-m-d') < $aujourdhui->format('Y-m-d');
    }
}
