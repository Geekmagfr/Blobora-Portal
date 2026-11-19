<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

/**
 * Pose les en-têtes de sécurité sur toute réponse (SECURITY.md §4).
 * Un nonce CSP est généré par requête et exposé aux vues via l'attribut "csp_nonce".
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly bool $https = false)
    {
    }

    public function traiter(Request $requete, callable $suivant): Response
    {
        $nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $reponse = $suivant($requete->avecAttribut('csp_nonce', $nonce));

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-".$nonce."'",
            "style-src 'self' 'nonce-".$nonce."'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);

        $reponse->avecEntete('Content-Security-Policy', $csp)
            ->avecEntete('X-Content-Type-Options', 'nosniff')
            ->avecEntete('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->avecEntete('Permissions-Policy', 'camera=(self), geolocation=(), microphone=()')
            ->avecEntete('Cross-Origin-Opener-Policy', 'same-origin');

        if (!$reponse->aEntete('X-Frame-Options')) {
            $reponse->avecEntete('X-Frame-Options', 'DENY');
        }
        if ($this->https || $requete->estSecurisee()) {
            $reponse->avecEntete('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $reponse;
    }
}
