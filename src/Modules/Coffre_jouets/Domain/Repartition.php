<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Répartition du prix d'acquisition entre les proches qui offrent un jouet
 * (SPECIFICATION §4.2.2, décision d'Eric du 11/12/2026) : parts égales par défaut,
 * le reste d'arrondi allant au premier proche ; une répartition saisie doit égaler le prix.
 */
final class Repartition
{
    /**
     * Parts égales, en centimes, dans l'ordre des proches.
     *
     * @return list<int>
     */
    public static function egale(int $prix, int $nombre): array
    {
        if ($nombre < 1) {
            return [];
        }
        $part = intdiv($prix, $nombre);
        $parts = array_fill(0, $nombre, $part);
        $parts[0] += $prix - $part * $nombre;

        return $parts;
    }

    /**
     * Vrai si les parts saisies (centimes) égalent exactement le prix.
     *
     * @param list<int> $parts
     */
    public static function valide(array $parts, int $prix): bool
    {
        foreach ($parts as $part) {
            if ($part < 0) {
                return false;
            }
        }

        return array_sum($parts) === $prix;
    }
}
