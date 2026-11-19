<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Console\Console;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Tests\Fixtures\ModuleTest\Module as ModuleEssai;
use PortailAsso\Tests\Support\BaseDeTest;
use PortailAsso\Tests\Support\RacineTemporaire;

/** ACCEPTANCE_TESTS 1.8 — bin/console migrate. */
final class ConsoleTest extends TestCase
{
    private RacineTemporaire $racine;

    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = BaseDeTest::pdoOuIgnorer($this);
        BaseDeTest::vider($this->pdo);
        $this->racine = new RacineTemporaire();
    }

    protected function tearDown(): void
    {
        if (isset($this->racine)) {
            $this->racine->supprimer();
        }
        if (isset($this->pdo)) {
            BaseDeTest::vider($this->pdo);
        }
    }

    /** @return array{0: int, 1: string, 2: string} code, sortie, erreurs */
    private function executer(Kernel $kernel, string ...$arguments): array
    {
        $sortie = fopen('php://memory', 'w+');
        $erreur = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertIsResource($erreur);
        $code = (new Console($kernel, $sortie, $erreur))->executer(array_values($arguments));
        rewind($sortie);
        rewind($erreur);

        return [$code, (string) stream_get_contents($sortie), (string) stream_get_contents($erreur)];
    }

    private function kernel(bool $installee = true): Kernel
    {
        $config = Config::depuisTableau(['app' => ['env' => 'test'], 'db' => BaseDeTest::configDb(), 'modules' => ['defaut' => ['essai']]], $installee);

        return new Kernel($this->racine->chemin, $config, new ModuleRegistry([new ModuleEssai()]));
    }

    public function testMigrateCreeLesTablesPuisNeFaitPlusRien(): void
    {
        [$code, $sortie] = $this->executer($this->kernel(), 'migrate');
        self::assertSame(0, $code);
        self::assertStringContainsString('core/0001 parametres', $sortie);

        [$code, $sortie] = $this->executer($this->kernel(), 'migrate');
        self::assertSame(0, $code);
        self::assertStringContainsString('Aucune migration en attente', $sortie);

        [, $sortie] = $this->executer($this->kernel(), 'migrations:etat');
        self::assertStringContainsString('[x] core/0001 parametres', $sortie);
        self::assertStringContainsString('0 migration(s) en attente', $sortie);
    }

    public function testLesModulesActifsSontLusEnBaseApresInstallation(): void
    {
        $this->executer($this->kernel(), 'migrate');
        $this->pdo->exec("INSERT INTO parametres (cle, valeur) VALUES ('modules.actifs', '[]')");

        [, $sortie] = $this->executer($this->kernel(), 'modules');

        self::assertStringContainsString('essai', $sortie);
        self::assertStringNotContainsString('[actif]', $sortie, 'la base l\'emporte sur la configuration par défaut');
    }

    public function testMigrateRefuseUnPortailNonInstalle(): void
    {
        [$code, , $erreur] = $this->executer($this->kernel(false), 'migrate');

        self::assertSame(1, $code);
        self::assertStringContainsString('non installé', $erreur);
    }

    public function testCommandeInconnue(): void
    {
        [$code, $sortie, $erreur] = $this->executer($this->kernel(), 'nimporte');

        self::assertSame(2, $code);
        self::assertStringContainsString('Commande inconnue', $erreur);
        self::assertStringContainsString('Usage', $sortie);
    }
}
