<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\SessionDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Authentification;
use PortailAsso\Core\Service\GestionComptes;
use PortailAsso\Core\Service\OperationRefusee;

/** Administration des comptes (permission core.utilisateur.gerer, vérifiée par le noyau). */
final class UtilisateursController extends ControleurAbstrait
{
    private const CHAMPS_FICHE = ['identifiant', 'nom_affiche', 'email', 'role', 'version'];

    public function __construct(
        private readonly Vues $vues,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly SessionDepot $sessions,
        private readonly GestionComptes $comptes,
        private readonly JournalLecteur $journal,
    ) {
    }

    public function liste(Request $requete): Response
    {
        return $this->vues->reponse('admin/utilisateurs/liste.html.twig', [
            'comptes' => $this->utilisateurs->tous(),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaireCreation($requete, ['role' => Role::Benevole->value], []);
    }

    public function creer(Request $requete): Response
    {
        $saisie = $requete->toutPost();
        [$id, $erreurs] = $this->comptes->creer($saisie, $this->utilisateur($requete));
        if (null === $id) {
            return $this->formulaireCreation($requete, array_intersect_key($saisie, array_flip(self::CHAMPS_FICHE)), $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/utilisateurs/'.$id, 'core.utilisateurs.messages.cree');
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
        ], $requete, $statut);
    }
}
