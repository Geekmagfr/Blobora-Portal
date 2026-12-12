<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Règles du prêt d'un jouet (SPECIFICATION §4.5) : pas de réservation (début jamais dans
 * le futur), retour prévu au plus tôt le jour du début, durée proposée réglable, retard
 * quand la date prévue est dépassée sans retour, rappel au plus une fois par semaine.
 */
final class ReglesPret
{
    public const DUREE_DEFAUT = 30;

    public const DUREE_MAX = 365;

    public const INTERVALLE_RAPPEL_JOURS = 7;

    public const PARAMETRE_DUREE = 'coffre_jouets.pret_duree';

    /** Date `AAAA-MM-JJ` valide, ou null. */
    public static function date(string $saisie): ?string
    {
        $saisie = trim($saisie);
        if (1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $saisie, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $saisie;
    }

    /**
     * Contrôle les dates d'un prêt.
     *
     * @return array<string, string> erreurs (champ => clé de traduction)
     */
    public static function verifier(?string $debut, ?string $retourPrevu, string $aujourdhui): array
    {
        $erreurs = [];
        if (null === $debut || $debut > $aujourdhui) {
            $erreurs['date_debut'] = 'coffre_jouets.prets.erreurs.debut';
        }
        if (null === $retourPrevu || (null !== $debut && $retourPrevu < $debut)) {
            $erreurs['retour_prevu'] = 'coffre_jouets.prets.erreurs.retour_prevu';
        }

        return $erreurs;
    }

    public static function retourPropose(string $debut, int $duree): string
    {
        return (new \DateTimeImmutable($debut))->modify('+'.self::duree($duree).' days')->format('Y-m-d');
    }

    /** Durée bornée entre 1 et DUREE_MAX jours. */
    public static function duree(mixed $valeur): int
    {
        $n = is_numeric($valeur) ? (int) $valeur : self::DUREE_DEFAUT;

        return max(1, min(self::DUREE_MAX, $n));
    }

    public static function enRetard(?string $retourPrevu, ?string $retourLe, string $aujourdhui): bool
    {
        return null === $retourLe && null !== $retourPrevu && $retourPrevu < $aujourdhui;
    }

    /** Un rappel est dû si le prêt est en retard et si le dernier rappel date d'au moins une semaine. */
    public static function rappelDu(?string $retourPrevu, ?string $dernierRappel, string $aujourdhui): bool
    {
        if (!self::enRetard($retourPrevu, null, $aujourdhui)) {
            return false;
        }

        return null === $dernierRappel || $dernierRappel <= (new \DateTimeImmutable($aujourdhui))->modify('-'.self::INTERVALLE_RAPPEL_JOURS.' days')->format('Y-m-d');
    }
}
