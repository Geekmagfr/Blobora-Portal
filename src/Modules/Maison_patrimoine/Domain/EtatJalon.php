<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** État d'un jalon, calculé à partir de ses dates et jamais saisi (SPECIFICATION §4.3). */
enum EtatJalon: string
{
    case Termine = 'termine';
    case EnRetard = 'en_retard';
    case EnCours = 'en_cours';
    case AVenir = 'a_venir';

    /** Un jalon prévu dans ce nombre de jours, ou moins, figure dans « À faire ». */
    public const JOURS_PROCHES = 7;

    /** Dates au format AAAA-MM-JJ, dont l'ordre du texte est celui du calendrier. */
    public static function calculer(?string $prevue, ?string $debut, ?string $fin, string $aujourdhui): self
    {
        return match (true) {
            null !== $fin => self::Termine,
            null !== $prevue && $prevue < $aujourdhui => self::EnRetard,
            null !== $debut => self::EnCours,
            default => self::AVenir,
        };
    }

    /** Prévu entre aujourd'hui et dans sept jours, et pas encore terminé. */
    public static function estProche(?string $prevue, ?string $fin, \DateTimeImmutable $aujourdhui): bool
    {
        return null === $fin && null !== $prevue && $prevue >= $aujourdhui->format('Y-m-d')
            && $prevue <= $aujourdhui->modify('+'.self::JOURS_PROCHES.' days')->format('Y-m-d');
    }
}
