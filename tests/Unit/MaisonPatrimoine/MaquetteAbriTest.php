<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\Plan\CalculAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\Maquette;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\MaquetteAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\ParametresAbri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** MAI-14 — maquette 3D de l'abri : volumes, export COLLADA et données de la visionneuse (SPECIFICATION §4.8). */
final class MaquetteAbriTest extends TestCase
{
    /** @param array<string, int|float|string> $reglages */
    private static function maquette(array $reglages = []): Maquette
    {
        [$parametres, $erreurs] = ParametresAbri::lire($reglages);
        self::assertSame([], $erreurs);

        return (new MaquetteAbri(new CalculAbri($parametres), static fn (string $cle, array $p = []): string => $cle.('' === implode('', $p) ? '' : ' '.implode(' ', $p))))->maquette();
    }

    public function testLAbriDOrigineSuitLesCotesDesPlanches(): void
    {
        $m = self::maquette();
        $c = new CalculAbri(ParametresAbri::parDefaut());
        self::assertSame(MaquetteAbri::CALQUES, $m->calques());
        [$min, $max] = $m->encombrement();
        // Plus haut point : relevé des bandeaux de rive, 22 en avant de la hauteur maximale cotée sur les façades.
        self::assertEqualsWithDelta($c->hauteurMaximale() + 22 * $c->pente, $max[2], 1);
        self::assertEqualsWithDelta(-560, $min[2], .01);
        $donnees = $m->donnees(static fn (string $cle): string => $cle);
        $plancher = array_values(array_filter($donnees['calques'], static fn (array $calque): bool => 'plancher' === $calque['cle']))[0];
        $ctbx = array_values(array_filter($plancher['maillages'], static fn (array $maillage): bool => 'ctbx' === $maillage['matiere']))[0]['positions'];
        self::assertSame(300.0, max(array_filter($ctbx, static fn (int $i): bool => 2 === $i % 3, \ARRAY_FILTER_USE_KEY)));
        // OSB avant monté jusqu'au-dessus des chevrons, comme sur la coupe.
        $osb = array_values(array_filter($donnees['calques'], static fn (array $calque): bool => 'osb' === $calque['cle']))[0]['maillages'][0]['positions'];
        self::assertEqualsWithDelta(300 + $c->sousFace(-12) + $c->chevronVertical(), max(array_filter($osb, static fn (int $i): bool => 2 === $i % 3, \ARRAY_FILTER_USE_KEY)), .1);
        // 9 plots (400 × 400) et leurs pieds, 6 poutres, 2 × (9 + 2) solives, 12 montants latéraux.
        $fondations = array_values(array_filter($donnees['calques'], static fn (array $calque): bool => 'fondations' === $calque['cle']))[0];
        self::assertCount(2, $fondations['maillages']);
        self::assertCount(9 * 12 * 9, $fondations['maillages'][0]['positions']);
    }

    /** @return iterable<string, array{0: array<string, int|float|string>}> */
    public static function reglages(): iterable
    {
        yield 'petit, un vantail' => [['largeur' => 2000, 'profondeur' => 2000, 'porte_largeur' => 1000, 'engin1' => 'velo', 'engin2' => 'aucun']];
        yield 'grand' => [['largeur' => 4000, 'profondeur' => 3500, 'porte_largeur' => 2000, 'pente' => 10]];
        yield 'sans engin' => [['engin1' => 'aucun', 'engin2' => 'aucun']];
    }

    /** @param array<string, int|float|string> $reglages */
    #[DataProvider('reglages')]
    public function testToutesLesPiecesSontDesVolumesFermes(array $reglages): void
    {
        $m = self::maquette($reglages);
        $donnees = $m->donnees(static fn (string $cle): string => $cle);
        $triangles = 0;
        foreach ($donnees['calques'] as $calque) {
            foreach ($calque['maillages'] as $maillage) {
                self::assertArrayHasKey($maillage['matiere'], $donnees['matieres']);
                self::assertSame(0, \count($maillage['positions']) % 9);
                foreach ($maillage['positions'] as $v) {
                    self::assertIsFloat($v);
                    self::assertTrue(is_finite($v));
                }
                $triangles += \count($maillage['positions']) / 9;
            }
        }
        self::assertSame($m->triangles(), $triangles);
        $sansEngin = 'aucun' === ($reglages['engin1'] ?? '') && 'aucun' === ($reglages['engin2'] ?? '');
        self::assertSame($sansEngin ? 'rampe' : 'engins', $m->calques()[\count($m->calques()) - 1]);
    }

