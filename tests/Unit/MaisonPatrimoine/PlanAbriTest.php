<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Core\Kernel\Traducteur;
use Blobora\Modules\Maison_patrimoine\Domain\MiseEnForme;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\CalculAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\Feuille;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PagesCahier;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\ParametresAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanchesAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanImpossible;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\Police;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\RenduPdf;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\RenduSvg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** MAI-13 — calcul de l'abri, planches et rendus (SPECIFICATION §4.8). */
final class PlanAbriTest extends TestCase
{
    /** @param array<string, int|float|string> $reglages */
    private static function calcul(array $reglages = []): CalculAbri
    {
        [$parametres, $erreurs] = ParametresAbri::lire($reglages);
        self::assertSame([], $erreurs);

        return new CalculAbri($parametres);
    }

    /** Valeurs du plan 3 × 3 m d'origine, vérifiées à la main. */
    public function testAbriDeTroisMetresSurTrois(): void
    {
        $c = self::calcul();
        self::assertSame([2335.0, 2025, 3819.0, 545.0, 2400.0, 134.0], [$c->sabliereAvant, $c->sabliereArriere, $c->longueurChevron, $c->trumeau, $c->rampe, $c->dessousPoutre]);
        self::assertSame([195, 195, 145, 400], [$c->chevron, $c->linteau, $c->poutre, $c->plot]);
        self::assertSame([3034, 4384, 1460], [$c->hauteurMaximale(), $c->diagonalePlots(), $c->longueurSolive()]);
        self::assertSame([2233, 2176, 2116, 2056, 1996, 1938], $c->longueursCote());
        self::assertCount(9, $c->solives);
        self::assertCount(11, $c->chevrons);
        self::assertEqualsWithDelta(6.0, $c->verifications['chevron']['contrainte'], .05);
        self::assertEqualsWithDelta(7.1, $c->verifications['linteau']['contrainte'], .05);
        self::assertEqualsWithDelta(109, $c->pressionSol, .1);
        self::assertSame([], $c->alertes());
        $metres = [];
        foreach ($c->debit() as $groupe) {
            foreach ($groupe['pieces'] as $p) {
                $metres[$groupe['section']] = ($metres[$groupe['section']] ?? 0) + $p['quantite'] * $p['longueur'];
            }
        }
        self::assertSame(['45×145' => 63260, '45×95' => 81780, '45×195' => 52601], $metres);
    }

    public function testToutesLesPiecesRetenuesRespectentLeursLimites(): void
    {
        $possibles = 0;
        foreach ([2000, 3000, 4500] as $largeur) {
            foreach ([2000, 3000, 4000] as $profondeur) {
                foreach ([45, 100, 200] as $neige) {
                    foreach ([50, 120] as $substrat) {
                        try {
                            $c = self::calcul(['largeur' => $largeur, 'profondeur' => $profondeur, 'neige' => $neige, 'substrat' => $substrat, 'porte_largeur' => 1200, 'plancher' => 400]);
                        } catch (PlanImpossible) {
                            continue;
                        }
                        ++$possibles;
                        foreach ($c->verifications as $piece => $v) {
                            self::assertLessThanOrEqual($v['limite'], $v['contrainte'], $piece);
                            self::assertTrue(null === $v['fleche'] || $v['fleche'] <= $v['fleche_max'], $piece);
                        }
                        self::assertLessThanOrEqual(120, $c->pressionSol);
                        self::assertGreaterThanOrEqual(100, $c->dessousPoutre, 'le bois reste loin du sol');
                        self::assertGreaterThan($substrat + 50, $c->releve, 'le relevé dépasse le tapis végétal');
                    }
                }
            }
        }
        self::assertGreaterThan(30, $possibles);
    }

    /** @return iterable<string, array{0: array<string, int|float>, 1: string, 2: string}> */
    public static function impossibles(): iterable
    {
        yield 'porte sans trumeau' => [['largeur' => 2000], 'porte_large', 'porte_largeur'];
        yield 'fond trop bas' => [['porte_hauteur' => 1800, 'pente' => 15, 'profondeur' => 3500, 'porte_largeur' => 1000], 'fond_bas', 'pente'];
        yield 'bois trop près du sol' => [['neige' => 200, 'plancher' => 270], 'plancher_bas', 'plancher'];
        yield 'chevron trop sollicité' => [['profondeur' => 4500, 'neige' => 250, 'substrat' => 120, 'porte_largeur' => 900, 'plancher' => 400], 'chevron', 'profondeur'];
        yield 'linteau trop sollicité' => [['largeur' => 4500, 'profondeur' => 4000, 'porte_largeur' => 2400, 'neige' => 200, 'plancher' => 400], 'linteau', 'porte_largeur'];
    }

