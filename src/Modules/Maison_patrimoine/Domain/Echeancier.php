<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Échéances d'un frais fixe (SPECIFICATION §8) : la première, puis une tous les
 * `Periodicite::mois()` mois, jusqu'à la date de fin si elle existe. Chaque échéance part de
 * la première, pour garder son quantième : un 31 janvier mensuel donne 28 février, 31 mars.
 * Le montant d'une échéance est le dernier dont la date d'effet la précède ou l'égale ; un
 * nouveau montant ne change donc aucune échéance passée.
 */
final class Echeancier
{
    /**
     * Dates des échéances comprises entre $du et $au, bornes comprises.
     *
     * @return list<string>
     */
    public static function dates(string $premiere, Periodicite $periodicite, ?string $fin, string $du, string $au): array
    {
        $limite = null === $fin || $fin > $au ? $au : $fin;
        if ($limite < $premiere || $limite < $du) {
            return [];
        }
        $pas = $periodicite->mois();
        // On saute directement près de $du : jamais plus d'une boucle par échéance retenue.
        $rang = max(0, intdiv(self::moisEntre($premiere, $du), $pas) - 1);
        $dates = [];
        for (;; ++$rang) {
            $date = self::decaler($premiere, $rang * $pas);
            if ($date > $limite) {
                return $dates;
            }
            if ($date >= $du) {
                $dates[] = $date;
            }
        }
    }

    /** Prochaine échéance à partir de $date incluse ; null si le frais est résilié avant. */
    public static function prochaine(string $premiere, Periodicite $periodicite, ?string $fin, string $date): ?string
    {
        $max = self::decaler(max($date, $premiere), $periodicite->mois());

        return self::dates($premiere, $periodicite, $fin, $date, $max)[0] ?? null;
    }

    /**
     * Montant en vigueur à une date.
     *
     * @param list<array{date_effet: string, centimes: int}> $montants triés par date d'effet
     */
    public static function montantA(array $montants, string $date): ?int
    {
        $retenu = null;
        foreach ($montants as $m) {
            if ($m['date_effet'] > $date) {
                break;
            }
            $retenu = $m['centimes'];
        }

        return $retenu;
    }

    /**
     * Échéances d'une période avec leur montant.
     *
     * @param list<array{date_effet: string, centimes: int}> $montants triés par date d'effet
     *
     * @return list<array{date: string, centimes: ?int}>
     */
    public static function echeances(string $premiere, Periodicite $periodicite, ?string $fin, array $montants, string $du, string $au): array
    {
        return array_map(static fn (string $d): array => ['date' => $d, 'centimes' => self::montantA($montants, $d)], self::dates($premiere, $periodicite, $fin, $du, $au));
    }

    /**
     * Total d'une période = somme des échéances qui y tombent.
     *
     * @param list<array{date_effet: string, centimes: int}> $montants triés par date d'effet
     */
    public static function total(string $premiere, Periodicite $periodicite, ?string $fin, array $montants, string $du, string $au): int
    {
        return array_sum(array_map(static fn (array $e): int => $e['centimes'] ?? 0, self::echeances($premiere, $periodicite, $fin, $montants, $du, $au)));
    }

    /** Date + $mois mois, quantième gardé ou ramené au dernier jour du mois. */
    private static function decaler(string $date, int $mois): string
    {
        [$a, $m, $j] = array_map('intval', explode('-', $date));
        $rang = $a * 12 + $m - 1 + $mois;
        $annee = intdiv($rang, 12);
        $numero = $rang % 12 + 1;
        $dernier = (int) (new \DateTimeImmutable(\sprintf('%04d-%02d-01', $annee, $numero)))->format('t');

        return \sprintf('%04d-%02d-%02d', $annee, $numero, min($j, $dernier));
    }

    private static function moisEntre(string $debut, string $fin): int
    {
        [$a1, $m1] = array_map('intval', explode('-', $debut));
        [$a2, $m2] = array_map('intval', explode('-', $fin));

        return max(0, ($a2 - $a1) * 12 + $m2 - $m1);
    }
}
