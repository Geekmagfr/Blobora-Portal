<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Authentification;

final class ConnexionController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Authentification $authentification,
    ) {
    }

    public function formulaire(Request $requete): Response
    {
        if ($this->contexte($requete)->estConnecte()) {
            return Response::redirection('/', 303);
        }

        return $this->vues->reponse('connexion/formulaire.html.twig', [
            'retour' => self::retourSur($requete->query('retour')),
            'deconnecte' => '1' === $requete->query('deconnecte'),
            'identifiant' => '',
            'erreur' => null,
        ], $requete);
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
            return $this->vues->reponse('connexion/formulaire.html.twig', [
                'retour' => $retour,
                'deconnecte' => false,
                'identifiant' => $identifiant,
                'erreur' => $resultat->erreur,
            ], $requete, 422);
        }

        $contexte = $this->contexte($requete);
        $contexte->ouvrir($resultat->utilisateur, $resultat->session, $resultat->jeton);
        if ($resultat->utilisateur->doitChangerMotDePasse) {
            return $this->rediriger($requete, '/mot-de-passe', 'core.mot_de_passe.provisoire', 'info');
        }

        return Response::redirection($retour, 303);
    }

    public function deconnecter(Request $requete): Response
    {
        $contexte = $this->contexte($requete);
        $session = $contexte->session();
        if (null !== $session) {
            $this->authentification->deconnecter($session->id);
        }
        $contexte->fermer();

        return Response::redirection('/connexion?deconnecte=1', 303);
    }
}