    /** @param array<string, int|float> $reglages */
    #[DataProvider('impossibles')]
    public function testUnAbriQuiNeTiendraitPasEstRefuse(array $reglages, string $motif, string $champ): void
    {
        try {
            self::calcul($reglages);
            self::fail('plan accepté');
        } catch (PlanImpossible $e) {
            self::assertSame([$motif, $champ], [$e->motif, $e->champ]);
        }
    }

    public function testSaisieDesReglages(): void
    {
        [$p, $erreurs] = ParametresAbri::lire(['largeur' => '3 200', 'pente' => '7,5', 'profondeur' => '9000', 'neige' => 'abc', 'engin1' => 'camion', 'engin2' => 'aucun', 'substrat' => ['x']]);
        self::assertSame(['profondeur' => 'bornes', 'substrat' => 'nombre', 'neige' => 'nombre', 'engin1' => 'valeur'], $erreurs);
        self::assertSame([3200.0, 7.5], [$p->n('largeur'), $p->n('pente')]);
        self::assertCount(1, $p->engins());
        self::assertSame($p->valeurs(), ParametresAbri::lire(json_decode((string) json_encode($p->valeurs()), true))[0]->valeurs(), 'enregistrement puis relecture');
    }

    public function testAlertesDesEngins(): void
    {
        $alertes = self::calcul(['engin1_longueur' => 3000, 'engin2_largeur' => 1500, 'porte_largeur' => 1500])->alertes();
        self::assertSame(['long', 'large', 'decaler'], array_column($alertes, 'cle'));
    }

    /** @return iterable<string, array{0: array<string, int|float|string>}> */
    public static function abris(): iterable
    {
        yield 'proposé' => [[]];
        yield 'petit, un vantail' => [['largeur' => 2000, 'profondeur' => 2400, 'porte_largeur' => 1000, 'pente' => 15, 'substrat' => 120, 'neige' => 60, 'plancher' => 330, 'engin1' => 'biporteur', 'engin2' => 'aucun']];
        yield 'grand' => [['largeur' => 4500, 'profondeur' => 4000, 'porte_largeur' => 2100, 'porte_hauteur' => 2200, 'plancher' => 400, 'rampe_pente' => 10, 'fondation' => 1000, 'pente' => 7, 'engin1' => 'velo', 'engin1_longueur' => 4000]];
        yield 'renforcé sur plots' => [['surete' => 'oui', 'porte_largeur' => 1000]];
        yield 'sur cuve proposée' => [['fondations' => 'cuve']];
        yield 'sur cuve, renforcé, maison à droite et loin' => [['fondations' => 'cuve', 'surete' => 'oui', 'maison_cote' => 'droite', 'maison_distance' => 15000]];
        yield 'grand sur cuve' => [['fondations' => 'cuve', 'largeur' => 4500, 'profondeur' => 4500, 'porte_largeur' => 2400, 'plancher' => 400, 'cuve_longueur' => 4500, 'cuve_largeur' => 2000, 'cuve_hauteur' => 2000, 'cuve_couverture' => 1000, 'regard_diametre' => 800, 'regard_position' => 2100, 'maison_distance' => 1000]];
    }

    /** @param array<string, int|float|string> $reglages */
    #[DataProvider('abris')]
    public function testLesPlanchesSontCompletesEtTiennentDansLaFeuille(array $reglages): void
    {
        $racine = \dirname(__DIR__, 3);
        $traducteur = new Traducteur($racine.'/translations', 'fr', Traducteur::dossiersModules($racine.'/src/Modules'));
        $calcul = self::calcul($reglages);
        $planches = new PlanchesAbri($calcul, static fn (string $cle, array $p = []): string => $traducteur->t('maison_patrimoine.abri.'.$cle, $p));
        $feuilles = $planches->toutes();
        self::assertCount(null === $calcul->cuve ? 7 : 9, $feuilles);
        foreach ($feuilles as $i => $feuille) {
            foreach ($feuille->traces() as [$type, $t]) {
                if ('texte' === $type) {
                    self::assertDoesNotMatchRegularExpression('/maison_patrimoine\.|\{[a-z_]+\}/', $t['texte'], 'planche '.($i + 1));
                    self::assertStringNotContainsString('?', Police::winAnsi($t['texte']), 'signe absent du PDF : '.$t['texte']);
                    $largeur = Police::largeur($t['texte'], $t['corps'], $t['gras']);
                    if (0.0 === (float) $t['angle']) {
                        $gauche = $t['x'] - ['gauche' => 0, 'centre' => $largeur / 2, 'droite' => $largeur][$t['calage']];
                        self::assertTrue($gauche >= 7 && $gauche + $largeur <= 413.5, 'planche '.($i + 1).' : « '.$t['texte'].' » sort du cadre');
                    }
                    self::assertTrue($t['y'] >= 7 && $t['y'] <= 290, 'planche '.($i + 1).' : « '.$t['texte'].' » sort du cadre');
                }
            }
            $svg = new \DOMDocument();
            self::assertTrue($svg->loadXML(RenduSvg::rendre($feuille)), 'SVG bien formé');
        }
        self::assertSame(RenduPdf::rendre($feuilles, 'x'), RenduPdf::rendre($planches->toutes(), 'x'), 'même plan, même fichier');
    }

