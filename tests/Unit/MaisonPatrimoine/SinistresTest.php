<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\BilanSinistre;
use Blobora\Modules\Maison_patrimoine\Domain\EtatSinistre;
use PHPUnit\Framework\TestCase;

/** MAI-05 — reste à charge d'un sinistre (SPECIFICATION §7). */
final class SinistresTest extends TestCase
{
    public function testResteACharge(): void
    {
        self::assertSame(['depenses' => 0, 'percues' => 0, 'attendues' => 0, 'reste' => 0], BilanSinistre::calculer([]));
        $montants = [
            ['nature' => 'depense', 'montant' => 120_000, 'percue' => true],
            ['nature' => 'depense', 'montant' => 30_050, 'percue' => true],
            ['nature' => 'indemnisation', 'montant' => 100_000, 'percue' => true],
            ['nature' => 'indemnisation', 'montant' => 25_000, 'percue' => false],
        ];
        self::assertSame(['depenses' => 150_050, 'percues' => 100_000, 'attendues' => 25_000, 'reste' => 50_050], BilanSinistre::calculer($montants));
        // Indemnisé au-delà des dépenses : le reste à charge devient négatif, sans être caché.
        self::assertSame(-5_000, BilanSinistre::calculer([['nature' => 'depense', 'montant' => 10_000, 'percue' => true], ['nature' => 'indemnisation', 'montant' => 15_000, 'percue' => true]])['reste']);
    }

    public function testEtats(): void
    {
        self::assertTrue(EtatSinistre::Expertise->enCours());
        self::assertFalse(EtatSinistre::Clos->enCours());
        self::assertSame(['ouvert', 'declare', 'expertise', 'indemnise', 'clos'], array_map(static fn (EtatSinistre $e): string => $e->value, EtatSinistre::cases()));
    }
}
