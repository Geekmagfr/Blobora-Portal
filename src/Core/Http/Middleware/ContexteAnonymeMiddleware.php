<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Middleware;

use Blobora\Core\Http\ContexteSession;
use Blobora\Core\Kernel\Http\MiddlewareInterface;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;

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