    public function testLePdfEstBienConstruit(): void
    {
        $f = new Feuille('Essai', 100, 50);
        $f->texte(10, 10, 'Été (à 45 €) \\ fin');
        $f->cercle(20, 20, 5, '#ffffff');
        $pdf = RenduPdf::rendre([$f, $f], 'Titre (piégé) >>');
        self::assertStringStartsWith('%PDF-1.4', $pdf);
        self::assertStringEndsWith("%%EOF\n", $pdf);
        self::assertStringContainsString('/Count 2', $pdf);
        self::assertStringNotContainsString('piégé', $pdf, 'titre codé, jamais inséré tel quel');
        self::assertSame(1, preg_match('/startxref\n(\d+)\n/', $pdf, $m));
        self::assertStringStartsWith('xref', substr($pdf, (int) $m[1]));
        preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $positions);
        foreach ($positions[1] as $i => $position) {
            self::assertStringStartsWith(($i + 1).' 0 obj', substr($pdf, (int) $position));
        }
    }

    public function testLeSvgEchappeLesTextes(): void
    {
        $f = new Feuille('<script>', 10, 10);
        $f->texte(1, 1, '<img src=x onerror=alert(1)> & "guillemets"');
        $svg = RenduSvg::rendre($f);
        self::assertStringNotContainsString('<script', $svg);
        self::assertStringNotContainsString('<img', $svg);
    }

    public function testMiseEnFormeDUneRubrique(): void
    {
        $blocs = MiseEnForme::blocs("Une phrase.\r\nLa suite.\n\n# Matériel\n- vis\n- <b>clous</b>\n| Pièce | Nombre |\n|---|---|\n| Vis | 40 |\n| Clou |\n\nFin - avec tiret");
        self::assertSame(['paragraphe', 'titre', 'liste', 'tableau', 'paragraphe'], array_column($blocs, 'type'));
        self::assertSame("Une phrase.\nLa suite.", $blocs[0]['texte']);
        self::assertSame(['vis', '<b>clous</b>'], $blocs[2]['points'], 'texte brut, échappé à l\'affichage');
        self::assertSame([['Pièce', 'Nombre'], [['Vis', '40'], ['Clou', '']]], [$blocs[3]['entete'], $blocs[3]['lignes']]);
        self::assertSame([], MiseEnForme::blocs(null));
        self::assertNotSame([], MiseEnForme::blocs('|---|'), 'un tableau vide ne casse rien');
    }

    public function testUnLongCahierPasseALaPage(): void
    {
        $pages = new PagesCahier(str_repeat('Titre très long ', 9));
        $pages->entete('Cahier', ['État' => 'Envisagé'], 'Description');
        $pages->rubrique('1. Texte', MiseEnForme::blocs(str_repeat('mot ', 1500).str_repeat('x', 400)."\n| A | B |\n".str_repeat("| ligne | valeur assez longue pour passer à la ligne plusieurs fois de suite dans sa colonne étroite |\n", 60)), null);
        $feuilles = $pages->terminer(static fn (int $n): string => 'Page '.$n);
        self::assertGreaterThan(3, \count($feuilles));
        foreach ($feuilles as $feuille) {
            foreach ($feuille->traces() as [$type, $t]) {
                if ('texte' === $type) {
                    self::assertGreaterThanOrEqual(10, $t['y']);
                    self::assertLessThanOrEqual(200, $t['x'] + ('gauche' === $t['calage'] ? Police::largeur($t['texte'], $t['corps'], $t['gras']) : 0));
                }
            }
        }
    }

    /** @return iterable<string, array{0: string}> */
    public static function textesDemesures(): iterable
    {
        yield 'case' => ["| A | B |\n| début | ".str_repeat('description ', 600).'FIN |'];
        yield 'en-tête' => ['| '.str_repeat('description ', 600)."FIN | B |\n| a | b |"];
        yield 'sous-titre' => ['# '.str_repeat('description ', 800).'FIN'];
    }

    #[DataProvider('textesDemesures')]
    public function testAucunTexteNeSortDeLaPage(string $contenu): void
    {
        $pages = new PagesCahier('Titre');
        $pages->rubrique('1. Texte', MiseEnForme::blocs($contenu), null);
        $mots = '';
        foreach ($pages->terminer(static fn (int $n): string => 'Page '.$n) as $feuille) {
            foreach ($feuille->traces() as [$type, $t]) {
                if ('texte' === $type) {
                    self::assertGreaterThanOrEqual(10, $t['y']);
                    $mots .= ' '.$t['texte'];
                }
            }
        }
        self::assertSame(substr_count($contenu, 'description'), substr_count($mots, 'description'), 'rien n\'est perdu ni répété');
        self::assertStringContainsString('FIN', $mots);
    }
}
