<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Middleware;

use PortailAsso\Core\Http\ContexteSession;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\MiddlewareInterface;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Service\ConsultationPublique;

/**
 * Pages `/public/*` et API `/api/v1/public/*` (SPECIFICATION.md §18, SECURITY.md §5, ADR 0020).
 *
 * - Consultation désactivée : connexion exigée (redirection, ou 401 pour l'API) ;
 *   un compte connecté voit alors un aperçu (`public_apercu`).
 * - Visiteur anonyme, consultation active : `Cache-Control: public, max-age=300`,
 *   `ETag` et réponse 304. Le jeton anti-CSRF anonyme n'est pas posé sur ces
 *   réponses (SessionMiddleware), pour qu'un cache partagé ne garde aucun cookie.
 * - Compte connecté : `private, no-store` (ses cookies de session ne doivent pas être mis en cache).
 * - API : `Access-Control-Allow-Origin` pour les seules origines configurées, `Vary: Origin`.
 * - `X-Robots-Tag: noindex` sur l'API, et sur les pages si l'indexation n'est pas autorisée.
 */
final class ConsultationPubliqueMiddleware implements MiddlewareInterface
{
    public const ATTRIBUT_APERCU = 'public_apercu';

    public const MAX_AGE = 300;

    public function __construct(private readonly ConsultationPublique $consultation)
    {
    }

    public function traiter(Request $requete, callable $suivant): Response
    {
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);
        $connecte = $contexte instanceof ContexteSession && $contexte->estConnecte();
        $actif = $this->consultation->actif();
        $api = str_starts_with($requete->chemin(), '/api/');

        if (!$actif && !$connecte) {
            if ($api) {
                throw HttpException::nonAuthentifie();
            }

            return Response::redirection('/connexion?retour='.rawurlencode($requete->chemin()))->avecEntete('Cache-Control', 'no-store');
        }

        $reponse = $suivant($requete->avecAttribut(self::ATTRIBUT_APERCU, !$actif));

        if ($api) {
            $reponse->avecEntete('Vary', 'Origin');
            $origine = (string) $requete->entete('origin', '');
            if ($this->consultation->origineAutorisee($origine)) {
                $reponse->avecEntete('Access-Control-Allow-Origin', strtolower(rtrim($origine, '/')))
                    ->avecEntete('Access-Control-Expose-Headers', 'X-Total-Count, Link, ETag');
            }
        }
        if ($api || !$actif || !$this->consultation->indexation()) {
            $reponse->avecEntete('X-Robots-Tag', 'noindex, nofollow');
        }
        if (200 !== $reponse->statut()) {
            return $reponse->aEntete('Cache-Control') ? $reponse : $reponse->avecEntete('Cache-Control', 'no-store');
        }
        if ($connecte) {
            return $reponse->avecEntete('Cache-Control', 'private, no-store');
        }

        $etag = $reponse->entete('ETag') ?? '"'.substr(hash('sha256', $reponse->corps()), 0, 32).'"';
        $reponse->avecEntete('ETag', $etag)->avecEntete('Cache-Control', 'public, max-age='.self::MAX_AGE);
        if (\in_array($etag, array_map('trim', explode(',', (string) $requete->entete('if-none-match', ''))), true)) {
            return $reponse->avecStatut(304)->avecCorps('')->sansEntete('Content-Length');
        }

        return $reponse;
    }
}
