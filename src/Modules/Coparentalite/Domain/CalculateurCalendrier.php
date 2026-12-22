<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Résout les passages à l'heure locale et répartit les durées en jours équivalents de 24 h. */
final class CalculateurCalendrier
{
    /** @return list<JourCalcule> */
    public function calculer(MotifGarde $motif, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        if ($au < $du) {
            throw new \InvalidArgumentException('La fin de période précède son début.');
        }
        $zone = new \DateTimeZone($motif->zone);
        $premier = $du->setTimezone($zone)->setTime(0, 0);
        $dernier = $au->setTimezone($zone)->setTime(0, 0);
        $debutMotif = $motif->dateDepart->setTimezone($zone)->setTime(0, 0);
        $jours = [];
        for ($date = $premier; $date <= $dernier; $date = $date->modify('+1 day')) {
            $index = (int) $debutMotif->diff($date)->format('%r%a');
            $jours[] = $index < 0 ? new JourCalcule($date, 0.0, 0.0, null, false) : $this->calculerJour($motif, $date, $index);
        }

        return $jours;
    }

    /** @return array{jours_a: float, jours_b: float, nuits_a: int, nuits_b: int, dates_inconnues: int} */
    public function totaux(MotifGarde $motif, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $total = ['jours_a' => 0.0, 'jours_b' => 0.0, 'nuits_a' => 0, 'nuits_b' => 0, 'dates_inconnues' => 0];
        foreach ($this->calculer($motif, $du, $au) as $jour) {
            if (!$jour->connu) {
                ++$total['dates_inconnues'];
                continue;
            }
            $total['jours_a'] += $jour->joursA;
            $total['jours_b'] += $jour->joursB;
            ++$total['nuits_'.$jour->parentNuit];
        }

        return $total;
    }

    /**
     * @param list<JourCalcule> $jours
     * @param array<string, string> $exceptions date ISO => parent a/b
     *
     * @return list<JourCalcule>
     */
    public function appliquerExceptions(array $jours, array $exceptions): array
    {
        foreach ($jours as $index => $jour) {
            $parent = $exceptions[$jour->date->format('Y-m-d')] ?? null;
            if (!$jour->connu || null === $parent || !\in_array($parent, ['a', 'b'], true)) {
                continue;
            }
            $debut = $jour->date->setTime(0, 0);
            $fin = $debut->modify('+1 day');
            $equivalent = ($fin->getTimestamp() - $debut->getTimestamp()) / 86400;
            $jours[$index] = new JourCalcule($jour->date, 'a' === $parent ? $equivalent : 0.0, 'b' === $parent ? $equivalent : 0.0, $parent);
        }

        return $jours;
    }

    private function calculerJour(MotifGarde $motif, \DateTimeImmutable $date, int $index): JourCalcule
    {
        $segments = $motif->segments;
        $dureeCycle = $motif->dureeCycle();
        $dansCycle = $index % $dureeCycle;
        $position = null;
        $cumul = 0;
        $courant = $segments[0];
        $suivant = null;
        $passageAujourdhui = false;

        if (0 === $index) {
            $courant = $segments[0];
        } elseif (0 === $dansCycle) {
            $position = \count($segments) - 1;
            $courant = $segments[$position];
            $suivant = $segments[0];
            $passageAujourdhui = true;
        } else {
            foreach ($segments as $i => $segment) {
                $cumul += $segment->jours;
                if ($dansCycle < $cumul) {
                    $courant = $segment;
                    break;
                }
                if ($dansCycle === $cumul) {
                    $position = $i;
                    $courant = $segment;
                    $suivant = $segments[($i + 1) % \count($segments)];
                    $passageAujourdhui = true;
                    break;
                }
            }
        }

        $debut = $date->setTime(0, 0);
        $fin = $debut->modify('+1 day');
        $secondes = max(1, $fin->getTimestamp() - $debut->getTimestamp());
        $fractionA = 0.0;
        $fractionB = 0.0;
        $nuit = $courant->parent;
        if ($passageAujourdhui && null !== $suivant && null !== $position) {
            [$heure, $minute] = array_map('intval', explode(':', $courant->heurePassage));
            $passage = $debut->setTime($heure, $minute);
            $secondesAvant = max(0, min($secondes, $passage->getTimestamp() - $debut->getTimestamp()));
            $avant = $secondesAvant / 86400;
            $apres = ($secondes - $secondesAvant) / 86400;
            foreach ([[$courant->parent, $avant], [$suivant->parent, $apres]] as [$parent, $part]) {
                if ('a' === $parent) {
                    $fractionA += $part;
                } else {
                    $fractionB += $part;
                }
            }
            $nuit = $passage < $fin ? $suivant->parent : $courant->parent;
        } elseif ('a' === $courant->parent) {
            $fractionA = $secondes / 86400;
        } else {
            $fractionB = $secondes / 86400;
        }

        return new JourCalcule($date, $fractionA, $fractionB, $nuit);
    }
}
