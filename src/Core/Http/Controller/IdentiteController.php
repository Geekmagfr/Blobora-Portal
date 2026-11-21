<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use PortailAsso\Core\Domain\Identite\Application;
use PortailAsso\Core\Domain\Identite\ReglesApplication;
use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Infrastructure\Identite\ApplicationDepot;
use PortailAsso\Core\Infrastructure\Identite\Oauth\DepotJetons;
use PortailAsso\Core\Infrastructure\Identite\Oauth\DepotPortees;
use PortailAsso\Core\Infrastructure\Identite\Oauth\UtilisateurOidc;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Identite\ClesSignature;
use PortailAsso\Core\Service\Identite\ContexteOidc;
use PortailAsso\Core\Service\Identite\Emetteur;
use PortailAsso\Core\Service\Identite\JetonIdentite;
use PortailAsso\Core\Service\Identite\PasserellePsr7;
use PortailAsso\Core\Service\Identite\ServeurIdentite;
use PortailAsso\Core\Service\Identite\SujetOpaque;

/**
 * Fournisseur d'identité OpenID Connect (SPECIFICATION.md §17.1, ADR 0023).
 *
 * - /.well-known/openid-configuration et /oidc/cles : publics ;
 * - /oidc/autoriser : connexion au portail si besoin, rôle de l'application
 *   vérifié, PKCE S256 exigé, puis code délivré par league/oauth2-server ;
 * - /oidc/jeton : appelé de serveur à serveur, authentifié par le secret de
 *   l'application (pas de session, pas de jeton anti-CSRF) ;
 * - /oidc/utilisateur : informations du compte, sur présentation d'un jeton d'accès.
 *
 * Une demande dont l'application ou l'adresse de retour est inconnue n'est
 * jamais redirigée : une page d'erreur s'affiche dans le portail.
 */
