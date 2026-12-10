<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Infrastructure\Persistence\SessionDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Authentification;
use Blobora\Core\Service\GestionComptes;
use Blobora\Core\Service\Invitations;
use Blobora\Core\Service\OperationRefusee;

/** Administration des comptes (permission core.utilisateur.gerer, vérifiée par le noyau). */
final class UtilisateursController extends ControleurAbstrait
{
    private const CHAMPS_FICHE = ['identifiant', 'nom_affiche', 'email', 'role', 'mode', 'version'];

    public function __construct(
        private readonly Vues $vues,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly SessionDepot $sessions,
        private readonly GestionComptes $comptes,
        private readonly JournalLecteur $journal,
        private readonly Invitations $invitations,
    ) {
    }

    public function liste(Request $requete): Response
    {
        return $this->vues->reponse('admin/utilisateurs/liste.html.twig', [
            'comptes' => $this->utilisateurs->tous(),
            'invitations' => $this->invitations->toutesEnAttente(),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        // Invitation proposée par défaut quand elle est possible (mot-de-passe-oublie.md §5).
        $mode = $this->invitations->disponible() ? GestionComptes::MODE_INVITATION : GestionComptes::MODE_PROVISOIRE;

        return $this->formulaireCreation($requete, ['role' => Role::Contributeur->value, 'mode' => $mode], []);
    }

    public function creer(Request $requete): Response
    {
        $saisie = $requete->toutPost();
        [$id, $erreurs] = $this->comptes->creer($saisie, $this->utilisateur($requete));
        if (null === $id) {
            return $this->formulaireCreation($requete, array_intersect_key($saisie, array_flip(self::CHAMPS_FICHE)), $erreurs, 422);
        }

        $message = GestionComptes::MODE_INVITATION === ($saisie['mode'] ?? null) ? 'core.invitations.messages.cree' : 'core.utilisateurs.messages.cree';

        return $this->rediriger($requete, '/admin/utilisateurs/'.$id, $message);
    }

    /** **Renvoyer l'invitation** : nouveau lien de 7 jours, l'ancien est annulé (CORE-44). */
    public function invitation(Request $requete, string $id): Response
    {
        return $this->action($requete, $id, fn (Utilisateur $c, Utilisateur $a) => $this->invitations->renvoyer($c, $a), 'core.invitations.messages.renvoyee');
    }

    public function fiche(Request $requete, string $id): Response
    {
        $cible = $this->cible($id);

        return $this->afficherFiche($requete, $cible, '1' === $requete->query('edition') && !$cible->estAnonymise());
    }

    public function modifier(Request $requete, string $id): Response
    {
        $cible = $this->cible($id);
        try {
            $erreurs = $this->comptes->modifier($cible, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            $statut = 'core.utilisateurs.erreurs.conflit' === $e->cleMessage ? 409 : 422;

            return $this->afficherFiche($requete, $this->cible($id), true, ['general' => $e->cleMessage], $statut, $requete->toutPost());
        }
        if ([] !== $erreurs) {
            return $this->afficherFiche($requete, $cible, true, $erreurs, 422, $requete->toutPost());
        }

        return $this->rediriger($requete, '/admin/utilisateurs/'.$cible->id, 'core.utilisateurs.messages.modifie');
    }

    public function desactiver(Request $requete, string $id): Response
    {
        return $this->action($requete, $id, fn (Utilisateur $c, Utilisateur $a) => $this->comptes->desactiver($c, $a), 'core.utilisateurs.messages.desactive');
    }

    public function reactiver(Request $requete, string $id): Response
    {
        return $this->action($requete, $id, fn (Utilisateur $c, Utilisateur $a) => $this->comptes->reactiver($c, $a), 'core.utilisateurs.messages.reactive');
    }

    public function sessions(Request $requete, string $id): Response
    {
        $auteur = $this->utilisateur($requete);
        $cible = $this->cible($id);
        $sauf = $cible->id === $auteur->id ? $this->contexte($requete)->session()?->id : null;
        $nombre = $this->comptes->fermerSessions($cible, $auteur, $sauf);

        return $this->rediriger($requete, '/admin/utilisateurs/'.$cible->id, 'core.utilisateurs.messages.sessions_fermees', 'succes', ['nombre' => $nombre]);
    }

    public function anonymiser(Request $requete, string $id): Response
    {
        if ('ANONYMISER' !== $requete->post('confirmation')) {
            return $this->rediriger($requete, '/admin/utilisateurs/'.$id, 'core.utilisateurs.erreurs.confirmation_anonymisation', 'erreur');
        }

        return $this->action($requete, $id, fn (Utilisateur $c, Utilisateur $a) => $this->comptes->anonymiser($c, $a), 'core.utilisateurs.messages.anonymise');
    }

    public function motDePasse(Request $requete, string $id): Response
    {
        $cible = $this->cible($id);
        try {
            $erreurs = $this->comptes->motDePasseProvisoire($cible, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/utilisateurs/'.$cible->id, $e->cleMessage, 'erreur');
        }
        if ([] !== $erreurs) {
            return $this->afficherFiche($requete, $cible, false, $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/utilisateurs/'.$cible->id, 'core.utilisateurs.messages.mot_de_passe_provisoire');
    }

    /** @param \Closure(Utilisateur, Utilisateur): void $operation */
    private function action(Request $requete, string $id, \Closure $operation, string $message): Response
    {
        $cible = $this->cible($id);
        try {
            $operation($cible, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/utilisateurs/'.$cible->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/admin/utilisateurs/'.$cible->id, $message);
    }

    private function cible(string $id): Utilisateur
    {
        return $this->utilisateurs->parId((int) $id) ?? throw HttpException::introuvable();
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $saisie
     */
    private function afficherFiche(Request $requete, Utilisateur $cible, bool $edition, array $erreurs = [], int $statut = 200, array $saisie = []): Response
    {
        $valeurs = [
            'nom_affiche' => $cible->nomAffiche,
            'email' => $cible->email ?? '',
            'role' => $cible->role->value,
            'version' => (string) $cible->version,
        ];
        if ([] !== $saisie) {
            $valeurs = array_intersect_key($saisie, $valeurs) + $valeurs;
            if ('core.utilisateurs.erreurs.conflit' === ($erreurs['general'] ?? null)) {
                $valeurs['version'] = (string) $cible->version;
            }
        }

        return $this->vues->reponse('admin/utilisateurs/fiche.html.twig', [
            'compte' => $cible,
            'edition' => $edition,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'roles' => Role::cases(),
            'sessions_ouvertes' => $this->sessions->nombreOuvertes($cible->id),
            'historique' => $this->journal->historique(GestionComptes::TYPE, $cible->id, 30),
            'est_soi' => $cible->id === $this->utilisateur($requete)->id,
            'minimum' => Authentification::MOT_DE_PASSE_MINIMUM,
            'invitation' => $this->invitations->enAttente($cible->id),
            'invitation_disponible' => $this->invitations->disponible(),
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaireCreation(Request $requete, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('admin/utilisateurs/nouveau.html.twig', [
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'roles' => Role::cases(),
            'minimum' => Authentification::MOT_DE_PASSE_MINIMUM,
            'invitation_disponible' => $this->invitations->disponible(),
        ], $requete, $statut);
    }
}
