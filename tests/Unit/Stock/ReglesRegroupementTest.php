<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Qr\CodeQr;
use PortailAsso\Modules\Stock\Domain\Regroupement\ReglesRegroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\Regroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\TypeRegroupement;

/** Phase 15 — saisie d'un regroupement, lecture des codes saisis ou scannés, codes lisibles, QR code. */
final class ReglesRegroupementTest extends TestCase
{
    public function testSaisie(): void
    {
        self::assertSame([['nom' => 'Kit enfant', 'description' => null], []], ReglesRegroupement::valider(['nom' => '  Kit enfant ', 'description' => ' ']));
        self::assertSame(['nom' => 'stock.regroupements.erreurs.nom'], ReglesRegroupement::valider(['nom' => ''])[1]);
        self::assertSame(['nom' => 'stock.regroupements.erreurs.trop_long'], ReglesRegroupement::valider(['nom' => str_repeat('a', 101)])[1]);
    }

    public function testCodes(): void
    {
        self::assertSame(['VELO-000001', 'ACC-000004', 'XYZ'], ReglesRegroupement::codes("velo-000001\n https://portail.exemple/objets/ACC-000004/ ; VELO-000001,xyz"));
        self::assertSame(['VELO-000002'], ReglesRegroupement::codes(['VELO-000002', 12, '']));
        self::assertSame([], ReglesRegroupement::codes(null));
    }

    public function testCodesLisibles(): void
    {
        self::assertSame('ENS-000003', Regroupement::codeDe(TypeRegroupement::Ensemble, 3));
        self::assertSame('LOT-000127', Regroupement::codeDe(TypeRegroupement::Lot, 127));
        self::assertSame(TypeRegroupement::Lot, TypeRegroupement::depuisCode('lot-000001'));
        self::assertNull(TypeRegroupement::depuisCode('VELO-000001'));
    }

    public function testQrCodeSvg(): void
    {
        $svg = CodeQr::svg('https://portail.exemple/objets/VELO-000001', 120, 'QR code de <VELO>');
        self::assertStringStartsWith('<svg class="qr" role="img" aria-label="QR code de &lt;VELO&gt;"', $svg);
        self::assertStringNotContainsString('<?xml', $svg);
        self::assertStringNotContainsString('<script', $svg);
        self::assertNotSame($svg, CodeQr::svg('https://portail.exemple/objets/VELO-000002', 120, 'QR code de <VELO>'), 'contenu différent, QR différent');
        self::assertStringContainsString('aria-hidden="true"', CodeQr::svg('x'));
    }
}
