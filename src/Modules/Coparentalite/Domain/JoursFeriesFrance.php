<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Jours fériés légaux nationaux et calendrier local d'Alsace-Moselle. */
final class JoursFeriesFrance
{
    /** @return list<JourFerie> */
    public function pourAnnee(int $annee, ?string $departement = null): array
    {
        if ($annee < 1900 || $annee > 2200) {
            throw new \InvalidArgumentException('Année hors limites.');
        }
        $zone = new \DateTimeZone('Europe/Paris');
        $fixes = [
            '01-01' => 'Jour de l’an', '05-01' => 'Fête du Travail', '05-08' => 'Victoire 1945',
            '07-14' => 'Fête nationale', '08-15' => 'Assomption', '11-01' => 'Toussaint',
            '11-11' => 'Armistice 1918', '12-25' => 'Noël',
        ];
        $jours = [];
        foreach ($fixes as $date => $libelle) {
            $jours[] = new JourFerie(new \DateTimeImmutable($annee.'-'.$date, $zone), $libelle);
        }
        $paques = (new \DateTimeImmutable($annee.'-03-21 12:00:00', $zone))->modify('+'.easter_days($annee).' days');
        $jours[] = new JourFerie($paques->modify('+1 day')->setTime(0, 0), 'Lundi de Pâques');
        $jours[] = new JourFerie($paques->modify('+39 days')->setTime(0, 0), 'Ascension');
        $jours[] = new JourFerie($paques->modify('+50 days')->setTime(0, 0), 'Lundi de Pentecôte');
        if (\in_array($departement, ['57', '67', '68'], true)) {
            $jours[] = new JourFerie($paques->modify('-2 days')->setTime(0, 0), 'Vendredi saint (Alsace-Moselle)', true);
            $jours[] = new JourFerie(new \DateTimeImmutable($annee.'-12-26', $zone), 'Saint-Étienne (Alsace-Moselle)', true);
        }
        usort($jours, static fn (JourFerie $a, JourFerie $b): int => $a->date <=> $b->date);

        return $jours;
    }
}
