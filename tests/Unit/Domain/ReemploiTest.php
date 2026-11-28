<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Domain;

use Blobora\Modules\Stock\Domain\Statistiques\Reemploi;
use PHPUnit\Framework\TestCase;

/** Taux de réemploi : vendus + donnés / sortis (décision du 21/11/2026). */
final class ReemploiTest extends TestCase
{
    public function testTaux(): void
    {
        self::assertNull(Reemploi::taux([]));
        self::assertSame(75.0, Reemploi::taux(['vendu' => 2, 'donne' => 1, 'detruit' => 1]));
        self::assertSame(0.0, Reemploi::taux(['perdu_vole' => 3]));
        self::assertSame(33.3, Reemploi::taux(['vendu' => 1, 'transfere' => 1, 'rendu_proprietaire' => 1]));
    }
}
