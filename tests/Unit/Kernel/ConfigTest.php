<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Environnement;
use PortailAsso\Tests\Support\RacineTemporaire;

/** ACCEPTANCE_TESTS 1.7 — configuration. */
final class ConfigTest extends TestCase
{
    private RacineTemporaire $racine;

    protected function setUp(): void
    {
        $this->racine = new RacineTemporaire();
    }

    protected function tearDown(): void
    {
        $this->racine->supprimer();
    }

    public function testSansFichierLePortailNEstPasInstalle(): void
    {
        $config = Config::charger($this->racine->chemin.'/var', []);

        self::assertFalse($config->estInstallee());
        self::assertSame(Environnement::Production, $config->environnement());
        self::assertSame([], $config->modulesParDefaut());
    }

    public function testLitLeFichierDeConfiguration(): void
    {
        $this->racine->ecrireConfig([
            'app' => ['env' => 'dev', 'fuseau' => 'Europe/Paris'],
            'db' => ['dsn' => 'mysql:host=x', 'mot_de_passe' => 'secret-sql'],
        ]);

        $config = Config::charger($this->racine->chemin.'/var', []);

        self::assertFalse($config->estInstallee(), 'config.php seul ne suffit pas : l\'assistant l\'écrit avant la fin');
        self::assertSame(Environnement::Developpement, $config->environnement());
        self::assertSame('Europe/Paris', $config->chaine('app.fuseau'));
        self::assertSame('mysql:host=x', $config->chaine('db.dsn'));
        self::assertNull($config->get('db.inexistant'));
        self::assertContains('secret-sql', $config->secrets());
    }

    public function testLEnvironnementSurchargeLeFichier(): void
    {
        $this->racine->ecrireConfig(['db' => ['dsn' => 'mysql:host=fichier']]);

        $config = Config::charger($this->racine->chemin.'/var', [
            'PORTAIL_DB_DSN' => 'mysql:host=env',
            'PORTAIL_MODULES_DEFAUT' => 'stock, adherents',
            'PORTAIL_APP_ENV' => 'test',
        ]);

        self::assertSame('mysql:host=env', $config->chaine('db.dsn'));
        self::assertSame(['stock', 'adherents'], $config->modulesParDefaut());
        self::assertSame(Environnement::Test, $config->environnement());
    }

    public function testLeVerrouMarqueLInstallation(): void
    {
        $this->racine->ecrireConfig(['db' => ['dsn' => 'mysql:host=x']]);
        touch($this->racine->chemin.'/var/'.Config::VERROU);

        self::assertTrue(Config::charger($this->racine->chemin.'/var', [])->estInstallee());
    }

    public function testInstallationParLEnvironnementSeulement(): void
    {
        $config = Config::charger($this->racine->chemin.'/var', ['PORTAIL_DB_DSN' => 'mysql:host=x', 'PORTAIL_INSTALLEE' => '1']);
        self::assertTrue($config->estInstallee());

        self::assertFalse(Config::charger($this->racine->chemin.'/var', ['PORTAIL_INSTALLEE' => '0'])->estInstallee());
    }

    public function testRefuseUnFichierQuiNeRetournePasUnTableau(): void
    {
        file_put_contents($this->racine->chemin.'/var/config.php', '<?php return "non";');

        $this->expectException(\RuntimeException::class);
        Config::charger($this->racine->chemin.'/var', []);
    }

    public function testEnvironnementInconnuEgaleProduction(): void
    {
        self::assertSame(Environnement::Production, Environnement::depuis('nimporte'));
        self::assertFalse(Environnement::Production->afficheTraces());
        self::assertTrue(Environnement::Developpement->afficheTraces());
    }
}