    public function testUnVolumeAPlatOuUneMatiereInconnueSontRefuses(): void
    {
        $m = new Maquette();
        $m->boite('essai', 'Cube', 'bois', 0, 10, 0, 10, 0, 10);
        self::assertSame(12, $m->triangles());
        $this->expectException(\InvalidArgumentException::class);
        $m->boite('essai', 'Cube', 'or', 0, 10, 0, 10, 0, 10);
    }

    public function testLesFacesSontTourneesVersLExterieur(): void
    {
        $m = new Maquette();
        $m->boite('essai', 'Cube', 'bois', -5, 5, -5, 5, -5, 5);
        $m->cylindre('essai', 'Tube', 'acier', [0, 0, 20], [0, 30, 20], 4);
        foreach ($m->donnees(static fn (string $cle): string => $cle)['calques'][0]['maillages'] as $i => $maillage) {
            $centre = 0 === $i ? [0, 0, 0] : [0, 15, 20];
            foreach (array_chunk($maillage['positions'], 9) as $t) {
                [$a, $b, $c] = array_chunk($t, 3);
                $u = [$b[0] - $a[0], $b[1] - $a[1], $b[2] - $a[2]];
                $v = [$c[0] - $a[0], $c[1] - $a[1], $c[2] - $a[2]];
                $n = [$u[1] * $v[2] - $u[2] * $v[1], $u[2] * $v[0] - $u[0] * $v[2], $u[0] * $v[1] - $u[1] * $v[0]];
                self::assertGreaterThan(0, $n[0] * ($a[0] - $centre[0]) + $n[1] * ($a[1] - $centre[1]) + $n[2] * ($a[2] - $centre[2]));
            }
        }
    }

    public function testLeFichierColladaEstValideEtEchappe(): void
    {
        $m = new Maquette();
        $m->boite('calque', 'Pièce <« 45×95 » & co>', 'bois', 0, 1, 0, 2, 0, 3);
        $xml = $m->collada('Abri <test>', static fn (string $cle): string => 'Calque & '.$cle);
        $dom = new \DOMDocument();
        self::assertTrue($dom->loadXML($xml, \LIBXML_NONET));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('c', 'http://www.collada.org/2005/11/COLLADASchema');
        self::assertSame('millimeter', $xpath->evaluate('string(//c:asset/c:unit/@name)'));
        self::assertSame('Z_UP', $xpath->evaluate('string(//c:asset/c:up_axis)'));
        self::assertSame('Calque & calque', $xpath->evaluate('string(//c:node[@id="calque-calque"]/@name)'));
        self::assertSame('Pièce <« 45×95 » & co>', $xpath->evaluate('string(//c:node[@id="n1"]/@name)'));
        self::assertSame('108', $xpath->evaluate('string(//c:float_array/@count)'));
        self::assertSame(108, \count(explode(' ', $xpath->evaluate('string(//c:float_array)'))));
        self::assertSame('#mat-bois', $xpath->evaluate('string(//c:instance_material/@target)'));
        self::assertSame(\count(Maquette::MATIERES), (int) $xpath->evaluate('count(//c:material)'));
    }

    public function testLAbriComplet(): void
    {
        $xml = self::maquette()->collada('Abri', static fn (string $cle): string => $cle);
        $dom = new \DOMDocument();
        self::assertTrue($dom->loadXML($xml, \LIBXML_NONET | \LIBXML_PARSEHUGE));
        self::assertSame(\count(MaquetteAbri::CALQUES), $dom->getElementsByTagName('visual_scene')->item(0)?->firstChild?->childNodes->length);
    }
}
