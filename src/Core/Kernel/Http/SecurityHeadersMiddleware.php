<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Http;

/**
 * Pose les en-têtes de sécurité sur toute réponse (SECURITY.md §4).
 * Un nonce CSP est généré par requête et exposé aux vues via l'attribut "csp_nonce".
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /**
     * En-tête interne (jamais envoyé) : origine supplémentaire admise par
     * « form-action », pour un formulaire de connexion suivi d'une redirection
     * vers une application connectée (fournisseur d'identité).
     */
    public const FORM_ACTION = 'X-Portail-Form-Action';

    /**
     * En-tête interne (jamais envoyé) : origine d'une application connectée que
     * la page affiche dans un cadre (Talk dans le portail, ADR 0028). Ajoute
     * cette seule origine à « frame-src » et lui délègue caméra, micro, partage
     * d'écran et plein écran ; le portail lui-même reste non encadrable.
     */
    public const CADRE = 'X-Portail-Cadre';

    private const ORIGINE = '#^https?://[a-z0-9.-]+(:\d{1,5})?$#';

    /** @param bool $noindex hors production : rien n'est indexé par les moteurs de recherche (ADR 0043) */
    public function __construct(private readonly bool $https = false, private readonly bool $noindex = false)
    {
    }

    public function traiter(Request $requete, callable $suivant): Response
    {
        $nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $reponse = $suivant($requete->avecAttribut('csp_nonce', $nonce));
        $actionSupplementaire = $reponse->entete(self::FORM_ACTION);
        $reponse->sansEntete(self::FORM_ACTION);
        $formAction = "form-action 'self'".(null !== $actionSupplementaire && 1 === preg_match(self::ORIGINE, $actionSupplementaire) ? ' '.$actionSupplementaire : '');
        $cadre = $reponse->entete(self::CADRE);
        $reponse->sansEntete(self::CADRE);
        $cadre = null !== $cadre && 1 === preg_match(self::ORIGINE, $cadre) ? $cadre : null;

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-".$nonce."'",
            "style-src 'self' 'nonce-".$nonce."'",
            "img-src 'self' data: blob:",
            "media-src 'self' blob:",
            "font-src 'self'",
            "connect-src 'self'",
            "frame-src 'self'".(null !== $cadre ? ' '.$cadre : ''),
            "frame-ancestors 'none'",
            $formAction,
            "base-uri 'self'",
            "object-src 'none'",
        ]);

        $reponse->avecEntete('Content-Security-Policy', $csp)
            ->avecEntete('X-Content-Type-Options', 'nosniff')
            ->avecEntete('Permissions-Policy', null === $cadre ? 'camera=(self), geolocation=(), microphone=()'
                : sprintf('camera=(self "%1$s"), microphone=("%1$s"), display-capture=("%1$s"), fullscreen=(self "%1$s"), autoplay=(self "%1$s"), geolocation=()', $cadre))
            ->avecEntete('Cross-Origin-Opener-Policy', 'same-origin');

        if ($this->noindex) {
            $reponse->avecEntete('X-Robots-Tag', 'noindex, nofollow');
        }
        // Une page peut durcir sa politique (lien « Mot de passe oublié » : no-referrer, CORE-43).
        if (!$reponse->aEntete('Referrer-Policy')) {
            $reponse->avecEntete('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if (!$reponse->aEntete('X-Frame-Options')) {
            $reponse->avecEntete('X-Frame-Options', 'DENY');
        }
        if ($this->https || $requete->estSecurisee()) {
            $reponse->avecEntete('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $reponse;
    }
}
