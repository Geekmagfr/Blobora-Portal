<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Coparentalite;

use Blobora\Modules\Coparentalite\Domain\JoursFeriesFrance;
use PHPUnit\Framework\TestCase;

final class JoursFeriesFranceTest extends TestCase
{
    public function testFeriesMobilesNeDependentPasDeExtensionCalendar(): void
    {
        $jours = (new JoursFeriesFrance())->pourAnnee(2027);
        $mobiles = array_values(array_filter($jours, static fn ($jour): bool => str_contains($jour->libelle, 'Pâques') || str_contains($jour->libelle, 'Ascension') || str_contains($jour->libelle, 'Pentecôte')));

        self::assertSame(['2027-03-29', '2027-05-06', '2027-05-17'], array_map(static fn ($jour): string => $jour->date->format('Y-m-d'), $mobiles));
    }
}