final class IdentiteController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Emetteur $emetteur,
        private readonly ServeurIdentite $serveur,
        private readonly PasserellePsr7 $passerelle,
        private readonly ContexteOidc $contexteOidc,
        private readonly ApplicationDepot $applications,
        private readonly ClesSignature $cles,
        private readonly DepotJetons $jetons,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly SujetOpaque $sujets,
        private readonly Policy $policy,
        private readonly JetonIdentite $jetonsIdentite,
    ) {
    }

    public function decouverte(Request $requete): Response
    {
        if (!$this->emetteur->disponible($requete)) {
            return $this->indisponible($requete);
        }
        $base = $this->emetteur->adresse($requete);

        return Response::json([
            'issuer' => $base,
            'authorization_endpoint' => $base.'/oidc/autoriser',
            'token_endpoint' => $base.'/oidc/jeton',
            'userinfo_endpoint' => $base.'/oidc/utilisateur',
            'jwks_uri' => $base.'/oidc/cles',
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code'],
            'subject_types_supported' => ['pairwise'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'scopes_supported' => DepotPortees::PORTEES,
            'claims_supported' => ['iss', 'sub', 'aud', 'exp', 'iat', 'auth_time', 'nonce', 'name', 'email', 'email_verified', 'groups'],
            'backchannel_logout_supported' => true,
            'backchannel_logout_session_supported' => false,
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256'],
            'request_parameter_supported' => false,
            'request_uri_parameter_supported' => false,
        ])->avecEntete('Cache-Control', 'public, max-age=3600');
    }

    public function cles(Request $requete): Response
    {
        if (!$this->emetteur->disponible($requete)) {
            return $this->indisponible($requete);
        }

        return Response::json(['keys' => $this->cles->jwks()])->avecEntete('Cache-Control', 'public, max-age=3600');
    }

    public function autoriser(Request $requete): Response
    {
        if (!$this->emetteur->disponible($requete)) {
            return $this->indisponible($requete);
        }
        $application = $this->applications->parClientId(self::chaine($requete->query('client_id')));
        $retour = self::chaine($requete->query('redirect_uri'));
        if (null === $application || !$application->active || !\in_array($retour, $application->adressesRetour, true)) {
            $connecte = $this->contexte($requete)->utilisateur();

            return $this->vues->reponse('identite/erreur.html.twig', [
                'message' => 'core.identite.erreurs.demande_inconnue',
                'anonyme' => null === $connecte,
                // Diagnostic réservé aux administrateurs des applications : rien n'est révélé aux autres.
                'diagnostic' => $this->policy->autorise($connecte, PermissionsNoyau::APPLICATIONS_GERER)
                    ? $this->diagnostic(self::chaine($requete->query('client_id')), $retour, $application)
                    : null,
            ], $requete, 400)->avecEntete('Cache-Control', 'no-store');
        }

        // Paramètres refusés avant même league : PKCE S256 obligatoire, portée openid, réponse « code ».
        $etat = self::chaine($requete->query('state'));
        $nonce = self::chaine($requete->query('nonce'));
        $portees = explode(' ', self::chaine($requete->query('scope')));
        if ('code' !== $requete->query('response_type') || !\in_array('openid', $portees, true)) {
            return self::erreurVers($retour, 'invalid_request', 'response_type=code et la portée openid sont requis.', $etat);
        }
        if ('' === self::chaine($requete->query('code_challenge')) || 'S256' !== $requete->query('code_challenge_method')) {
            return self::erreurVers($retour, 'invalid_request', 'PKCE (code_challenge_method=S256) est obligatoire.', $etat);
        }
        if (\strlen($nonce) > 255 || \strlen($etat) > 500) {
            return self::erreurVers($retour, 'invalid_request', 'nonce ou state trop long.', $etat);
        }

        $utilisateur = $this->contexte($requete)->utilisateur();
        if (null === $utilisateur) {
            if ('none' === $requete->query('prompt')) {
                return self::erreurVers($retour, 'login_required', 'Connexion au portail requise.', $etat);
            }
            $ici = $requete->chemin().'?'.http_build_query($requete->toutQuery());

            return Response::redirection('/connexion?retour='.rawurlencode($ici))->avecEntete('Cache-Control', 'no-store');
        }
        if ($utilisateur->doitChangerMotDePasse) {
            return Response::redirection('/mot-de-passe')->avecEntete('Cache-Control', 'no-store');
        }
        if (!$application->autorise($utilisateur->role)) {
            return $this->vues->reponse('identite/erreur.html.twig', [
                'message' => 'core.identite.erreurs.role',
                'application' => $application->nom,
            ], $requete, 403)->avecEntete('Cache-Control', 'no-store');
        }

        $this->contexteOidc->nonce = '' !== $nonce ? $nonce : null;
        $serveur = $this->serveur->autorisation($this->emetteur->adresse($requete));
        try {
            $demande = $serveur->validateAuthorizationRequest($this->passerelle->versPsr($requete, $this->emetteur->adresse($requete)));
            $demande->setUser(new UtilisateurOidc($utilisateur->id));
            // Pas d'écran de consentement : les applications sont déclarées par l'administrateur.
            $demande->setAuthorizationApproved(true);
            $reponse = $serveur->completeAuthorizationRequest($demande, $this->passerelle->reponse());
        } catch (OAuthServerException $e) {
            $reponse = $e->generateHttpResponse($this->passerelle->reponse());
        }

        return $this->passerelle->depuisPsr($reponse)->avecEntete('Cache-Control', 'no-store');
    }

    public function jeton(Request $requete): Response
    {
        if (!$this->emetteur->disponible($requete)) {
            return $this->indisponible($requete);
        }
        $serveur = $this->serveur->autorisation($this->emetteur->adresse($requete));
        try {
            $reponse = $serveur->respondToAccessTokenRequest($this->passerelle->versPsr($requete, $this->emetteur->adresse($requete)), $this->passerelle->reponse());
        } catch (OAuthServerException $e) {
            $reponse = $e->generateHttpResponse($this->passerelle->reponse());
        }

        return $this->passerelle->depuisPsr($reponse)->avecEntete('Cache-Control', 'no-store');
    }

    public function infos(Request $requete): Response
    {
        if (!$this->emetteur->disponible($requete)) {
            return $this->indisponible($requete);
        }
        try {
            $validee = $this->serveur->ressources()->validateAuthenticatedRequest($this->passerelle->versPsr($requete, $this->emetteur->adresse($requete)));
        } catch (OAuthServerException $e) {
            return $this->passerelle->depuisPsr($e->generateHttpResponse($this->passerelle->reponse()))->avecEntete('Cache-Control', 'no-store');
        }
        $proprietaire = $this->jetons->proprietaire((string) $validee->getAttribute('oauth_access_token_id'));
        $application = null !== $proprietaire ? $this->applications->parId($proprietaire['application_id']) : null;
        $compte = null !== $proprietaire ? $this->utilisateurs->parId($proprietaire['utilisateur_id']) : null;
        // Compte désactivé, anonymisé, rôle retiré ou application suspendue depuis l'émission du jeton : refus.
        if (null === $application || null === $compte || !self::accesValide($application, $compte)) {
            return Response::json(['error' => 'invalid_token'], 401)
                ->avecEntete('WWW-Authenticate', 'Bearer error="invalid_token"')
                ->avecEntete('Cache-Control', 'no-store');
        }
        $portees = $validee->getAttribute('oauth_scopes');
        $portees = \is_array($portees) ? array_values(array_map(static fn (mixed $p): string => $p instanceof ScopeEntityInterface ? $p->getIdentifier() : (string) $p, $portees)) : [];

        return Response::json(['sub' => $this->sujets->pour($application->clientId, $compte->id)] + $this->jetonsIdentite->revendications($compte, $portees))
            ->avecEntete('Cache-Control', 'no-store');
    }

    private static function accesValide(Application $application, \PortailAsso\Core\Domain\Securite\Utilisateur $compte): bool
    {
        return $application->active && $compte->actif && !$compte->estAnonymise() && $application->autorise($compte->role);
    }

    /**
     * Aide à l'administrateur : adresse de retour reçue, découpée, comparée aux
     * adresses autorisées. Volontairement sans bouton « ajouter » : un lien piégé
     * ferait sinon autoriser l'adresse d'un tiers d'un simple clic.
     *
     * @return array<string, mixed>
     */
    private function diagnostic(string $clientId, string $retour, ?Application $application): array
    {
        return [
            'client_id' => $clientId,
            'application' => $application,
            'adresse' => $retour,
            'parties' => '' !== $retour ? ReglesApplication::parties($retour) : null,
            'valide' => ReglesApplication::adresseValide($retour, $this->emetteur->httpAutorise()),
            'comparaisons' => null === $application ? [] : array_map(
                static fn (string $autorisee): array => ['adresse' => $autorisee, 'differences' => ReglesApplication::differences($retour, $autorisee)],
                $application->adressesRetour,
            ),
        ];
    }

    private function indisponible(Request $requete): Response
    {
        return $this->vues->reponse('identite/erreur.html.twig', ['message' => 'core.identite.erreurs.https'], $requete, 503)->avecEntete('Cache-Control', 'no-store');
    }

    private static function erreurVers(string $retour, string $code, string $description, string $etat): Response
    {
        $parametres = ['error' => $code, 'error_description' => $description] + ('' !== $etat ? ['state' => $etat] : []);

        return Response::redirection($retour.(str_contains($retour, '?') ? '&' : '?').http_build_query($parametres))->avecEntete('Cache-Control', 'no-store');
    }

    private static function chaine(mixed $valeur): string
    {
        return \is_string($valeur) ? $valeur : '';
    }
}
