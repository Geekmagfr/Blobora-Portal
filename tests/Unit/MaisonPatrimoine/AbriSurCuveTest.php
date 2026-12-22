<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\Plan\CalculAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\FondationsCuve;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\ParametresAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanchesAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanImpossible;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** MAI-15 — abri sur cuve enterrée, situation et abri renforcé (SPECIFICATION §4.8). */
final class AbriSurCuveTest extends TestCase
{
    /** @param array<string, int|float|string> $reglages */
    private static function calcul(array $reglages = []): CalculAbri
    {
        [$parametres, $erreurs] = ParametresAbri::lire($reglages + ['fondations' => 'cuve']);
        self::assertSame([], $erreurs);

        return new CalculAbri($parametres);
    }

    /** Cotes du plan local « Plan-abri-velos-3x3m-avec-cuve.pdf », cuve 4rain PROMO 4100 L. */
    public function testLAbriDeTroisMetresSurLaCuveProposeeRetrouveLePlanLocal(): void
    {
        $c = self::calcul();
        $k = $c->cuve;
        self::assertNotNull($k);
        self::assertSame([1750.0, 180, 3600.0, 99.0], [$k->pieuX, $k->ipe, $k->longueurIpe, $k->dessousAcier]);
        self::assertSame([-1750.0, 1750.0], $c->plotsX);
        self::assertSame([6, 4675, 1455], [$c->appuis(), $c->diagonalePlots(), $c->longueurSolive()]);
        self::assertSame(1073.0, $k->distancePieux());
        self::assertSame([-30.0, 3220.0, 548.0, -1980.0, -2130.0], [$k->y1, $k->y2, $k->regardY, $k->base, $k->fond]);
        self::assertSame([0, 91.0, 941.0, [0.0]], [$k->travee, $k->trappeY1, $k->trappeY2, $k->coupees]);
        self::assertEqualsWithDelta(370.6, $k->trappeX, .1);
        self::assertEqualsWithDelta(20.3, $k->volumeFouille(), .1);
        self::assertEqualsWithDelta(14.7, $k->volumeGravier(), .1);
        self::assertEqualsWithDelta(127, $k->verification['contrainte'], .5);
        self::assertSame(['plan', 'pieux', 'cuve', 'facades', 'coupe', 'murs', 'toiture', 'debit', 'situation'], PlanchesAbri::titres($c));
        self::assertSame(['fondations', 'cuve', 'panneaux', 'enveloppe', 'porte', 'toiture', 'rampe'], array_keys($c->fournitures()));
        self::assertSame(['pieux', 'ipe', 'platines', 'beton_rampe', 'sabots', 'gravier'], array_keys($c->fournitures()['fondations']));
        $plancher = $c->debit()[0];
        self::assertSame('45×145', $plancher['section']);
        self::assertSame([['solive', 23, 1455], ['solive_coupee', 1, 517], ['chevetre', 2, 741], ['fourrure', 6, 3190]], array_map(static fn (array $p): array => [$p['cle'], $p['quantite'], $p['longueur']], $plancher['pieces']));
        self::assertArrayHasKey('ipe', $c->verifications);
        self::assertArrayNotHasKey('poutre', $c->verifications);
    }

    public function testToutesLesCuvesAccepteesRespectentLesDistancesEtLesLimites(): void
    {
        $possibles = 0;
        foreach ([2400, 3000, 4500] as $largeur) {
            foreach ([2500, 3000, 4500] as $profondeur) {
                foreach ([[1240, 3250, 578], [800, 2000, 400], [2000, 4500, 3600], [1600, 3000, 2500]] as [$cuveL, $cuveP, $premier]) {
                    foreach ([[$premier, 45], [$premier, 250], [$premier + 150, 45], [$premier - 150, 250]] as [$regard, $neige]) {
                        try {
                            $c = self::calcul(['largeur' => $largeur, 'profondeur' => $profondeur, 'neige' => $neige, 'porte_largeur' => 1200, 'plancher' => 350,
                                'cuve_largeur' => $cuveL, 'cuve_longueur' => $cuveP, 'regard_position' => $regard]);
                        } catch (PlanImpossible) {
                            continue;
                        }
                        ++$possibles;
                        $k = $c->cuve;
                        self::assertNotNull($k);
                        self::assertGreaterThanOrEqual(FondationsCuve::DISTANCE_CUVE, $k->distancePieux());
                        self::assertLessThanOrEqual($c->demiOssature + FondationsCuve::DEBORD_PIEU, $k->pieuX);
                        self::assertGreaterThanOrEqual(FondationsCuve::VIDE_MIN, $k->dessousAcier);
                        self::assertGreaterThanOrEqual($c->appuiRampe() + 150, $k->fouilleY1, 'la fouille laisse les appuis de la rampe en terrain non remué');
                        // Le regard est sous la trappe, avec 50 de jeu, et la trappe entre deux poutres.
                        self::assertLessThanOrEqual($k->trappeX, $k->regardRayon + 50);
                        self::assertLessThanOrEqual($k->regardY - $k->regardRayon - 50, $k->trappeY1);
                        self::assertGreaterThanOrEqual($k->regardY + $k->regardRayon + 50, $k->trappeY2);
                        self::assertGreaterThanOrEqual(FondationsCuve::COUPEE_MIN, $k->longueurCoupee($c->plotsY[$k->travee + 1]));
                        self::assertGreaterThanOrEqual($c->plotsY[$k->travee] + $k->aile / 2, $k->trappeY1);
                        foreach ($c->verifications as $piece => $v) {
                            self::assertLessThanOrEqual($v['limite'], $v['contrainte'], $piece);
                            self::assertTrue(null === $v['fleche'] || $v['fleche'] <= $v['fleche_max'], $piece);
                        }
                    }
                }
            }
        }
        self::assertGreaterThan(10, $possibles);
    }

