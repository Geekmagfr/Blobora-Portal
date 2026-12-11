<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Kernel;

use Blobora\Core\Kernel\Module\ModuleRegistry;
use PHPUnit\Framework\TestCase;

/** Chaque module tient dans son dossier et se charge sans Composer (ADR 0041). */
final class ModulesAutonomesTest extends TestCase
{
    public function testLeChargeurDuNoyauTrouveLesClassesDUnModuleDepose(): void
    {
        $dossier = sys_get_temp_dir().'/modules-'.bin2hex(random_bytes(4));
        $classe = 'Faux'.bin2hex(random_bytes(3));
        mkdir($dossier.'/'.$classe.'/Service', 0o777, true);
        file_put_contents($dossier.'/'.$classe.'/Service/Truc.php', '<?php namespace Blobora\\Modules\\'.$classe.'\\Service; final class Truc { public const OK = 1; }');
        file_put_contents($dossier.'/Hors.php', '<?php namespace Blobora\\Modules; final class Hors {}');

        self::assertFalse(class_exists('Blobora\\Modules\\'.$classe.'\\Service\\Truc'), 'inconnue de Composer');
        ModuleRegistry::enregistrerChargeur($dossier);
        self::assertTrue(class_exists('Blobora\\Modules\\'.$classe.'\\Service\\Truc'), 'chargée depuis le dossier du module');
        self::assertFalse(class_exists('Blobora\\Modules\\'.$classe.'\\..\\Hors'), 'jamais de remontée');
        exec('rm -rf '.escapeshellarg($dossier));
    }

    public function testToutLeModuleEstDansSonDossier(): void
    {
        $racine = \dirname(__DIR__, 3);
        $registre = ModuleRegistry::decouvrir($racine.'/src/Modules');
        self::assertCount(10, $registre->disponibles());
        foreach ($registre->disponibles() as $id => $module) {
            $dossier = realpath(\dirname((string) (new \ReflectionClass($module))->getFileName()));
            foreach ([$module->dossierTemplates(), $module->dossierTraductions(), $module->dossierAide(), $module->dossierMigrations()] as $sousDossier) {
                if (null !== $sousDossier) {
                    self::assertStringStartsWith((string) $dossier, (string) realpath($sousDossier), $id);
                }
            }
            self::assertNotNull($module->dossierTraductions(), $id.' : traductions dans le module');
        }
        // Plus aucun fichier de module dans les dossiers communs du noyau.
        self::assertSame([], glob($racine.'/migrations/*', \GLOB_ONLYDIR) === [$racine.'/migrations/core'] ? [] : glob($racine.'/migrations/*', \GLOB_ONLYDIR));
        self::assertDirectoryDoesNotExist($racine.'/templates/modules');
        self::assertSame([$racine.'/translations/fr/core.php'], glob($racine.'/translations/fr/*.php'));
        $composer = json_decode((string) file_get_contents($racine.'/composer.json'), true);
        self::assertArrayNotHasKey('Blobora\\Modules\\', $composer['autoload']['psr-4'], 'modules hors de la classmap de l\'archive');
    }
}
