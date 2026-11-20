<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Http\SecurityHeadersMiddleware;

/** ACCEPTANCE_TESTS 1.6 — routeur. */
final class RouteCollectionTest extends TestCase
{
    private function gestionnaire(): \Closure
    {
        return static fn (Request $r): Response => Response::texte('ok');
    }

    public function testResoutLesParametresNommes(): void
    {
        $routes = new RouteCollection();
        $routes->get('/objets/{code}', $this->gestionnaire(), ['nom' => 'objet']);

        [$route, $parametres] = $routes->resoudre('GET', '/objets/VELO-000123');

        self::assertSame('objet', $route->nom());
        self::assertSame(['code' => 'VELO-000123'], $parametres);
    }

    public function testRespecteLesContraintes(): void
    {
        $routes = new RouteCollection();
        $routes->get('/prets/{id:\d+}', $this->gestionnaire());

        self::assertSame(['id' => '42'], $routes->resoudre('GET', '/prets/42')[1]);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(404);
        $routes->resoudre('GET', '/prets/abc');
    }

    public function testGereToutesLesMethodes(): void
    {
        $routes = new RouteCollection();
        $routes->get('/r', $this->gestionnaire(), ['nom' => 'g']);
        $routes->post('/r', $this->gestionnaire(), ['nom' => 'p']);
        $routes->put('/r', $this->gestionnaire(), ['nom' => 'u']);
        $routes->patch('/r', $this->gestionnaire(), ['nom' => 'a']);
        $routes->delete('/r', $this->gestionnaire(), ['nom' => 'd']);

        foreach (['GET' => 'g', 'HEAD' => 'g', 'POST' => 'p', 'PUT' => 'u', 'PATCH' => 'a', 'DELETE' => 'd'] as $methode => $nom) {
            self::assertSame($nom, $routes->resoudre($methode, '/r')[0]->nom(), $methode);
        }
    }

    public function testContrainteAvecQuantificateur(): void
    {
        $routes = new RouteCollection();
        $routes->get('/journal/{type:[a-z][a-z0-9_.]{0,39}}/{id:\d+}', $this->gestionnaire(), ['nom' => 'journal']);

        self::assertSame(['type' => 'stock.objet', 'id' => '7'], $routes->resoudre('GET', '/journal/stock.objet/7')[1]);
        self::assertSame('/journal/utilisateur/3', $routes->url('journal', ['type' => 'utilisateur', 'id' => 3]));
        try {
            $routes->resoudre('GET', '/journal/'.str_repeat('a', 41).'/7');
            self::fail('Une 404 était attendue au-delà de 40 caractères.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->statut());
        }
    }

    public function testRenvoie405AvecLesMethodesAutorisees(): void
    {
        $routes = new RouteCollection();
        $routes->get('/seulement-get', $this->gestionnaire());

        try {
            $routes->resoudre('POST', '/seulement-get');
            self::fail('Une 405 était attendue.');
        } catch (HttpException $e) {
            self::assertSame(405, $e->statut());
            self::assertSame('GET, HEAD', $e->entetes()['Allow']);
        }
    }

    public function testRenvoie404SiAucuneRoute(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(404);
        (new RouteCollection())->resoudre('GET', '/inexistant');
    }

    public function testLesGroupesAppliquentPrefixeMiddlewaresEtComposant(): void
    {
        $a = new SecurityHeadersMiddleware();
        $b = new SecurityHeadersMiddleware(true);
        $routes = new RouteCollection();
        $routes->groupe('/stock', static function (RouteCollection $r) use ($b): void {
            $r->groupe('/objets', static function (RouteCollection $r): void {
                $r->get('/{code}', static fn (Request $q): Response => Response::texte('x'), ['nom' => 'stock.objet']);
            }, [$b]);
        }, [$a], 'stock');
        $routes->get('/hors-groupe', $this->gestionnaire(), ['nom' => 'hors']);

        $route = $routes->parNom('stock.objet');
        self::assertSame('/stock/objets/{code}', $route->motif());
        self::assertSame([$a, $b], $route->middlewares());
        self::assertSame('stock', $route->composant());
        self::assertSame([], $routes->parNom('hors')->middlewares());
        self::assertSame('core', $routes->parNom('hors')->composant());
    }

    public function testGenereLesUrls(): void
    {
        $routes = new RouteCollection();
        $routes->get('/objets/{code}', $this->gestionnaire(), ['nom' => 'objet']);

        self::assertSame('/objets/VELO-000001', $routes->url('objet', ['code' => 'VELO-000001']));
        self::assertSame('/objets/a%20b', $routes->url('objet', ['code' => 'a b']));

        $this->expectException(\InvalidArgumentException::class);
        $routes->url('objet');
    }

    public function testRefuseUnNomEnDouble(): void
    {
        $routes = new RouteCollection();
        $routes->get('/a', $this->gestionnaire(), ['nom' => 'x']);

        $this->expectException(\LogicException::class);
        $routes->get('/b', $this->gestionnaire(), ['nom' => 'x']);
    }

    public function testDistingueLesRoutesDEcriture(): void
    {
        $routes = new RouteCollection();
        self::assertFalse($routes->get('/l', $this->gestionnaire())->estEcriture());
        self::assertTrue($routes->post('/e', $this->gestionnaire())->estEcriture());
    }

    public function testNormaliseLesChemins(): void
    {
        self::assertSame('/', Request::normaliserChemin(''));
        self::assertSame('/objets', Request::normaliserChemin('/objets/'));
        self::assertSame('/objets', Request::normaliserChemin('objets'));
    }
}
