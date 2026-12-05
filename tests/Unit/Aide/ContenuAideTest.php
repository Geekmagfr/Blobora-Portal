<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Aide;

use Blobora\Core\Domain\Aide\SourcesAide;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Modules\Aide\Service\CatalogueAide;
use Blobora\Modules\Aide\Service\Compilateur;
use Blobora\Modules\Aide\Service\ConvertisseurMarkdown;
use Blobora\Modules\Aide\Service\Verificateur;
use PHPUnit\Framework\TestCase;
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
        $kernel = new Kernel($racine, Config::depuisTableau(['app' => ['env' => 'test', 'url' => 'http://portail.test'], 'db' => ['dsn' => ''], 'modules' => ['defaut' => $tous],
            // Hors production : les modules réservés à un environnement d'essai (Gestion du catalogue) sont aussi chargés.
            'environnement' => ['nom' => 'developpement']]), $registre);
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
