<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Aide;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Modules\Aide\Domain\Article;
use PortailAsso\Modules\Aide\Domain\Catalogue;
use PortailAsso\Modules\Aide\Service\Compilateur;
use PortailAsso\Modules\Aide\Service\ConvertisseurMarkdown;

/** modules/aide/SPECIFICATION.md §4.3 — règles de visibilité et compilation d'un dossier. */
final class CatalogueTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/aide-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dossier)) {
            $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dossier, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterateur as $element) {
                /** @var \SplFileInfo $element */
                $element->isDir() ? rmdir($element->getPathname()) : unlink($element->getPathname());
            }
            rmdir($this->dossier);
        }
    }

    /** @param list<string> $requiert */
    private static function article(string $composant = 'stock', Role $role = Role::Lecteur, array $requiert = [], bool $brouillon = false): Article
    {
        return new Article($composant.'.a', $composant, null, 'a', 'Titre', 'Résumé', 'guide', 10, $role, ['stock.prets.*', 'stock.objets.fiche'], $requiert, [], [], $brouillon, [], [], [], [], 'a.md');
    }

    public function testVisibilite(): void
    {
        self::assertTrue(Catalogue::visible(self::article(), ['stock'], Role::Lecteur));
        self::assertFalse(Catalogue::visible(self::article(), [], Role::Admin), 'module décoché : invisible même pour un administrateur');
        self::assertTrue(Catalogue::visible(self::article('core'), [], Role::Lecteur), 'le noyau est toujours actif');
        self::assertFalse(Catalogue::visible(self::article(role: Role::Gestionnaire), ['stock'], Role::Benevole));
        self::assertTrue(Catalogue::visible(self::article(role: Role::Gestionnaire), ['stock'], Role::Admin), 'un rôle comprend les rôles inférieurs');
        self::assertFalse(Catalogue::visible(self::article(requiert: ['adherents']), ['stock'], Role::Admin));
        self::assertTrue(Catalogue::visible(self::article(requiert: ['adherents']), ['stock', 'adherents'], Role::Lecteur));
        self::assertFalse(Catalogue::visible(self::article(brouillon: true), ['stock'], Role::Admin));
    }

    public function testCorrespondanceAvecLaRoute(): void
    {
        $article = self::article();

        self::assertSame(1000, $article->correspondance('stock.objets.fiche'), 'nom exact');
        self::assertSame(\strlen('stock.prets.*'), $article->correspondance('stock.prets.nouveau'), 'préfixe');
        self::assertSame(0, $article->correspondance('stock.objets'));
        self::assertSame('/aide/stock/a', $article->url());
    }

    public function testCompilationDUnDossier(): void
    {
        $this->ecrire('fr/_composant.md', "---\ntitre: Stock\nresume: Le stock.\nicone: 🚲\nordre: 20\n---\n");
        $this->ecrire('fr/bienvenue.md', "---\ntitre: Bienvenue\nresume: Pour commencer.\nordre: 5\n---\n## Premier pas\nTexte.\n");
        $this->ecrire('fr/prets/_rubrique.md', "---\ntitre: Prêts\nordre: 10\n---\n");
        $this->ecrire('fr/prets/preter.md', "---\ntitre: Prêter\nresume: Prêter un objet.\nrole_min: benevole\nroutes: [stock.prets.nouveau]\n---\nTexte.\n");
        $this->ecrire('fr/prets/casse.md', "---\ntitre: Cassé\n---\nSans résumé.\n");
        $this->ecrire('fr/prets/inconnu.md', "---\ntitre: A\nresume: B\nauteur: moi\n---\n");
        $this->ecrire('fr/notes.txt', 'ignoré');

        $catalogue = (new Compilateur(new ConvertisseurMarkdown()))->compiler(['stock' => $this->dossier], 'fr');

        self::assertSame(['stock.bienvenue', 'stock.prets.preter'], array_keys($catalogue->articles));
        self::assertSame('Prêts', $catalogue->rubriques['stock']['prets']['titre']);
        self::assertSame(Role::Benevole, $catalogue->articles['stock.prets.preter']->roleMin);
        self::assertCount(3, $catalogue->erreurs);
        self::assertStringContainsString('resume obligatoire', implode("\n", $catalogue->erreurs));
        self::assertStringContainsString('propriété(s) inconnue(s) : auteur', implode("\n", $catalogue->erreurs));
        self::assertStringContainsString('notes.txt', implode("\n", $catalogue->erreurs));
        self::assertSame(['stock.bienvenue'], array_map(static fn (Article $a): string => $a->cle, $catalogue->visibles(['stock'], Role::Lecteur)));
        self::assertSame(['stock.bienvenue', 'stock.prets.preter'], array_map(static fn (Article $a): string => $a->cle, $catalogue->visibles(['stock'], Role::Benevole)));

        $relu = Catalogue::depuisTableau(json_decode((string) json_encode($catalogue->versTableau()), true));
        self::assertEquals($catalogue, $relu, 'le cache relit exactement le catalogue');
    }

    public function testLaSignatureChangeAvecLesFichiers(): void
    {
        $this->ecrire('fr/_composant.md', "---\ntitre: Stock\n---\n");
        $avant = Compilateur::signature(['stock' => $this->dossier], 'fr');
        $this->ecrire('fr/nouveau.md', "---\ntitre: A\nresume: B\n---\n");

        self::assertNotSame($avant, Compilateur::signature(['stock' => $this->dossier], 'fr'));
    }

    private function ecrire(string $chemin, string $contenu): void
    {
        $fichier = $this->dossier.'/'.$chemin;
        if (!is_dir(\dirname($fichier))) {
            mkdir(\dirname($fichier), 0o777, true);
        }
        file_put_contents($fichier, $contenu);
    }
}
