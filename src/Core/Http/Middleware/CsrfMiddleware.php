<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Middleware;

use PortailAsso\Core\Http\ContexteSession;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\MiddlewareInterface;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;

/**
 * Toute requête modifiante (POST, PUT, PATCH, DELETE) doit porter le jeton
 * anti-CSRF : champ « _csrf » des formulaires, ou en-tête « X-CSRF-Token »
 * pour htmx (SECURITY.md §5). Jeton de la session si l'utilisateur est
 * connecté, du cookie « pa_csrf » sinon.
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    public const CHAMP = '_csrf';

    public function traiter(Request $requete, callable $suivant): Response
    {
        self::verifier($requete);

        return $suivant($requete);
    }

    /** @throws HttpException 403 si le jeton manque ou ne correspond pas */
    public static function verifier(Request $requete): void
    {
        if (!$requete->estEcriture()) {
            return;
        }
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);
        $soumis = $requete->post(self::CHAMP) ?? $requete->entete('x-csrf-token');
        if (!$contexte instanceof ContexteSession || !\is_string($soumis) || !hash_equals($contexte->jetonCsrf(), $soumis)) {
            throw new HttpException(403, 'Jeton anti-CSRF absent ou invalide.');
        }
    }
}
