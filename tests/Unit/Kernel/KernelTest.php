<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Tests\Fixtures\ModuleTest\Module as ModuleEssai;
use PortailAsso\Tests\Support\RacineTemporaire;

/** ACCEPTANCE_TESTS 1.4, 1.5, 1.7, 1.10, 1.11 — comportement HTTP du noyau. */
final class KernelTest extends TestCase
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

    /** @param list<string> $modules */
    private function kernel(string $env = 'prod', bool $installee = true, array $modules = []): Kernel
    {
        $config = Config::depuisTableau([
            'app' => ['env' => $env, 'cle' => 'cle-application-secrete'],
            'modules' => ['defaut' => $modules],
        ], $installee);

        return new Kernel($this->racine->chemin, $config, new ModuleRegistry([new ModuleEssai()]), 'idtest');
    }

    public function testAccueilAvecGabaritEtEnTetes(): void
    {
        $reponse = $this->kernel()->handle(Request::creer('GET', '/'));

        self::assertSame(200, $reponse->statut());
        self::assertStringContainsString('<html lang="fr">', $reponse->corps());
        self::assertStringContainsString('portail-asso', $reponse->corps());
        self::assertNotNull($reponse->entete('Content-Security-Policy'));
        self::assertSame('DENY', $reponse->entete('X-Frame-Options'));
    }

    public function testHeadEstAccepte(): void
    {
        self::assertSame(200, $this->kernel()->handle(Request::creer('HEAD', '/'))->statut());
    }

    public function testPage404AuGabaritDuPortail(): void
    {
        $reponse = $this->kernel()->handle(Request::creer('GET', '/inexistant'));

        self::assertSame(404, $reponse->statut());
        self::assertStringContainsString('Page introuvable', $reponse->corps());
        self::assertStringContainsString('class="entete"', $reponse->corps());
        self::assertNotNull($reponse->entete('Content-Security-Policy'), 'les pages d\'erreur portent aussi les en-têtes');
    }

    public function testLeCodeSourceNEstJamaisServi(): void
    {
        $kernel = $this->kernel();
        foreach (['/src/Core/Kernel/Kernel.php', '/var/config.php', '/.git/config', '/vendor/autoload.php', '/migrations/core/0001_parametres.sql'] as $chemin) {
            self::assertSame(404, $kernel->handle(Request::creer('GET', $chemin))->statut(), $chemin);
        }
    }

    public function test405AvecEnTeteAllow(): void
    {
        $reponse = $this->kernel()->handle(Request::creer('POST', '/'));

        self::assertSame(405, $reponse->statut());
        self::assertSame('GET, HEAD', $reponse->entete('Allow'));
    }

    public function testErreur500SansTraceEnProduction(): void
    {
        $kernel = $this->kernel('prod');
        $kernel->routes()->get('/boom', static fn (Request $r): Response => throw new \RuntimeException('Détail interne cle-application-secrete'));

        $reponse = $kernel->handle(Request::creer('GET', '/boom'));

        self::assertSame(500, $reponse->statut());
        self::assertStringContainsString('Erreur interne', $reponse->corps());
        self::assertStringContainsString('idtest', $reponse->corps(), 'la référence de l\'incident est affichée');
        self::assertStringNotContainsString('Détail interne', $reponse->corps());
        self::assertStringNotContainsString('KernelTest.php', $reponse->corps());

        $logs = implode('', $this->racine->logs());
        self::assertStringContainsString('Détail interne', $logs, 'le détail va dans les logs');
        self::assertStringNotContainsString('cle-application-secrete', $logs, 'sans le secret');
    }

    public function testErreur500AvecTraceEnDeveloppement(): void
    {
        $kernel = $this->kernel('dev');
        $kernel->routes()->get('/boom', static fn (Request $r): Response => throw new \RuntimeException('Détail interne'));

        $reponse = $kernel->handle(Request::creer('GET', '/boom'));

        self::assertSame(500, $reponse->statut());
        self::assertStringContainsString('Détail interne', $reponse->corps());
        self::assertStringContainsString('RuntimeException', $reponse->corps());
    }

    public function testErreurEnJsonPourLApi(): void
    {
        $reponse = $this->kernel('prod')->handle(Request::creer('GET', '/api/v1/inexistant'));

        self::assertSame(404, $reponse->statut());
        self::assertSame(['erreur' => ['code' => '404', 'message' => 'Page introuvable']], json_decode($reponse->corps(), true));
    }

    public function testPortailNonInstalleNeSertAucuneRoute(): void
    {
        $kernel = $this->kernel(installee: false);

        foreach (['/', '/sante', '/inexistant'] as $chemin) {
            $reponse = $kernel->handle(Request::creer('GET', $chemin));
            self::assertSame(503, $reponse->statut(), $chemin);
            self::assertStringContainsString('Portail non installé', $reponse->corps());
        }
        self::assertSame(503, $kernel->handle(Request::creer('GET', '/api/v1/x'))->statut());
    }

    public function testLesRoutesDUnModuleNExistentQueSIlEstActif(): void
    {
        self::assertSame(404, $this->kernel(modules: [])->handle(Request::creer('GET', '/essai/A1'))->statut());

        $reponse = $this->kernel(modules: ['essai'])->handle(Request::creer('GET', '/essai/A1'));
        self::assertSame(200, $reponse->statut());
        self::assertSame('essai A1', $reponse->corps());
    }

    public function testUnModuleInconnuEstSignaleSansBloquer(): void
    {
        $kernel = $this->kernel(modules: ['stock']);

        self::assertSame(200, $kernel->handle(Request::creer('GET', '/'))->statut());
        self::assertSame(['stock' => 'module introuvable'], $kernel->modulesRefuses());
        self::assertStringContainsString('Module "stock" non activé', implode('', $this->racine->logs()));
    }

    public function testSante(): void
    {
        $reponse = $this->kernel(modules: ['essai'])->handle(Request::creer('GET', '/sante'));

        self::assertSame(200, $reponse->statut());
        self::assertSame(['application' => 'portail-asso', 'version' => Kernel::VERSION, 'modules' => ['essai']], json_decode($reponse->corps(), true));
        self::assertSame('no-store', $reponse->entete('Cache-Control'));
    }
}
