<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Coparentalite;

use Blobora\Modules\Coparentalite\Domain\CalculateurCalendrier;
use Blobora\Modules\Coparentalite\Domain\MotifGarde;
use Blobora\Modules\Coparentalite\Domain\PartageVacances;
use Blobora\Modules\Coparentalite\Domain\PeriodeScolaire;
use Blobora\Modules\Coparentalite\Domain\SegmentGarde;
use PHPUnit\Framework\TestCase;

final class PartageVacancesTest extends TestCase
{
    public function testPartageEnDeuxCommenceChezLeParentChoisi(): void
    {
        $fuseau = new \DateTimeZone('Europe/Paris');
        $motif = new MotifGarde(new \DateTimeImmutable('2026-10-17', $fuseau), [new SegmentGarde('b', 7)]);
        $periode = new PeriodeScolaire('A', '2026-2027', 'Toussaint', new \DateTimeImmutable('2026-10-17', $fuseau), new \DateTimeImmutable('2026-11-02', $fuseau), 'test');
        $jours = (new CalculateurCalendrier())->calculer($motif, $periode->debut, $periode->reprise->modify('-1 day'));

        $partages = (new PartageVacances())->appliquer($jours, [$periode], ['mode' => 'moitie', 'parent_debut' => 'a']);

        self::assertSame('a', $partages[0]->parentNuit);
        self::assertSame('a', $partages[7]->parentNuit);
        self::assertSame('b', $partages[8]->parentNuit);
        self::assertSame('b', $partages[15]->parentNuit);
    }

    public function testDatesPersonnaliseesSontInclusivesEtValidees(): void
    {
        $partage = new PartageVacances();
        $dates = $partage->analyserDates('2027-02-13/2027-02-20:a; 2027-02-21/2027-02-28:b');

        self::assertCount(2, $dates);
        self::assertSame('2027-02-20', $dates[0]['fin']);
        self::assertSame('b', $dates[1]['parent']);
        $this->expectException(\InvalidArgumentException::class);
        $partage->analyserDates('2027-02-30/2027-02-28:a');
    }
}
