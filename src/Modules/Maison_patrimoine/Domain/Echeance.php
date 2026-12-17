<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Échéances en mois (SPECIFICATION §6) : fin d'une garantie, prochaine date d'un entretien.
 * Le quantième est conservé ; s'il n'existe pas dans le mois d'arrivée, c'est le dernier
 * jour de ce mois (31 janvier + 1 mois = 28 ou 29 février).
 */
final class Echeance
{
    /** Durée ou fréquence la plus longue : cinquante ans. */
    public const MOIS_MAX = 600;

    /** @param string $date AAAA-MM-JJ, valide */
    public static function ajouterMois(string $date, int $mois): string
    {
        if ($mois < 1 || $mois > self::MOIS_MAX || 1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            throw new \InvalidArgumentException('mois');
        }
        $rang = (int) $m[1] * 12 + (int) $m[2] - 1 + $mois;
        $annee = intdiv($rang, 12);
        $numero = $rang % 12 + 1;
        $dernier = (int) (new \DateTimeImmutable(\sprintf('%04d-%02d-01', $annee, $numero)))->format('t');

        return \sprintf('%04d-%02d-%02d', $annee, $numero, min((int) $m[3], $dernier));
    }
}
