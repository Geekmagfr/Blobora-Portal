<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Tiers\ConservationTiers;

/** Phase 17 — durées de conservation des données des tiers (SPECIFICATION.md §21). */
final class ConservationTiersTest extends TestCase
{
    public function testDurees(): void
    {
        $durees = ConservationTiers::depuisParametre(['donateur' => 3650, 'adherent' => 365, 'bizarre' => 12, 7 => 365]);
        self::assertSame(['donateur' => 3650, 'adherent' => 365], $durees, 'valeurs hors liste ignorées');
        self::assertSame(1095, ConservationTiers::dureePour([], $durees), '3 ans par défaut');
        self::assertSame(365, ConservationTiers::dureePour(['adherent'], $durees));
        self::assertSame(3650, ConservationTiers::dureePour(['adherent', 'donateur'], $durees), 'la plus longue');
        self::assertSame(1095, ConservationTiers::dureePour(['adherent', 'emprunteur'], $durees), 'qualité sans réglage : durée par défaut');
        self::assertSame('2029-11-20', ConservationTiers::echeance(new \DateTimeImmutable('2026-11-21'), 1095)->format('Y-m-d'));
        self::assertSame([], ConservationTiers::depuisParametre('rien'));
    }
}
