<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/** Règles des prêts de Garde-Robe (décisions des phases 6 et du retour en deux temps). */
final class ReglesPret
{
    public const LOT_MAX = 100;

    /** Rappel d'un même prêt au plus une fois par semaine. */
    public const INTERVALLE_RAPPEL_JOURS = 7;

    /** En retard : actif, date dépassée, et retour pas encore signalé (il attend alors la validation). */
    public static function enRetard(string $statut, ?string $retourPrevu, ?string $retourSignaleLe, string $aujourdhui): bool
    {
        return 'actif' === $statut && null === $retourSignaleLe && null !== $retourPrevu && '' !== $retourPrevu && $retourPrevu < $aujourdhui;
    }

    /** Le propriétaire enregistré sur le prêt valide le retour (ou celui qui supervise). */
    public static function peutValider(?int $foyer, ?int $proprietaire, bool $superviseur): bool
    {
        return $superviseur || (null !== $foyer && null !== $proprietaire && $foyer === $proprietaire);
    }

    /** L'emprunteur signale le retour, s'il ne peut pas le valider lui-même et ne l'a pas déjà signalé. */
    public static function peutSignaler(?int $foyer, int $emprunteur, ?string $retourSignaleLe, bool $peutValider): bool
    {
        return null !== $foyer && $foyer === $emprunteur && null === $retourSignaleLe && !$peutValider;
    }
}
