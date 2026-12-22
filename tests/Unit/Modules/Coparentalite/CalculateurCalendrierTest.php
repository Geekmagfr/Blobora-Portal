<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Coparentalite;

use Blobora\Modules\Coparentalite\Domain\CalculateurCalendrier;
use Blobora\Modules\Coparentalite\Domain\MotifGarde;
use Blobora\Modules\Coparentalite\Domain\RythmesStandards;
use Blobora\Modules\Coparentalite\Domain\SegmentGarde;
use PHPUnit\Framework\TestCase;

final class CalculateurCalendrierTest extends TestCase
{
    public function testPassageEnFinDeJourFractionneLesEquivalentsEtCompteLaNuitSuivante(): void
    {
        $motif = new MotifGarde(new \DateTimeImmutable('2026-01-01', new \DateTimeZone('Europe/Paris')), [
            new SegmentGarde('a', 2, '16:45'),
            new SegmentGarde('b', 2, '16:45'),
        ]);

        $jours = (new CalculateurCalendrier())->calculer($motif,
            new \DateTimeImmutable('2026-01-03', new \DateTimeZone('Europe/Paris')),
            new \DateTimeImmutable('2026-01-03', new \DateTimeZone('Europe/Paris')));

        self::assertEqualsWithDelta(16.75 / 24, $jours[0]->joursA, 0.000001);
        self::assertEqualsWithDelta(7.25 / 24, $jours[0]->joursB, 0.000001);
        self::assertSame('b', $jours[0]->parentNuit);
    }

    public function testDateAvantLeDepartEstNonAttribuee(): void
    {
        $motif = new MotifGarde(new \DateTimeImmutable('2026-01-02', new \DateTimeZone('Europe/Paris')), [new SegmentGarde('a', 7)]);
        $jour = (new CalculateurCalendrier())->calculer($motif,
            new \DateTimeImmutable('2026-01-01', new \DateTimeZone('Europe/Paris')),
            new \DateTimeImmutable('2026-01-01', new \DateTimeZone('Europe/Paris')))[0];

        self::assertFalse($jour->connu);
        self::assertNull($jour->parentNuit);
        self::assertSame(0.0, $jour->joursA);
        self::assertSame(0.0, $jour->joursB);
    }

    public function testExceptionAcceptéeRemplaceLeParentDeLaDateEntiere(): void
    {
        $motif = new MotifGarde(new \DateTimeImmutable('2027-01-01', new \DateTimeZone('Europe/Paris')), [new SegmentGarde('a', 7)]);
        $calculateur = new CalculateurCalendrier();
        $jours = $calculateur->calculer($motif,
            new \DateTimeImmutable('2027-01-03', new \DateTimeZone('Europe/Paris')),
            new \DateTimeImmutable('2027-01-03', new \DateTimeZone('Europe/Paris')));
        $jour = $calculateur->appliquerExceptions($jours, ['2027-01-03' => 'b'])[0];

        self::assertSame('b', $jour->parentNuit);
        self::assertSame(0.0, $jour->joursA);
        self::assertSame(1.0, $jour->joursB);
    }

    public function testLeRythmeWeekEndAlterneChangeDeParentChaqueWeekEnd(): void
    {
        $segments = array_map(static fn (array $segment): SegmentGarde => new SegmentGarde($segment['parent'], $segment['jours'], $segment['heure_passage']), RythmesStandards::tous()['weekend_alterne']);
        $motif = new MotifGarde(new \DateTimeImmutable('2026-12-21', new \DateTimeZone('Europe/Paris')), $segments);
        $jours = (new CalculateurCalendrier())->calculer($motif,
            new \DateTimeImmutable('2026-12-26', new \DateTimeZone('Europe/Paris')),
            new \DateTimeImmutable('2027-01-17', new \DateTimeZone('Europe/Paris')));
        $weekends = [];
        foreach ($jours as $jour) {
            if ('6' === $jour->date->format('N')) {
                $weekends[] = $jour->parentNuit;
            }
        }

        self::assertSame(['b', 'a', 'b', 'a'], $weekends);
    }
}
