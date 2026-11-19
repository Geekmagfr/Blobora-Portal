<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Http\MiddlewareInterface;
use PortailAsso\Core\Kernel\Http\Pipeline;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Http\SecurityHeadersMiddleware;

/** ACCEPTANCE_TESTS 1.11 — en-têtes de sécurité ; pipeline de middlewares. */
final class HttpTest extends TestCase
{
    public function testLesEnTetesDeSecuriteSontPoses(): void
    {
        $reponse = (new Pipeline())
            ->ajouter(new SecurityHeadersMiddleware())
            ->executer(Request::creer('GET', '/'), static fn (Request $r): Response => Response::html('ok'));

        $csp = (string) $reponse->entete('Content-Security-Policy');
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9_-]{24}'/", $csp);
        self::assertStringNotContainsString('unsafe-inline', $csp);
        self::assertStringNotContainsString('unsafe-eval', $csp);
        self::assertSame('nosniff', $reponse->entete('X-Content-Type-Options'));
        self::assertSame('strict-origin-when-cross-origin', $reponse->entete('Referrer-Policy'));
        self::assertSame('DENY', $reponse->entete('X-Frame-Options'));
        self::assertNull($reponse->entete('Strict-Transport-Security'), 'pas de HSTS hors HTTPS');
    }

    public function testLeNonceEstTransmisALaRequete(): void
    {
        $nonceVu = null;
        $reponse = (new Pipeline())
            ->ajouter(new SecurityHeadersMiddleware())
            ->executer(Request::creer('GET', '/'), static function (Request $r) use (&$nonceVu): Response {
                $nonceVu = $r->attribut('csp_nonce');

                return Response::html('ok');
            });

        self::assertIsString($nonceVu);
        self::assertStringContainsString("'nonce-".$nonceVu."'", (string) $reponse->entete('Content-Security-Policy'));
    }

    public function testHstsEnHttps(): void
    {
        $reponse = (new Pipeline())
            ->ajouter(new SecurityHeadersMiddleware(true))
            ->executer(Request::creer('GET', '/'), static fn (Request $r): Response => Response::html('ok'));

        self::assertStringStartsWith('max-age=', (string) $reponse->entete('Strict-Transport-Security'));
    }

    public function testUnePageEmbarquablePeutAssouplirXFrameOptions(): void
    {
        $reponse = (new Pipeline())
            ->ajouter(new SecurityHeadersMiddleware())
            ->executer(Request::creer('GET', '/'), static fn (Request $r): Response => Response::html('ok')->avecEntete('X-Frame-Options', 'SAMEORIGIN'));

        self::assertSame('SAMEORIGIN', $reponse->entete('X-Frame-Options'));
    }

    public function testLesMiddlewaresSExecutentDansLOrdre(): void
    {
        /** @var \ArrayObject<int, string> $trace */
        $trace = new \ArrayObject();
        $fabrique = static function (string $nom) use ($trace): MiddlewareInterface {
            return new class($nom, $trace) implements MiddlewareInterface {
                /** @param \ArrayObject<int, string> $trace */
                public function __construct(private readonly string $nom, private readonly \ArrayObject $trace)
                {
                }

                public function traiter(Request $requete, callable $suivant): Response
                {
                    $this->trace->append('avant '.$this->nom);
                    $reponse = $suivant($requete);
                    $this->trace->append('après '.$this->nom);

                    return $reponse;
                }
            };
        };
        (new Pipeline())->ajouter($fabrique('A'))->ajouter($fabrique('B'))
            ->executer(Request::creer('GET', '/'), static function (Request $r) use ($trace): Response {
                $trace->append('noyau');

                return Response::html('');
            });

        self::assertSame(['avant A', 'avant B', 'noyau', 'après B', 'après A'], $trace->getArrayCopy());
    }

    public function testRequeteEtReponse(): void
    {
        $requete = Request::creer('post', '/objets/?page=2', ['nom' => 'x'], ['HX-Request' => 'true', 'Accept' => 'application/json']);
        self::assertSame('POST', $requete->methode());
        self::assertSame('/objets', $requete->chemin());
        self::assertSame('2', $requete->query('page'));
        self::assertSame('x', $requete->post('nom'));
        self::assertTrue($requete->estHtmx());
        self::assertTrue($requete->attendJson());
        self::assertTrue($requete->estEcriture());
        self::assertFalse(Request::creer('GET', '/')->estEcriture());

        $json = Response::json(['é' => 1], 201);
        self::assertSame('{"é":1}', $json->corps());
        self::assertSame(201, $json->statut());
        self::assertSame('application/json; charset=utf-8', $json->entete('content-type'));
        self::assertSame('/x', Response::redirection('/x')->entete('Location'));
    }
}
