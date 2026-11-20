<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Stock\Domain\Article\Article;
use PortailAsso\Modules\Stock\Domain\Article\EtatArticle;
use PortailAsso\Modules\Stock\Domain\Article\ReglesArticle;

/** ACCEPTANCE_TESTS 12.1 — règles d'un article et calcul des quantités (centièmes, sans flottant). */
final class ReglesArticleTest extends TestCase
{
    public function testQuantites(): void
    {
        foreach (['3' => '3.00', '1,5' => '1.50', ' 0.25 ' => '0.25', '1 000' => '1000.00', '99999999,99' => '99999999.99'] as $saisie => $attendu) {
            self::assertSame($attendu, ReglesArticle::quantite((string) $saisie), (string) $saisie);
        }
        foreach (['0', '-1', '1,234', 'trois', '', '100000000'] as $saisie) {
            self::assertNull(ReglesArticle::quantite($saisie), $saisie);
        }
        self::assertSame('0.00', ReglesArticle::quantite('0', true), 'ajustement à zéro');
        self::assertSame([150, -225, 300, 5], [ReglesArticle::centiemes('1.5'), ReglesArticle::centiemes('-2.25'), ReglesArticle::centiemes('3'), ReglesArticle::centiemes('0.05')]);
        self::assertSame(['1.50', '-0.05', '0.00'], [ReglesArticle::decimal(150), ReglesArticle::decimal(-5), ReglesArticle::decimal(0)]);
        self::assertSame('-1.50', ReglesArticle::ecart('2.00', '3.50'));
        self::assertSame('0.30', ReglesArticle::ecart('0.30', '0.00'), 'pas d\'erreur d\'arrondi (0,1 + 0,2)');
        self::assertSame(['3', '1,5', '0,25', '-2', '0', '10', '100'], array_map([ReglesArticle::class, 'formater'], ['3.00', '1.50', '0.25', '-2.00', '0.00', '10.00', '100']));
    }

    public function testFiche(): void
    {
        [$saisie, $erreurs] = ReglesArticle::valider(['designation' => '  Chambre à air   26 ', 'categorie' => '4', 'unite' => '7', 'etat' => 'recuperation', 'seuil_alerte' => '5', 'prix_unitaire' => '4,5', 'reference' => 'C26']);
        self::assertSame([], $erreurs);
        self::assertNotNull($saisie);
        self::assertSame(['Chambre à air 26', EtatArticle::Recuperation, '5.00', '4.50', null], [$saisie->designation, $saisie->etat, $saisie->seuilAlerte, $saisie->prixUnitaire, $saisie->marque]);
        self::assertSame('art-000003 chambre à air 26 c26', $saisie->texteRecherche('ART-000003'));
        self::assertSame(
            ['designation' => 'stock.articles.erreurs.designation', 'categorie' => 'stock.articles.erreurs.categorie', 'unite' => 'stock.articles.erreurs.unite',
                'etat' => 'stock.articles.erreurs.etat', 'seuil_alerte' => 'stock.articles.erreurs.quantite', 'prix_unitaire' => 'stock.articles.erreurs.prix'],
            ReglesArticle::valider(['etat' => 'usé', 'seuil_alerte' => '-1', 'prix_unitaire' => 'cher'])[1],
        );
    }

    public function testCodeEtSeuil(): void
    {
        $article = new Article(12, Article::codeDe(12), 'Patins', 1, null, null, 1, EtatArticle::Neuf, '4.00', null, null, 1, false);
        self::assertSame('ART-000012', $article->code);
        self::assertTrue($article->aRecommander('3.50'));
        self::assertFalse($article->aRecommander('4.00'), 'au seuil : pas encore');
        $sansSeuil = new Article(1, 'ART-000001', 'x', 1, null, null, 1, EtatArticle::Neuf, null, null, null, 1, false);
        self::assertFalse($sansSeuil->aRecommander('0'));
    }
}
