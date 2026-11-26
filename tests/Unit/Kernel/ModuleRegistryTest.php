<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Tests\Fixtures\ModuleDependant\Module as ModuleDependant;
use PortailAsso\Tests\Fixtures\ModuleTest\Module as ModuleEssai;

/** ACCEPTANCE_TESTS 1.10 — découverte et activation des modules. */
final class ModuleRegistryTest extends TestCase
{
    public function testNEnregistreQueLesRoutesDesModulesActifs(): void
    {
        $registre = new ModuleRegistry([new ModuleEssai()]);
        $registre->activer([], '0.1.0');
        $routes = new RouteCollection();
        $registre->enregistrerRoutes($routes);
        self::assertFalse($routes->aNom('essai.voir'));

        $registre->activer(['essai'], '0.1.0');
        $routes = new RouteCollection();
        $registre->enregistrerRoutes($routes);
        self::assertTrue($routes->aNom('essai.voir'));
        self::assertSame('essai', $routes->parNom('essai.voir')->composant());
    }

    public function testActiveDansLOrdreDesDependances(): void
    {
        $registre = new ModuleRegistry([new ModuleDependant(), new ModuleEssai()]);

        $refuses = $registre->activer(['dependant', 'essai'], '0.1.0');

        self::assertSame([], $refuses);
        self::assertSame(['essai', 'dependant'], $registre->idsActifs());
    }

    public function testRefuseUnModuleDontLaDependanceManque(): void
    {
        $registre = new ModuleRegistry([new ModuleDependant(), new ModuleEssai()]);

        $refuses = $registre->activer(['dependant'], '0.1.0');

        self::assertSame([], $registre->idsActifs());
        self::assertArrayHasKey('dependant', $refuses);
        self::assertStringContainsString('essai', $refuses['dependant']);
    }

    public function testRefuseUneVersionDeDependanceInsuffisante(): void
    {
        $registre = new ModuleRegistry([new ModuleDependant('>=2.0'), new ModuleEssai()]);

        $refuses = $registre->activer(['essai', 'dependant'], '0.1.0');

        self::assertSame(['essai'], $registre->idsActifs());
        self::assertStringContainsString('>=2.0', $refuses['dependant']);
    }

    public function testRefuseUnNoyauTropAncien(): void
    {
        $registre = new ModuleRegistry([new ModuleEssai()]);

        $refuses = $registre->activer(['essai'], '0.0.9');

        self::assertSame([], $registre->idsActifs());
        self::assertStringContainsString('noyau', $refuses['essai']);
    }

    public function testSignaleUnModuleInconnu(): void
    {
        $registre = new ModuleRegistry();

        self::assertSame(['stock' => 'module introuvable'], $registre->activer(['stock'], '0.1.0'));
    }

    public function testAgregePermissionsMatriceMenuEtWidgets(): void
    {
        $registre = new ModuleRegistry([new ModuleEssai(), new ModuleDependant()]);
        $registre->activer(['essai', 'dependant'], '0.1.0');

        self::assertArrayHasKey('essai.creer', $registre->permissions());
        self::assertArrayHasKey('dependant.voir', $registre->permissions());
        self::assertSame(['essai.voir', 'dependant.voir'], $registre->matrice()['lecteur']);
        self::assertSame(['dependant', 'essai'], array_column($registre->menu(), 'module'), 'le menu est trié par ordre');
        self::assertSame(['essai.compteur'], array_map(static fn ($w): string => $w->id(), $registre->widgetsDe('essai', new Container())));
        self::assertSame([], $registre->widgetsDe('inconnu', new Container()), 'module inactif ou inconnu : aucun widget');
    }

    public function testExigeLePrefixeDesPermissions(): void
    {
        $module = new class extends ModuleAbstrait {
            public function id(): string
            {
                return 'mal';
            }

            public function libelle(): string
            {
                return 'Mal préfixé';
            }

            public function version(): string
            {
                return '1.0';
            }

            public function permissions(): array
            {
                return ['autre.chose' => 'x'];
            }
        };
        $registre = new ModuleRegistry([$module]);
        $registre->activer(['mal'], '0.1.0');

        $this->expectException(\LogicException::class);
        $registre->permissions();
    }

    public function testRefuseUnIdentifiantInvalideOuEnDouble(): void
    {
        $registre = new ModuleRegistry([new ModuleEssai()]);
        try {
            $registre->enregistrer(new ModuleEssai());
            self::fail('Doublon accepté.');
        } catch (\LogicException) {
            self::addToAssertionCount(1);
        }

        $invalide = new class extends ModuleAbstrait {
            public function id(): string
            {
                return 'Stock';
            }

            public function libelle(): string
            {
                return 'x';
            }

            public function version(): string
            {
                return '1';
            }
        };
        $this->expectException(\InvalidArgumentException::class);
        $registre->enregistrer($invalide);
    }

    public function testDecouvreLesModulesSurLeDisque(): void
    {
        $dossier = sys_get_temp_dir().'/modules-'.bin2hex(random_bytes(4));
        mkdir($dossier.'/Vide', 0o777, true);

        $registre = ModuleRegistry::decouvrir($dossier);
        self::assertSame([], $registre->disponibles(), 'un dossier sans Module.php est ignoré');

        rmdir($dossier.'/Vide');
        rmdir($dossier);
        self::assertSame([], ModuleRegistry::decouvrir('/inexistant')->disponibles());
    }

    public function testComparaisonDeVersions(): void
    {
        self::assertTrue(ModuleRegistry::satisfait('0.1.0-dev', '>=0.1'));
        self::assertTrue(ModuleRegistry::satisfait('1.10.0', '>=1.9'));
        self::assertFalse(ModuleRegistry::satisfait('0.9', '>=1.0'));
        self::assertTrue(ModuleRegistry::satisfait('0.1', '*'));
        $this->expectException(\InvalidArgumentException::class);
        ModuleRegistry::satisfait('1.0', '^1.0');
    }
}
