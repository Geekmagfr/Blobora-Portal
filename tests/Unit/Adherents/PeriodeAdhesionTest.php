<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Adherents;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Adherents\Domain\Periode;

/** 12 mois glissants, renouvellement anticipé, recalcul (modules/adherents/SPECIFICATION.md §4.2, §13). */
final class PeriodeAdhesionTest extends TestCase
{
    private static function d(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    public function testDouzeMoisGlissants(): void
    {
        self::assertSame('2027-11-26', Periode::fin(self::d('2026-11-27'))->format('Y-m-d'));
        self::assertSame('2027-12-31', Periode::fin(self::d('2027-01-01'))->format('Y-m-d'));
        self::assertSame('2029-02-28', Periode::fin(self::d('2028-02-29'))->format('Y-m-d'), '29 février : fin le 28 février');
        self::assertSame('2027-01-30', Periode::fin(self::d('2026-01-31'))->format('Y-m-d'));
    }

    public function testRenouvellementAnticipeEtTardif(): void
    {
        // Renouvelé le 01/11/2027 alors que l'adhésion courait jusqu'au 26/11/2027.
        $debut = Periode::debut(self::d('2027-11-01'), self::d('2027-11-26'));
        self::assertSame(['2027-11-27', '2028-11-26'], [$debut->format('Y-m-d'), Periode::fin($debut)->format('Y-m-d')]);
        // Renouvelé après expiration : la nouvelle part du jour du paiement.
        self::assertSame('2028-01-15', Periode::debut(self::d('2028-01-15'), self::d('2027-11-26'))->format('Y-m-d'));
        self::assertSame('2026-11-27', Periode::debut(self::d('2026-11-27'), null)->format('Y-m-d'));
    }

    public function testRecalculApresAnnulation(): void
    {
        // Trois paiements enchaînés ; le premier est annulé : les autres avancent.
        $suite = Periode::enchainer([['id' => 2, 'paye_le' => self::d('2027-11-01')], ['id' => 3, 'paye_le' => self::d('2027-12-01')]]);
        self::assertSame(['2027-11-01', '2028-10-31'], [$suite[2]['debut']->format('Y-m-d'), $suite[2]['fin']->format('Y-m-d')]);
        self::assertSame(['2028-11-01', '2029-10-31'], [$suite[3]['debut']->format('Y-m-d'), $suite[3]['fin']->format('Y-m-d')]);
    }

    public function testStatut(): void
    {
        $jour = self::d('2026-11-27');
        self::assertSame('jamais', Periode::statut(null, $jour, 30));
        self::assertSame('expiree', Periode::statut(self::d('2026-11-26'), $jour, 30));
        self::assertSame('expire_bientot', Periode::statut(self::d('2026-11-27'), $jour, 30));
        self::assertSame('expire_bientot', Periode::statut(self::d('2026-12-26'), $jour, 30));
        self::assertSame('a_jour', Periode::statut(self::d('2026-12-27'), $jour, 30));
    }
}
