<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\CoffreJouets;

use Blobora\Modules\Coffre_jouets\Domain\ReglesPret;
use PHPUnit\Framework\TestCase;

/** JOU-05 — règles du prêt d'un jouet (SPECIFICATION §4.5). */
final class ReglesPretTest extends TestCase
{
    public function testDates(): void
    {
        self::assertSame([], ReglesPret::verifier('2026-12-01', '2026-12-31', '2026-12-12'));
        self::assertArrayHasKey('date_debut', ReglesPret::verifier('2026-12-13', '2026-12-31', '2026-12-12'), 'pas de réservation');
        self::assertArrayHasKey('retour_prevu', ReglesPret::verifier('2026-12-10', '2026-12-09', '2026-12-12'));
        self::assertArrayHasKey('date_debut', ReglesPret::verifier(null, '2026-12-09', '2026-12-12'));
        self::assertNull(ReglesPret::date('2026-02-30'));
        self::assertSame('2027-01-11', ReglesPret::retourPropose('2026-12-12', 30));
        self::assertSame(1, ReglesPret::duree('0'));
        self::assertSame(365, ReglesPret::duree(9999));
        self::assertSame(30, ReglesPret::duree('abc'));
    }

    public function testRetardEtRappel(): void
    {
        self::assertTrue(ReglesPret::enRetard('2026-12-11', null, '2026-12-12'));
        self::assertFalse(ReglesPret::enRetard('2026-12-12', null, '2026-12-12'), 'le jour prévu n\'est pas un retard');
        self::assertFalse(ReglesPret::enRetard('2026-12-01', '2026-12-05', '2026-12-12'), 'rendu');
        self::assertTrue(ReglesPret::rappelDu('2026-12-01', null, '2026-12-12'));
        self::assertFalse(ReglesPret::rappelDu('2026-12-01', '2026-12-10', '2026-12-12'), 'au plus une fois par semaine');
        self::assertTrue(ReglesPret::rappelDu('2026-12-01', '2026-12-05', '2026-12-12'));
    }
}
