<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** État d'une garantie, calculé à partir de son début et de sa durée (SPECIFICATION §6). */
enum EtatGarantie: string
{
    case AVenir = 'a_venir';
    case EnCours = 'en_cours';
    case Bientot = 'bientot';
    case Expiree = 'expiree';

    /** Une garantie qui finit dans ce nombre de jours, ou moins, figure dans « À faire ». */
    public const JOURS_PROCHES = 60;

    /** Le jour de fin est encore couvert. */
    public static function calculer(string $debut, string $fin, \DateTimeImmutable $aujourdhui): self
    {
        $jour = $aujourdhui->format('Y-m-d');

        return match (true) {
            $fin < $jour => self::Expiree,
            $fin <= $aujourdhui->modify('+'.self::JOURS_PROCHES.' days')->format('Y-m-d') => self::Bientot,
            $debut > $jour => self::AVenir,
            default => self::EnCours,
        };
    }
}