    /** @return iterable<string, array{0: array<string, int|float>, 1: string, 2: string}> */
    public static function impossibles(): iterable
    {
        yield 'cuve trop large pour l\'abri' => [['largeur' => 2000, 'porte_largeur' => 1000], 'cuve_large', 'cuve_largeur'];
        yield 'fouille sous la rampe' => [['profondeur' => 2000, 'cuve_longueur' => 4500, 'porte_largeur' => 1200], 'cuve_longue', 'cuve_longueur'];
        yield 'regard hors de la cuve' => [['regard_position' => 3000], 'regard_cuve', 'regard_position'];
        yield 'regard sur une poutre' => [['regard_position' => 1600], 'regard_poutre', 'regard_position'];
        yield 'chevêtre contre la poutre suivante' => [['plancher' => 350, 'profondeur' => 2063, 'regard_position' => 1050], 'regard_poutre', 'regard_position'];
        yield 'acier trop près du sol' => [['plancher' => 270], 'plancher_bas', 'plancher'];
    }

    /** @param array<string, int|float> $reglages */
    #[DataProvider('impossibles')]
    public function testUneCuveImpossibleEstRefuseeAvecLeReglageAChanger(array $reglages, string $motif, string $champ): void
    {
        try {
            self::calcul($reglages);
            self::fail('plan accepté');
        } catch (PlanImpossible $e) {
            self::assertSame([$motif, $champ], [$e->motif, $e->champ]);
        }
    }

    /** Un cahier enregistré avant MAI-15 n'a aucun des nouveaux réglages : il garde ses plots. */
    public function testUnCahierExistantGardeSesPlotsEtSesSeptPlanches(): void
    {
        $anciens = ParametresAbri::parDefaut()->valeurs();
        unset($anciens['fondations'], $anciens['surete'], $anciens['maison_cote'], $anciens['cuve_longueur'], $anciens['maison_distance']);
        [$p, $erreurs] = ParametresAbri::lire($anciens);
        self::assertSame([], $erreurs);
        $c = new CalculAbri($p);
        self::assertNull($c->cuve);
        self::assertFalse($p->renforce());
        self::assertSame([12, 55.0], [$c->osbMurs, $c->peau]);
        self::assertCount(7, PlanchesAbri::titres($c));
        self::assertSame(['plan', 'plots', 'facades', 'coupe', 'murs', 'toiture', 'debit'], PlanchesAbri::titres($c));
    }

    public function testLAbriRenforceChangeLOsbLaPorteEtLesFournitures(): void
    {
        foreach (['plots', 'cuve'] as $fondations) {
            [$p] = ParametresAbri::lire(['surete' => 'oui', 'fondations' => $fondations]);
            $c = new CalculAbri($p);
            $base = new CalculAbri(ParametresAbri::lire(['fondations' => $fondations])[0]);
            self::assertSame([18, 61.0], [$c->osbMurs, $c->peau]);
            self::assertSame($base->demiBardage + 6, $c->demiBardage, 'l\'intérieur ne change pas, le bardage recule de 6');
            $f = $c->fournitures();
            self::assertSame(18, $f['panneaux']['osb_murs']['epaisseur']);
            self::assertSame(['dormant', 'cadres', 'pentures_renforcees', 'serrure_3_points', 'tole', 'battue', 'verrous'], array_keys($f['porte']));
            self::assertSame(2, $f['surete']['ancrages']['nombre']);
            self::assertArrayNotHasKey('surete', $base->fournitures());
            self::assertSame(['dormant', 'cadres', 'pentures', 'serrure'], array_keys($base->fournitures()['porte']));
        }
        $unVantail = (new CalculAbri(ParametresAbri::lire(['surete' => 'oui', 'porte_largeur' => 1000])[0]))->fournitures()['porte'];
        self::assertArrayNotHasKey('battue', $unVantail, 'pas de battue ni de verrous sur une porte à un vantail');
    }

    public function testSaisieDesChoix(): void
    {
        [$p, $erreurs] = ParametresAbri::lire(['fondations' => 'pilotis', 'surete' => 'oui', 'maison_cote' => 'droite', 'cuve_couverture' => '200']);
        self::assertSame(['cuve_couverture' => 'bornes', 'fondations' => 'valeur'], $erreurs);
        self::assertFalse($p->surCuve());
        self::assertTrue($p->renforce());
        self::assertSame(1, $p->sensMaison());
        self::assertSame('plan.choix.fondations.cuve', ParametresAbri::cleChoix('fondations', 'cuve'));
        self::assertSame('engins.velo', ParametresAbri::cleChoix('engin2', 'velo'));
        foreach (ParametresAbri::CHOIX as [, , $groupe]) {
            self::assertContains($groupe, ParametresAbri::GROUPES);
        }
        foreach (ParametresAbri::NOMBRES as [, , , , $groupe]) {
            self::assertContains($groupe, ParametresAbri::GROUPES);
        }
    }
}
