<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Aide;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Aide\SourcesAide;
use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Modules\Aide\Service\CatalogueAide;
use PortailAsso\Modules\Aide\Service\Compilateur;
use PortailAsso\Modules\Aide\Service\ConvertisseurMarkdown;
use PortailAsso\Modules\Aide\Service\Verificateur;
use Psr\Log\NullLogger;

/**
 * L'aide livrée avec le portail (noyau et tous les modules) : `aide:verifier`
 * sans erreur ni écran sans article, et vouvoiement (modules/aide/SPECIFICATION.md §6, §8.1).
 */
final class ContenuAideTest extends TestCase
{
    public function testLAideLivreeEstValideEtCouvreChaqueEcran(): void
    {
        $racine = \dirname(__DIR__, 3);
        $registre = ModuleRegistry::decouvrir($racine.'/src/Modules');
        $tous = array_keys($registre->disponibles());
        $kernel = new Kernel($racine, Config::depuisTableau(['app' => ['env' => 'test', 'url' => 'http://portail.test'], 'db' => ['dsn' => ''], 'modules' => ['defaut' => $tous]]), $registre);
        self::assertSame($tous, array_values(array_intersect($tous, $kernel->modules()->idsActifs())), 'tous les modules actifs');

        $cache = sys_get_temp_dir().'/aide-cache-'.bin2hex(random_bytes(4));
        $catalogue = new CatalogueAide($kernel->conteneur()->get(SourcesAide::class), new Compilateur(new ConvertisseurMarkdown()), 'fr', $cache, new NullLogger());
        $resultat = (new Verificateur($catalogue, $kernel->modules(), $kernel->conteneur()->get(RouteCollection::class)))->verifier();
        array_map('unlink', glob($cache.'/*') ?: []);
        @rmdir($cache);

        self::assertSame([], $resultat['erreurs']);
        self::assertSame([], $resultat['avertissements'], 'chaque écran a son article');
        self::assertGreaterThan(40, $resultat['articles']);
        foreach (['core', ...$tous] as $composant) {
            self::assertArrayHasKey($composant, $catalogue->catalogue()->composants, 'aide du composant '.$composant);
        }
    }

    public function testVouvoiement(): void
    {
        $fautifs = [];
        $racine = \dirname(__DIR__, 3).'/src';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS)) as $fichier) {
            /** @var \SplFileInfo $fichier */
            if (!str_ends_with($fichier->getFilename(), '.md') || !str_contains($fichier->getPathname(), '/Aide/')) {
                continue;
            }
            if (1 === preg_match('/\b(tu|toi|ton|ta|tes|te|t\'|vas|peux|dois|choisis)\b/iu', (string) file_get_contents($fichier->getPathname()), $m)) {
                $fautifs[] = basename($fichier->getPathname()).' : « '.$m[0].' »';
            }
        }

        self::assertSame([], $fautifs);
    }
}
