<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Identite\ReglesApplication;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Identite\ApplicationDepot;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Http\SecurityHeadersMiddleware;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Authentification;
use Blobora\Core\Service\ConsultationPublique;
use Blobora\Core\Service\Publications;
use Blobora\Core\Service\ReinitialisationMotDePasse;
use Blobora\Core\Taches\Planificateur;
use Psr\Log\LoggerInterface;

final class ConnexionController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Authentification $authentification,
        private readonly Planificateur $planificateur,
        private readonly LoggerInterface $logger,
        private readonly ConsultationPublique $consultation,
        private readonly Publications $publications,
        private readonly RouteCollection $routes,
        private readonly ApplicationDepot $applications,
        private readonly ReinitialisationMotDePasse $reinitialisation,
    ) {
    }

    /**
     * Connexion demandée par une application connectée (retour vers /oidc/autoriser) :
     * le navigateur suivra, après l'envoi du formulaire, la redirection vers
     * l'application ; son origine doit donc figurer dans « form-action » (CSP).
     */
    private function avecOrigineApplication(Response $reponse, string $retour): Response
    {
        if (!str_starts_with($retour, '/oidc/autoriser?')) {
            return $reponse;
        }
        parse_str((string) parse_url($retour, PHP_URL_QUERY), $parametres);
        $application = \is_string($parametres['client_id'] ?? null) ? $this->applications->parClientId($parametres['client_id']) : null;
        $adresse = $parametres['redirect_uri'] ?? null;
        if (null === $application || !$application->active || !\is_string($adresse) || !\in_array($adresse, $application->adressesRetour, true)) {
            return $reponse;
        }
        $origine = ReglesApplication::origineDe($adresse);

        return null === $origine ? $reponse : $reponse->avecEntete(SecurityHeadersMiddleware::FORM_ACTION, $origine);
    }

    /**
     * Liens vers les pages publiques, si la consultation publique est active.
     *
     * @return list<array{libelle: string, url: string}>
     */
    private function catalogues(): array
    {
        if (!$this->consultation->actif()) {
            return [];
        }
        $liens = [];
        foreach ($this->publications->toutes() as $p) {
            if ($this->routes->aNom($p->routeListe())) {
                $liens[] = ['libelle' => $p->libelle(), 'url' => $this->routes->url($p->routeListe())];
            }
        }

        return $liens;
    }

    public function formulaire(Request $requete): Response
    {
        if ($this->contexte($requete)->estConnecte()) {
            return Response::redirection('/', 303);
        }

        $retour = self::retourSur($requete->query('retour'));

        return $this->avecOrigineApplication($this->vues->reponse('connexion/formulaire.html.twig', [
            'catalogues' => $this->catalogues(),
            'oubli_disponible' => $this->reinitialisation->disponible(),
            'retour' => $retour,
            'deconnecte' => '1' === $requete->query('deconnecte'),
            'identifiant' => '',
            'erreur' => null,
        ], $requete), $retour);
    }

    public function connecter(Request $requete): Response
    {
        $identifiant = \is_string($requete->post('identifiant')) ? mb_substr(trim($requete->post('identifiant')), 0, 50) : '';
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        $retour = self::retourSur($requete->post('retour'));
        // Adresse de la connexion TCP : X-Forwarded-For, falsifiable, n'est jamais utilisé ici.
        $ip = (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0');

        $resultat = $this->authentification->connecter($identifiant, $motDePasse, $ip, \is_string($requete->entete('user-agent')) ? $requete->entete('user-agent') : null);
        if (!$resultat->estReussie() || null === $resultat->utilisateur || null === $resultat->session || null === $resultat->jeton) {
            return $this->avecOrigineApplication($this->vues->reponse('connexion/formulaire.html.twig', [
                'catalogues' => $this->catalogues(),
                'oubli_disponible' => $this->reinitialisation->disponible(),
                'retour' => $retour,
                'deconnecte' => false,
                'identifiant' => $identifiant,
                'erreur' => $resultat->erreur,
            ], $requete, 422), $retour);
        }

        $contexte = $this->contexte($requete);
        $contexte->ouvrir($resultat->utilisateur, $resultat->session, $resultat->jeton);
        if ($resultat->utilisateur->role->inclut(Role::Gestionnaire)) {
            $this->tachesEnRetard();
        }
        if ($resultat->utilisateur->doitChangerMotDePasse) {
            return $this->rediriger($requete, '/mot-de-passe', 'core.mot_de_passe.provisoire', 'info');
        }

        return Response::redirection($retour, 303);
    }

    /**
     * Secours sans cron (SPECIFICATION.md §22.3) : si aucune tâche n'a tourné
     * depuis 24 h, la connexion d'un gestionnaire les déclenche. Ne bloque
     * jamais la connexion en cas d'erreur.
     */
    private function tachesEnRetard(): void
    {
        try {
            if ($this->planificateur->enRetard()) {
                $this->planificateur->executer('connexion');
            }
        } catch (\Throwable $e) {
            $this->logger->error('Tâches au moment de la connexion : {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }

    public function deconnecter(Request $requete): Response
    {
        $contexte = $this->contexte($requete);
        $session = $contexte->session();
        if (null !== $session) {
            $this->authentification->deconnecter($session->id, $contexte->utilisateur());
        }
        $contexte->fermer();

        return Response::redirection('/connexion?deconnecte=1', 303);
    }
}
