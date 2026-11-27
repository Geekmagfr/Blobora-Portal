<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Domain;

/** Ce qu'une personne a accepté de montrer dans l'annuaire des membres (§5). */
final readonly class FicheAnnuaire
{
    public function __construct(
        public int $tiersId,
        public \DateTimeImmutable $accordLe,
        public string $accordPar,
        public ?string $accordMoyen,
        public ?string $texte,
        public bool $nomAbrege,
        public bool $montrerGroupes,
        public bool $montrerEmail,
        public bool $montrerTelephone,
        public int $version,
    ) {
    }

    /** « Marc Lemoine », ou « Marc L. » si la personne l'a choisi. */
    public function nomAffiche(string $nom, ?string $prenom): string
    {
        if (null === $prenom || '' === $prenom) {
            return $nom;
        }

        return $prenom.' '.($this->nomAbrege ? mb_strtoupper(mb_substr($nom, 0, 1)).'.' : $nom);
    }
}
