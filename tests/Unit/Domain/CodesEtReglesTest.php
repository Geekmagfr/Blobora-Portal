<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Codes;
use PortailAsso\Modules\Stock\Domain\Famille;
use PortailAsso\Modules\Stock\Domain\ReferentielInvalide;
use PortailAsso\Modules\Stock\Domain\ReglesReferentiels;

final class CodesEtReglesTest extends TestCase
{
    public function testCodeDeduitDuLibelle(): void
    {
        self::assertSame('tres_bon', Codes::depuisLibelle('Très bon'));
        self::assertSame('materiel_d_atelier', Codes::depuisLibelle("Matériel d'atelier"));
        self::assertSame('v_2_roues', Codes::depuisLibelle('2 roues'));
        self::assertSame('valeur', Codes::depuisLibelle('!!!'));
        self::assertSame('trottinette', Codes::depuisLibelle('Trottinette électrique', 11));
        self::assertSame('bon_3', Codes::libre('bon', static fn (string $c): bool => \in_array($c, ['bon', 'bon_2'], true)));
    }

    public function testCouleur(): void
    {
        self::assertSame('#2e7d32', Codes::couleur(' #2E7D32 '));
        self::assertNull(Codes::couleur(''));
        $this->expectException(\InvalidArgumentException::class);
        Codes::couleur('vert');
    }

    public function testReglesDesReferentiels(): void
    {
        self::assertSame('Vélo cargo', ReglesReferentiels::libelle("  Vélo \n cargo "));
        self::assertSame('TROT', ReglesReferentiels::prefixe(' trot '));
        self::assertNull(ReglesReferentiels::texteLibre('   '));
        foreach (['V', '1VELO', 'VELO-1', 'TROPLONGPREF', ''] as $mauvais) {
            try {
                ReglesReferentiels::prefixe($mauvais);
                self::fail('Préfixe accepté : '.$mauvais);
            } catch (ReferentielInvalide $e) {
                self::assertSame('stock.referentiels.erreurs.prefixe', $e->cleMessage);
            }
        }
        $this->expectException(ReferentielInvalide::class);
        ReglesReferentiels::libelle(str_repeat('a', 101));
    }

    public function testCodeObjetEtPrefixeFige(): void
    {
        $famille = new Famille(1, 'velo', 'Vélo', 'VELO', 1, true, 10, true, 1);
        self::assertSame('VELO-000123', $famille->codeObjet(123));
        self::assertTrue($famille->prefixeModifiable());
        self::assertFalse((new Famille(1, 'velo', 'Vélo', 'VELO', 2, true, 10, true, 1))->prefixeModifiable());
    }
}
