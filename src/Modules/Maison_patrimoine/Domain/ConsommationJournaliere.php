<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Consommation par jour d'un compteur (SPECIFICATION §10.1).
 *
 * - Compteur à **consommation** : la valeur du relevé est celle du jour ; un jour sans relevé est inconnu.
 * - Compteur à **index** : l'écart entre deux relevés se répartit également sur les jours qui les
 *   séparent (le second compris), au millième, sans perte ni création de quantité. Avant le premier
 *   relevé, après le dernier, et entre un relevé et un changement de compteur, les jours sont inconnus.
 *
 * Un jour inconnu vaut null, jamais zéro.
 */
final class ConsommationJournaliere
{
    /**
     * @param list<Releve> $releves par date croissante
     *
     * @return array<string, ?int> date => millièmes, pour chaque jour de [du, au]
     */
    public static function parJour(ModeReleve $mode, array $releves, string $du, string $au): array
    {
        $jours = [];
        for ($d = new \DateTimeImmutable($du), $fin = new \DateTimeImmutable($au); $d <= $fin; $d = $d->modify('+1 day')) {
            $jours[$d->format('Y-m-d')] = null;
        }
        if (ModeReleve::Consommation === $mode) {
            foreach ($releves as $r) {
                if (\array_key_exists($r->date, $jours)) {
                    $jours[$r->date] = $r->valeur;
                }
            }

            return $jours;
        }
        for ($i = 1, $n = \count($releves); $i < $n; ++$i) {
            [$avant, $apres] = [$releves[$i - 1], $releves[$i]];
            if ($apres->changement || $apres->date < $du || $avant->date >= $au) {
                continue;
            }
            $debut = new \DateTimeImmutable($avant->date);
            $nombre = (int) $debut->diff(new \DateTimeImmutable($apres->date))->days;
            $ecart = $apres->valeur - $avant->valeur;
            for ($k = 1; $k <= $nombre; ++$k) {
                $date = $debut->modify('+'.$k.' days')->format('Y-m-d');
                if (\array_key_exists($date, $jours)) {
                    $jours[$date] = intdiv($ecart * $k, $nombre) - intdiv($ecart * ($k - 1), $nombre);
                }
            }
        }

        return $jours;
    }

    /**
     * Un index doit croître avec la date, sauf au changement de compteur.
     *
     * @param list<Releve> $releves relevés existants, par date croissante, sans celui du même jour
     *
     * @return ?string clé d'erreur : index inférieur au relevé précédent, ou supérieur au suivant
     */
    public static function controlerIndex(array $releves, Releve $nouveau): ?string
    {
        $precedent = null;
        $suivant = null;
        foreach ($releves as $r) {
            if ($r->date < $nouveau->date) {
                $precedent = $r;
            } elseif ($r->date > $nouveau->date && null === $suivant) {
                $suivant = $r;
            }
        }
        if (null !== $precedent && !$nouveau->changement && $nouveau->valeur < $precedent->valeur) {
            return 'index_inferieur';
        }
        if (null !== $suivant && !$suivant->changement && $suivant->valeur < $nouveau->valeur) {
            return 'index_superieur';
        }

        return null;
    }
}
