<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Middleware;

use PortailAsso\Core\Domain\Securite\DureeSession;
use PortailAsso\Core\Http\ContexteSession;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\SessionDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\MiddlewareInterface;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use Psr\Log\LoggerInterface;

/**
 * Charge la session (cookie « pa_session ») et l'utilisateur à chaque requête,
 * applique la durée d'inactivité, pose ou efface les cookies, enregistre les
 * messages flash. Sans session, un jeton anti-CSRF est porté par le cookie
 * « pa_csrf » (double soumission) pour les formulaires publics (connexion).
 *
 * L'utilisateur est relu en base à chaque requête : un changement de rôle ou
 * une désactivation prend effet immédiatement.
 */
final class SessionMiddleware implements MiddlewareInterface
{
    public const COOKIE_SESSION = 'pa_session';

    public const COOKIE_CSRF = 'pa_csrf';

    /** On ne réécrit la date d'activité (et le cookie) qu'au plus toutes les 5 minutes. */
    private const RAFRAICHISSEMENT = 300;

    public function __construct(
        private readonly SessionDepot $sessions,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly ParametreDepot $parametres,
        private readonly LoggerInterface $logger,
        private readonly bool $https = false,
    ) {
    }

    public function traiter(Request $requete, callable $suivant): Response
    {
        $securise = $this->https || $requete->estSecurisee();
        $duree = $this->duree();
        [$contexte, $rafraichir] = $this->charger($requete, $duree);

        $jetonAnonyme = (string) $requete->cookie(self::COOKIE_CSRF, '');
        $nouveauJetonAnonyme = !$contexte->estConnecte() && $contexte->jetonCsrf() !== $jetonAnonyme;

        $reponse = $suivant($requete->avecAttribut(ContexteSession::ATTRIBUT, $contexte));

        $session = $contexte->session();
        if (null !== ($jeton = $contexte->jetonANouveauCookie())) {
            $reponse->avecCookie(self::COOKIE_SESSION, $jeton, ['expire' => time() + $duree->vieCookie(), 'secure' => $securise]);
        } elseif ($contexte->aDeconnecter()) {
            $reponse->avecCookie(self::COOKIE_SESSION, '', ['expire' => time() - 3600, 'secure' => $securise]);
        } elseif (null !== $session && $rafraichir) {
            $this->sessions->toucher($session->id);
            $reponse->avecCookie(self::COOKIE_SESSION, (string) $requete->cookie(self::COOKIE_SESSION), ['expire' => time() + $duree->vieCookie(), 'secure' => $securise]);
        }
        if (null !== $session && null !== ($messages = $contexte->messagesAConserver())) {
            $donnees = $session->donnees;
            $donnees['messages'] = $messages;
            if ([] === $messages) {
                unset($donnees['messages']);
            }
            $this->sessions->enregistrerDonnees($session->id, $donnees);
        }
        // Réponse publique mise en cache (consultation publique) : aucun cookie, sinon un cache
        // partagé le servirait à tous les visiteurs (ADR 0020).
        $miseEnCachePublique = str_starts_with((string) $reponse->entete('Cache-Control'), 'public');
        if ($nouveauJetonAnonyme && !$contexte->estConnecte() && !$miseEnCachePublique) {
            $reponse->avecCookie(self::COOKIE_CSRF, $contexte->jetonCsrf(), ['secure' => $securise, 'sameSite' => 'Strict']);
        }

        return $reponse;
    }

    /** @return array{0: ContexteSession, 1: bool} contexte, faut-il rafraîchir l'activité */
    private function charger(Request $requete, DureeSession $duree): array
    {
        $anonyme = new ContexteSession(null, null, self::jetonAnonyme($requete));
        $jeton = (string) $requete->cookie(self::COOKIE_SESSION, '');
        if ('' === $jeton) {
            return [$anonyme, false];
        }
        try {
            $session = $this->sessions->parJeton($jeton);
            if (null === $session) {
                return [$anonyme, false];
            }
            $inactivite = time() - $session->derniereActivite->getTimestamp();
            if (null !== $duree->secondes() && $inactivite > $duree->secondes()) {
                $this->sessions->revoquer($session->id);

                return [$anonyme, false];
            }
            $utilisateur = $this->utilisateurs->parId($session->utilisateurId);
            if (null === $utilisateur || !$utilisateur->actif || $utilisateur->estAnonymise()) {
                $this->sessions->revoquer($session->id);

                return [$anonyme, false];
            }

            return [new ContexteSession($utilisateur, $session, $session->jetonCsrf), $inactivite > self::RAFRAICHISSEMENT];
        } catch (\PDOException $e) {
            // Tables absentes pendant une mise à jour : la requête continue en anonyme.
            $this->logger->warning('Session illisible : {message}', ['message' => $e->getMessage()]);

            return [$anonyme, false];
        }
    }

    private function duree(): DureeSession
    {
        try {
            $valeur = $this->parametres->lire('session.duree', DureeSession::Illimitee->value);
        } catch (\PDOException) {
            $valeur = null;
        }

        return DureeSession::tryFrom(\is_string($valeur) ? $valeur : '') ?? DureeSession::Illimitee;
    }

    private static function jetonAnonyme(Request $requete): string
    {
        $cookie = (string) $requete->cookie(self::COOKIE_CSRF, '');

        return 1 === preg_match('/^[a-f0-9]{64}$/', $cookie) ? $cookie : bin2hex(random_bytes(32));
    }
}
