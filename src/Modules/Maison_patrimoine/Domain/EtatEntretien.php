<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** État d'un entretien préventif, calculé à partir de sa prochaine date (SPECIFICATION §6). */
enum EtatEntretien: string
{
    case EnRetard = 'en_retard';
    case Bientot = 'bientot';
    case AJour = 'a_jour';
    /** Ni dernière réalisation, ni date de pose : aucune échéance calculable. */
    case SansDate = 'sans_date';

    /** Un entretien dû dans ce nombre de jours, ou moins, figure dans « À faire ». */
    public const JOURS_PROCHES = 15;

    public static function calculer(?string $prochaine, \DateTimeImmutable $aujourdhui): self
    {
        return match (true) {
            null === $prochaine => self::SansDate,
            $prochaine < $aujourdhui->format('Y-m-d') => self::EnRetard,
            $prochaine <= $aujourdhui->modify('+'.self::JOURS_PROCHES.' days')->format('Y-m-d') => self::Bientot,
            default => self::AJour,
        };
    }

    /** Prochaine date : à partir de la dernière réalisation réelle, sinon de la pose de l'équipement. */
    public static function prochaine(?string $derniere, ?string $pose, int $frequence): ?string
    {
        $depart = $derniere ?? $pose;

        return null === $depart ? null : Echeance::ajouterMois($depart, $frequence);
    }
}
