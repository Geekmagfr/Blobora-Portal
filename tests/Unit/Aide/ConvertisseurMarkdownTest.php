<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Aide;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Aide\Domain\EnTete;
use PortailAsso\Modules\Aide\Domain\ErreurAide;
use PortailAsso\Modules\Aide\Service\ConvertisseurMarkdown;

/**
 * modules/aide/SPECIFICATION.md §4.5 (ADR 0034) : conversion en mode sûr,
 * blocs du portail, en-tête au format restreint.
 */
final class ConvertisseurMarkdownTest extends TestCase
{
    private ConvertisseurMarkdown $markdown;

    protected function setUp(): void
    {
        $this->markdown = new ConvertisseurMarkdown();
    }

    public function testAucunScriptNiLienDangereuxNeTraverseLaConversion(): void
    {
        $html = $this->markdown->html(<<<'MD'
            <script>alert(1)</script>

            <img src="x" onerror="alert(2)">

            [cliquez](javascript:alert(3)) et [image](data:text/html;base64,PHNjcmlwdD4=)
            MD);

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('href="javascript:', $html);
        self::assertStringNotContainsString('href="data:', $html);
        self::assertStringContainsString('&lt;script&gt;', $html, 'le HTML écrit est montré, échappé');
    }

    public function testTableauxEtCasesACocherDuMarkdownDeGitHub(): void
    {
        $html = $this->markdown->html("| A | B |\n| --- | --- |\n| 1 | 2 |");

        self::assertStringContainsString('<table>', $html);
    }

    public function testBlocsDuPortailEtSommaire(): void
    {
        $contenu = $this->markdown->article(<<<'MD'
            ## Prêter

            Texte, voir [le retour](aide:stock.prets.suivre).

            ::: astuce
            Une astuce.
            :::

            ::: si-module adherents caisse
            Seulement avec les adhérents.
            :::

            ## Prêter
            Deuxième titre identique.
            MD, 'stock');

        self::assertCount(4, $contenu['segments']);
        self::assertSame('astuce', $contenu['segments'][1]['encadre']);
        self::assertSame(['adherents', 'caisse'], $contenu['segments'][2]['modules']);
        self::assertSame([['id' => 'preter', 'titre' => 'Prêter'], ['id' => 'preter-2', 'titre' => 'Prêter']], $contenu['sommaire']);
        self::assertSame(['stock.prets.suivre'], $contenu['liens']);
        self::assertStringContainsString('<h2 id="preter">', $contenu['segments'][0]['html']);
    }

    public function testLeBlocDansUnBlocDeCodeNEstPasInterprete(): void
    {
        $morceaux = ConvertisseurMarkdown::decouper("```\n::: astuce\n```\n");

        self::assertCount(1, $morceaux);
        self::assertNull($morceaux[0]['encadre']);
    }

    public function testImagesDuDossierDuComposantAvecTexteAlternatif(): void
    {
        $contenu = $this->markdown->article('![La fiche du prêt](images/pret-1.webp)', 'stock');

        self::assertSame(['pret-1.webp'], $contenu['images']);
        self::assertStringContainsString('src="/aide/images/stock/pret-1.webp" alt="La fiche du prêt" loading="lazy"', $contenu['segments'][0]['html']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function erreurs(): iterable
    {
        yield 'bloc non fermé' => ["::: astuce\nTexte", 'non fermé'];
        yield 'fermeture sans ouverture' => ["Texte\n:::", 'pas été ouvert'];
        yield 'bloc imbriqué' => ["::: astuce\n::: attention\n:::\n:::", 'dans un autre bloc'];
        yield 'bloc inconnu' => ["::: video\n:::", 'inconnu'];
        yield 'si-module sans module' => ["::: si-module\n:::", 'au moins un module'];
        yield 'titre de niveau 1' => ['# Titre', 'niveau 1'];
        yield 'image sans texte alternatif' => ['![](images/a.png)', 'texte alternatif'];
        yield 'image externe' => ['![Logo](https://exemple.org/a.png)', 'dossier images/'];
        yield 'lien d\'aide invalide' => ['[x](aide:Stock.Prets)', 'lien d\'aide invalide'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('erreurs')]
    public function testErreursExpliquees(string $markdown, string $message): void
    {
        $this->expectException(ErreurAide::class);
        $this->expectExceptionMessage($message);
        $this->markdown->article($markdown, 'stock');
    }

    public function testEnTeteAuFormatRestreint(): void
    {
        [$proprietes, $corps] = EnTete::lire("---\ntitre: Prêter : mode d'emploi\nordre: 10\nbrouillon: non\nroutes: [stock.prets.nouveau, stock.prets.*]\nresume: \"Entre guillemets\"\n---\n\nCorps\n");

        self::assertSame("Prêter : mode d'emploi", $proprietes['titre']);
        self::assertSame(10, $proprietes['ordre']);
        self::assertFalse($proprietes['brouillon']);
        self::assertSame(['stock.prets.nouveau', 'stock.prets.*'], $proprietes['routes']);
        self::assertSame('Entre guillemets', $proprietes['resume']);
        self::assertSame("Corps\n", $corps);
    }

    /** @return iterable<string, array{string}> */
    public static function enTetesInvalides(): iterable
    {
        yield 'absent' => ['Corps'];
        yield 'non fermé' => ["---\ntitre: A\n"];
        yield 'ligne illisible' => ["---\nTitre A\n---\n"];
        yield 'propriété en double' => ["---\ntitre: A\ntitre: B\n---\n"];
        yield 'liste non fermée' => ["---\nroutes: [a, b\n---\n"];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('enTetesInvalides')]
    public function testEnTetesInvalides(string $source): void
    {
        $this->expectException(ErreurAide::class);
        EnTete::lire($source);
    }
}
