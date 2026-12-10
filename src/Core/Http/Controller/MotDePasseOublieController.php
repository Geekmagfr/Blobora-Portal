<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Securite\NatureJeton;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Authentification;
use Blobora\Core\Service\ReinitialisationMotDePasse;

/**
 * Pages publiques « Mot de passe oublié » (CORE-43, mot-de-passe-oublie.md §3) :
 * demande d'un lien, puis choix d'un nouveau mot de passe par le lien reçu.
 *
 * - Fonction indisponible (courriels désactivés, adresse du portail absente, production
 *   sans HTTPS) : 404.
 * - Demande : toujours la même réponse, que le compte existe ou non.
 * - Page du lien : `no-store`, `no-referrer` ; le paramètre `retour` n'est pas accepté,
 *   la redirection va toujours à l'accueil. Le lien d'une invitation (CORE-44) ouvre la
 *   même page, titrée « Choisir votre mot de passe ».
 */
final class MotDePasseOublieController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ReinitialisationMotDePasse $reinitialisation,
        private readonly Authentification $authentification,
    ) {
    }

    public function formulaire(Request $requete): Response
    {
        $this->exigerDisponible();
        if ($this->contexte($requete)->estConnecte()) {
            return Response::redirection('/', 303);
        }

        return $this->vues->reponse('connexion/mot_de_passe_oublie.html.twig', ['envoye' => false], $requete);
    }

    public function demander(Request $requete): Response
    {
        $this->exigerDisponible();
        $saisie = \is_string($requete->post('identifiant')) ? $requete->post('identifiant') : '';
        // Adresse de la connexion TCP : X-Forwarded-For, falsifiable, n'est jamais utilisé ici.
        $this->reinitialisation->demander($saisie, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'));

        return $this->vues->reponse('connexion/mot_de_passe_oublie.html.twig', ['envoye' => true], $requete);
    }

    public function lien(Request $requete, string $jeton): Response
    {
        $this->exigerDisponible();
        $lien = $this->reinitialisation->lienValable($jeton);
        if (null === $lien) {
            return $this->lienInvalide($requete);
        }

        return $this->pageDuLien($requete, $jeton, $lien[0]->identifiant, $lien[1], []);
    }

    public function enregistrer(Request $requete, string $jeton): Response
    {
        $this->exigerDisponible();
        $champ = static fn (string $cle): string => \is_string($requete->post($cle)) ? $requete->post($cle) : '';
        $agent = $requete->entete('user-agent');
        $resultat = $this->reinitialisation->reinitialiser($jeton, $champ('nouveau'), $champ('confirmation'), \is_string($agent) ? $agent : null);
        if ($resultat->lienInvalide) {
            return $this->lienInvalide($requete);
        }
        if (!$resultat->estReussie() || null === $resultat->utilisateur || null === $resultat->session || null === $resultat->jeton) {
            $lien = $this->reinitialisation->lienValable($jeton);

            return null === $lien ? $this->lienInvalide($requete) : $this->pageDuLien($requete, $jeton, $lien[0]->identifiant, $lien[1], $resultat->erreurs, 422);
        }

        $contexte = $this->contexte($requete);
        // Cet appareil était peut-être connecté à un autre compte : cette session-là est fermée.
        $precedente = $contexte->session();
        if (null !== $precedente && $precedente->utilisateurId !== $resultat->utilisateur->id) {
            $this->authentification->deconnecter($precedente->id, $contexte->utilisateur());
        }
        $contexte->ouvrir($resultat->utilisateur, $resultat->session, $resultat->jeton);

        return $this->rediriger($requete, '/', NatureJeton::Invitation === $resultat->nature ? 'core.invitations.acceptee' : 'core.mot_de_passe_oublie.reussi');
    }

    /** @param array<string, string> $erreurs */
    private function pageDuLien(Request $requete, string $jeton, string $identifiant, NatureJeton $nature, array $erreurs, int $statut = 200): Response
    {
        return self::sansFuite($this->vues->reponse('connexion/nouveau_mot_de_passe.html.twig', [
            'jeton' => $jeton,
            'identifiant' => $identifiant,
            'invitation' => NatureJeton::Invitation === $nature,
            'erreurs' => $erreurs,
            'minimum' => Authentification::MOT_DE_PASSE_MINIMUM,
        ], $requete, $statut));
    }

    private function lienInvalide(Request $requete): Response
    {
        return self::sansFuite($this->vues->reponse('connexion/lien_invalide.html.twig', [], $requete, 410));
    }

    /** Le jeton est dans l'adresse : jamais mis en cache, jamais transmis comme référent. */
    private static function sansFuite(Response $reponse): Response
    {
        return $reponse->avecEntete('Cache-Control', 'no-store')->avecEntete('Referrer-Policy', 'no-referrer');
    }

    private function exigerDisponible(): void
    {
        if (!$this->reinitialisation->disponible()) {
            throw HttpException::introuvable();
        }
    }
}
