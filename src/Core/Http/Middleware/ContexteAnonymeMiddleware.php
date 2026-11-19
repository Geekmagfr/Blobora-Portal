<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Middleware;

use PortailAsso\Core\Http\ContexteSession;
use PortailAsso\Core\Kernel\Http\MiddlewareInterface;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;

/** Sans base de données (assistant d'installation, tests) : contexte anonyme. */
final class ContexteAnonymeMiddleware implements MiddlewareInterface
{
    public function traiter(Request $requete, callable $suivant): Response
    {
        $cookie = (string) $requete->cookie(SessionMiddleware::COOKIE_CSRF, '');
        $jeton = 1 === preg_match('/^[a-f0-9]{64}$/', $cookie) ? $cookie : bin2hex(random_bytes(32));

        return $suivant($requete->avecAttribut(ContexteSession::ATTRIBUT, new ContexteSession(null, null, $jeton)));
    }
}
