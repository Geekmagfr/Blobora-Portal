<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Cloud;

use Blobora\Modules\Cloud\Domain\HorlogeLauncher;
use PHPUnit\Framework\TestCase;

/** CLD-20 — heure du serveur transmise à la maquette Launcher. */
final class HorlogeLauncherTest extends TestCase
{
    public function testHeureJourEtDelaiJusquALaMinuteSuivante(): void
    {
        $instantane = HorlogeLauncher::instantane(new \DateTimeImmutable('2026-12-14 09:05:42.250000', new \DateTimeZone('Europe/Paris')));

        self::assertSame('09:05', $instantane['time']);
        self::assertSame('Lundi · mode jour', $instantane['date']);
        self::assertSame(17750, $instantane['nextRefreshMs']);
    }

    public function testModeNuitDeVingtHeuresASixHeures(): void
    {
        $fuseau = new \DateTimeZone('Europe/Paris');

        self::assertSame('Dimanche · mode nuit', HorlogeLauncher::instantane(new \DateTimeImmutable('2026-12-13 20:00:00', $fuseau))['date']);
        self::assertSame('Dimanche · mode nuit', HorlogeLauncher::instantane(new \DateTimeImmutable('2026-12-13 05:59:59', $fuseau))['date']);
        self::assertSame('Dimanche · mode jour', HorlogeLauncher::instantane(new \DateTimeImmutable('2026-12-13 06:00:00', $fuseau))['date']);
    }

    public function testDelaiMinimalDUneSeconde(): void
    {
        self::assertSame(1000, HorlogeLauncher::instantane(new \DateTimeImmutable('2026-12-13 12:00:59.900000'))['nextRefreshMs']);
    }
}
