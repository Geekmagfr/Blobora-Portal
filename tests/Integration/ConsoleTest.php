<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration;

use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Console\Console;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Tests\Fixtures\ModuleTest\Module as ModuleEssai;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\RacineTemporaire;
use PHPUnit\Framework\TestCase;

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

    /**
     * Un dernier argument terminé par un saut de ligne est fourni sur l'entrée standard.
     *
     * @return array{0: int, 1: string, 2: string} code, sortie, erreurs
     */
    private function executer(Kernel $kernel, string ...$arguments): array
    {
        $arguments = array_values($arguments);
        $entree = fopen('php://memory', 'w+');
        $sortie = fopen('php://memory', 'w+');
        $erreur = fopen('php://memory', 'w+');
        self::assertIsResource($entree);
        self::assertIsResource($sortie);
        self::assertIsResource($erreur);
        if ([] !== $arguments && str_ends_with($arguments[array_key_last($arguments)], "\n")) {
            fwrite($entree, (string) array_pop($arguments));
            rewind($entree);
        }
        $code = (new Console($kernel, $sortie, $erreur, $entree))->executer($arguments);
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

    /** ACCEPTANCE_TESTS 2.10 — installation en ligne de commande. */
    public function testInstallEnLigneDeCommande(): void
    {
        $kernel = $this->kernelNonInstalle();
        [$code, $sortie, $erreur] = $this->executer($kernel, 'install', '--admin', 'eric', '--environnement', 'production', '--association=Léognan en transition', "une phrase de passe solide\n");

        self::assertSame(0, $code, $erreur);
        self::assertStringContainsString('[Fait] Création du compte administrateur', $sortie);
        self::assertStringContainsString('Installation terminée. Administrateur : eric', $sortie);
        self::assertFileExists($this->racine->chemin.'/var/installed.lock');
        $hash = (string) $this->pdo->query("SELECT mot_de_passe_hash FROM utilisateurs WHERE identifiant = 'eric'")->fetchColumn();
        self::assertTrue(password_verify('une phrase de passe solide', $hash));
        self::assertSame('"Léognan en transition"', $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'portail.nom'")->fetchColumn());
        self::assertSame(['nom' => 'production'], (require $this->racine->chemin.'/var/config.php')['environnement'], 'environnement écrit par l\'installation (ADR 0043)');

        [$code, , $erreur] = $this->executer($this->kernelNonInstalle(), 'install', '--admin', 'eric', "une phrase de passe solide\n");
        self::assertSame(1, $code);
        self::assertStringContainsString('déjà installé', $erreur);
    }

    public function testInstallRefuseUnMotDePasseCourt(): void
    {
        [$code, , $erreur] = $this->executer($this->kernelNonInstalle(), 'install', '--admin', 'eric', "court\n");

        self::assertSame(1, $code);
        self::assertStringContainsString('au moins 12 caractères', $erreur);
        self::assertFileDoesNotExist($this->racine->chemin.'/var/installed.lock');
    }

    public function testInstallExigeLEnvironnement(): void
    {
        [$code, , $erreur] = $this->executer($this->kernelNonInstalle(), 'install', '--admin', 'eric', "une phrase de passe solide\n");

        self::assertSame(1, $code);
        self::assertStringContainsString('environnement', $erreur);
        self::assertFileDoesNotExist($this->racine->chemin.'/var/installed.lock');
    }

    /** environnements.md §3.1 — déclaration par la console (VPS mis à jour par deploy.sh). */
    public function testDeclarerLEnvironnement(): void
    {
        $this->executer($this->kernel(), 'migrate');
        $this->racine->ecrireConfig(['app' => ['env' => 'prod', 'cle' => 'cle-secrete'], 'db' => ['dsn' => 'mysql:host=x']]);

        [$code, , $erreur] = $this->executer($this->kernel(), 'environnement:declarer', 'développement');
        self::assertSame(1, $code);
        self::assertStringContainsString('Environnement inconnu', $erreur);

        [$code, $sortie, $erreur] = $this->executer($this->kernel(), 'environnement:declarer', 'recette', '--courriel-controle', 'essais@exemple.org');
        self::assertSame(0, $code, $erreur);
        self::assertStringContainsString('Environnement déclaré : Recette.', $sortie);
        $config = require $this->racine->chemin.'/var/config.php';
        self::assertSame(['nom' => 'recette', 'courriel_controle' => 'essais@exemple.org'], $config['environnement']);
        self::assertSame('cle-secrete', $config['app']['cle'], 'le reste de la configuration est conservé');
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'environnement_declare'")->fetchColumn());

        [$code, , $erreur] = $this->executer($this->kernel(), 'environnement:declarer', 'production');
        self::assertSame(1, $code, 'déjà déclaré');
        self::assertStringContainsString('--forcer', $erreur);

        [$code] = $this->executer($this->kernel(), 'environnement:declarer', 'production', '--forcer');
        self::assertSame(0, $code);
        self::assertSame(['nom' => 'production'], (require $this->racine->chemin.'/var/config.php')['environnement']);
    }

    public function testInstallExigeLAdministrateur(): void
    {
        [$code, , $erreur] = $this->executer($this->kernelNonInstalle(), 'install');

        self::assertSame(1, $code);
        self::assertStringContainsString('--admin', $erreur);
    }

    public function testLectureDesOptions(): void
    {
        self::assertSame(
            ['admin' => 'eric', 'association' => 'A B', 'demo' => true, 'modules' => 'stock,dons'],
            Console::options(['--admin', 'eric', '--association=A B', '--demo', '--modules', 'stock,dons', 'ignoré']),
        );
    }

    /** Portail non installé, base fournie par l'environnement (comme Docker ou la CI). */
    private function kernelNonInstalle(): Kernel
    {
        return new Kernel($this->racine->chemin, Config::charger($this->racine->chemin.'/var', [
            'PORTAIL_DB_DSN' => BaseDeTest::dsn(),
            'PORTAIL_DB_UTILISATEUR' => BaseDeTest::utilisateur(),
            'PORTAIL_DB_MOT_DE_PASSE' => BaseDeTest::motDePasse(),
            'PORTAIL_APP_ENV' => 'test',
        ]), new ModuleRegistry());
    }

    public function testCommandeInconnue(): void
    {
        [$code, $sortie, $erreur] = $this->executer($this->kernel(), 'nimporte');

        self::assertSame(2, $code);
        self::assertStringContainsString('Commande inconnue', $erreur);
        self::assertStringContainsString('Usage', $sortie);
    }
}
