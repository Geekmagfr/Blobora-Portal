<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Applique la règle familiale aux dates officielles de vacances scolaires. */
final class PartageVacances
{
    /**
     * @param list<JourCalcule> $jours
     * @param list<PeriodeScolaire> $periodes
     * @param array{mode: string, parent_debut: string, dates?: list<array{debut: string, fin: string, parent: string}>} $regle
     *
     * @return list<JourCalcule>
     */
    public function appliquer(array $jours, array $periodes, array $regle): array
    {
        $mode = $regle['mode'] ?? 'aucun';
        if ('aucun' === $mode) {
            return $jours;
        }
        usort($periodes, static fn (PeriodeScolaire $a, PeriodeScolaire $b): int => $a->debut <=> $b->debut);
        $datesPersonnalisees = $regle['dates'] ?? [];
        $resultat = [];
        foreach ($jours as $jour) {
            $parent = null;
            if ('personnalise' === $mode) {
                foreach ($datesPersonnalisees as $date) {
                    if ($jour->date->format('Y-m-d') >= $date['debut'] && $jour->date->format('Y-m-d') <= $date['fin']) {
                        $parent = $date['parent'];
                    }
                }
            } else {
                foreach ($periodes as $index => $periode) {
                    if (!$periode->contient($jour->date)) {
                        continue;
                    }
                    $premier = 'b' === ($regle['parent_debut'] ?? 'a') ? 'b' : 'a';
                    if ('alternee' === $mode) {
                        $parent = 0 === $index % 2 ? $premier : ('a' === $premier ? 'b' : 'a');
                    } elseif ('moitie' === $mode) {
                        $nombre = (int) $periode->debut->diff($periode->reprise)->format('%a');
                        $deuxiemeDebut = $periode->debut->modify('+'.(int) ceil($nombre / 2).' days');
                        $parent = $jour->date < $deuxiemeDebut ? $premier : ('a' === $premier ? 'b' : 'a');
                    }
                    break;
                }
            }
            if (null === $parent || !$jour->connu) {
                $resultat[] = $jour;
                continue;
            }
            $debut = $jour->date->setTime(0, 0);
            $fin = $debut->modify('+1 day');
            $equivalent = ($fin->getTimestamp() - $debut->getTimestamp()) / 86400;
            $resultat[] = new JourCalcule($jour->date, 'a' === $parent ? $equivalent : 0.0, 'b' === $parent ? $equivalent : 0.0, $parent);
        }

        return $resultat;
    }

    /** @return list<array{debut: string, fin: string, parent: string}> */
    public function analyserDates(string $texte): array
    {
        $dates = [];
        foreach (array_filter(array_map('trim', explode(';', $texte)), static fn (string $x): bool => '' !== $x) as $bloc) {
            if (1 !== preg_match('/^(\d{4}-\d{2}-\d{2})\s*\/\s*(\d{4}-\d{2}-\d{2})\s*:\s*([ab])$/D', $bloc, $correspondances)) {
                throw new \InvalidArgumentException('Date personnalisée invalide.');
            }
            $debut = self::dateValide($correspondances[1]);
            $fin = self::dateValide($correspondances[2]);
            if (null === $debut || null === $fin || $fin < $debut) {
                throw new \InvalidArgumentException('Date personnalisée invalide.');
            }
            $dates[] = ['debut' => $correspondances[1], 'fin' => $correspondances[2], 'parent' => $correspondances[3]];
        }

        return $dates;
    }

    private static function dateValide(string $valeur): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur, new \DateTimeZone('Europe/Paris'));
        $erreurs = \DateTimeImmutable::getLastErrors();

        return false !== $date && (false === $erreurs || (0 === $erreurs['warning_count'] && 0 === $erreurs['error_count'])) && $date->format('Y-m-d') === $valeur ? $date : null;
    }
}
