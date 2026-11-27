<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Domain;

/**
 * Période d'adhésion de 12 mois glissants (décision du 27/11/2026) :
 * début = date du paiement, ou lendemain de la fin de l'adhésion en cours si
 * elle court encore (renouvellement anticipé) ; fin = début + 12 mois − 1 jour.
 */
final class Periode
{
    public static function fin(\DateTimeImmutable $debut): \DateTimeImmutable
    {
        // Un 29 février donne le 1er mars de l'année suivante, donc une fin au 28 février.
        return $debut->modify('+1 year')->modify('-1 day');
    }

    public static function debut(\DateTimeImmutable $payeLe, ?\DateTimeImmutable $finPrecedente): \DateTimeImmutable
    {
        if (null !== $finPrecedente && $finPrecedente >= $payeLe) {
            return $finPrecedente->modify('+1 day');
        }

        return $payeLe;
    }

    /**
     * Recalcule une suite d'adhésions dans l'ordre de leur paiement (après une annulation).
     *
     * @param list<array{id: int, paye_le: \DateTimeImmutable}> $adhesions dans l'ordre de création
     *
     * @return array<int, array{debut: \DateTimeImmutable, fin: \DateTimeImmutable}> par id
     */
    public static function enchainer(array $adhesions): array
    {
        $resultat = [];
        $finPrecedente = null;
        foreach ($adhesions as $a) {
            $debut = self::debut($a['paye_le'], $finPrecedente);
            $fin = self::fin($debut);
            $resultat[$a['id']] = ['debut' => $debut, 'fin' => $fin];
            $finPrecedente = null === $finPrecedente || $fin > $finPrecedente ? $fin : $finPrecedente;
        }

        return $resultat;
    }

    /**
     * Statut d'après la fin de la dernière adhésion non annulée (les adhésions
     * s'enchaînent sans trou tant qu'on renouvelle avant la fin).
     */
    public static function statut(?\DateTimeImmutable $derniereFin, \DateTimeImmutable $aujourdhui, int $joursAlerte): string
    {
        if (null === $derniereFin) {
            return 'jamais';
        }
        if ($derniereFin < $aujourdhui) {
            return 'expiree';
        }

        return $derniereFin < $aujourdhui->modify('+'.$joursAlerte.' days') ? 'expire_bientot' : 'a_jour';
    }
}
