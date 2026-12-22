<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Référentiel métropolitain officiel versionné; aucune date non publiée n'est extrapolée. */
final class CalendrierScolaireOfficiel
{
    private const SOURCE_2026 = 'Service-Public / arrêté du 22 octobre 2025, calendrier scolaire 2026-2027';
    private const SOURCE_2027 = 'Service-Public / arrêté du 21 juillet 2026, calendrier scolaire 2027-2028';

    /** @return list<PeriodeScolaire> */
    public function periodes(string $zone, int $anneeDebut): array
    {
        $zone = strtoupper($zone);
        $donnees = match ([$zone, $anneeDebut]) {
            ['A', 2026] => [['Toussaint', '2026-10-17', '2026-11-02'], ['Noël', '2026-12-19', '2027-01-04'], ['Hiver', '2027-02-13', '2027-03-01'], ['Printemps', '2027-04-10', '2027-04-26'], ['Été', '2027-07-03', '2027-09-01'], ['Pont de l’Ascension', '2027-05-07', '2027-05-10']],
            ['B', 2026] => [['Toussaint', '2026-10-17', '2026-11-02'], ['Noël', '2026-12-19', '2027-01-04'], ['Hiver', '2027-02-20', '2027-03-08'], ['Printemps', '2027-04-17', '2027-05-03'], ['Été', '2027-07-03', '2027-09-01'], ['Pont de l’Ascension', '2027-05-07', '2027-05-10']],
            ['C', 2026] => [['Toussaint', '2026-10-17', '2026-11-02'], ['Noël', '2026-12-19', '2027-01-04'], ['Hiver', '2027-02-06', '2027-02-22'], ['Printemps', '2027-04-03', '2027-04-19'], ['Été', '2027-07-03', '2027-09-01'], ['Pont de l’Ascension', '2027-05-07', '2027-05-10']],
            ['CORSE', 2026] => [['Toussaint', '2026-10-17', '2026-11-02'], ['Noël', '2026-12-19', '2027-01-04'], ['Hiver', '2027-02-13', '2027-03-01'], ['Printemps', '2027-04-10', '2027-04-26'], ['Été', '2027-07-03', '2027-09-03'], ['Pont de l’Ascension', '2027-05-05', '2027-05-10']],
            ['A', 2027], ['B', 2027], ['C', 2027] => $this->periodesMetropole2027($zone),
            default => throw new \OutOfBoundsException('Aucun calendrier officiel chargé pour cette zone et cette année scolaire.'),
        };
        $source = 2026 === $anneeDebut ? self::SOURCE_2026 : self::SOURCE_2027;
        $annee = $anneeDebut.'-'.($anneeDebut + 1);

        return array_map(static fn (array $p): PeriodeScolaire => new PeriodeScolaire($zone, $annee, $p[0], new \DateTimeImmutable($p[1], new \DateTimeZone('Europe/Paris')), new \DateTimeImmutable($p[2], new \DateTimeZone('Europe/Paris')), $source), $donnees);
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function periodesMetropole2027(string $zone): array
    {
        $hiver = ['A' => ['2028-02-19', '2028-03-06'], 'B' => ['2028-02-05', '2028-02-21'], 'C' => ['2028-02-12', '2028-02-28']][$zone];
        $printemps = ['A' => ['2028-04-22', '2028-05-09'], 'B' => ['2028-04-08', '2028-04-24'], 'C' => ['2028-04-15', '2028-05-02']][$zone];

        return [['Toussaint', '2027-10-23', '2027-11-08'], ['Noël', '2027-12-18', '2028-01-03'], ['Hiver', $hiver[0], $hiver[1]], ['Printemps', $printemps[0], $printemps[1]], ['Été', '2028-07-04', '2028-09-04'], ['Pont de l’Ascension', '2028-05-26', '2028-05-29']];
    }
}
