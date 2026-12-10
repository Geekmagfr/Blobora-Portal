<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Kernel;

use Blobora\Core\Kernel\Kernel;
use PHPUnit\Framework\TestCase;

/** CORE-43 et ACCEPTANCE_TESTS 4.11 — aucun jeton porté par le chemin n'atteint un log. */
final class CheminSansSecretTest extends TestCase
{
    public function testLesJetonsDuCheminSontMasques(): void
    {
        $jeton = str_repeat('aZ0_-', 8).'abc';
        self::assertSame('/mot-de-passe/nouveau/***', Kernel::cheminSansSecret('/mot-de-passe/nouveau/'.$jeton));
        self::assertSame('/cron/***', Kernel::cheminSansSecret('/cron/'.str_repeat('f', 64)));
    }

    public function testLesAutresCheminsSontInchanges(): void
    {
        foreach (['/', '/mot-de-passe/oublie', '/mot-de-passe/nouveau', '/admin/cron/x', '/stock/objets/12'] as $chemin) {
            self::assertSame($chemin, Kernel::cheminSansSecret($chemin));
        }
    }
}
