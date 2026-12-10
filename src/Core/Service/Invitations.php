<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\JetonUnique;
use Blobora\Core\Domain\Securite\NatureJeton;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JetonReinitialisationDepot;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Psr\Log\LoggerInterface;

/**
 * Invitation des nouveaux comptes (CORE-44, mot-de-passe-oublie.md §5, ADR 0044).
 *
 * L'administrateur ne connaît jamais le premier mot de passe : le compte est créé avec
 * une empreinte que personne ne connaît, et la personne reçoit un lien valable 7 jours
 * pour choisir le sien. Le lien suit le même chemin que « Mot de passe oublié » ;
 * il n'est proposé que lorsque ce chemin est disponible (courriels actifs, adresse du
 * portail connue, HTTPS en production).
 *
 * « Invitation en attente » se déduit des jetons (aucune colonne dans `utilisateurs`).
 */
final class Invitations
{
    public function __construct(
        private readonly ReinitialisationMotDePasse $reinitialisation,
        private readonly JetonReinitialisationDepot $jetons,
        private readonly JournalWriter $journal,
        private readonly AlertesMotDePasse $alertes,
        private readonly Connexion $connexion,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function disponible(): bool
    {
        return $this->reinitialisation->disponible();
    }

    /**
     * Empreinte d'un mot de passe que personne ne connaît, pour un compte invité : une vraie
     * empreinte (et non une valeur invalide), pour que la connexion échoue avec le même coût
     * et sans révéler qu'un compte est en attente d'invitation.
     */
    public static function empreinteInutilisable(): string
    {
        return password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    }

    /**
     * Crée le lien et programme le courriel ; **à appeler dans la transaction** qui crée le
     * compte ou renvoie l'invitation. Le lien précédent est annulé.
     */
    public function programmer(Utilisateur $cible, Utilisateur $auteur): void
    {
        $jeton = JetonUnique::generer();
        $this->jetons->creer($cible->id, NatureJeton::Invitation, $jeton->empreinte(), null);
        $this->journal->ecrire($auteur, GestionComptes::TYPE, 'invitation_envoyee', ['entite_id' => $cible->id]);
        $this->alertes->programmerInvitation($cible, $this->reinitialisation->adresseDuLien($jeton));
    }

    /**
     * **Renvoyer l'invitation** : nouveau lien de 7 jours, l'ancien est annulé.
     *
     * @throws OperationRefusee fonction indisponible, compte inutilisable ou sans invitation en attente
     */
    public function renvoyer(Utilisateur $cible, Utilisateur $auteur): void
    {
        if (!$this->disponible()) {
            throw new OperationRefusee('core.invitations.erreurs.indisponible');
        }
        if (!$cible->actif || $cible->estAnonymise() || null === $cible->email || '' === $cible->email) {
            throw new OperationRefusee('core.invitations.erreurs.compte');
        }
        // Vérification et remplacement dans la même transaction, l'invitation en attente
        // verrouillée : si la personne accepte au même moment, l'une des deux opérations
        // attend l'autre ; une invitation déjà acceptée n'est jamais remplacée.
        $this->connexion->transaction(function () use ($cible, $auteur): void {
            if (!$this->jetons->verrouillerInvitationEnAttente($cible->id)) {
                throw new OperationRefusee('core.invitations.erreurs.aucune');
            }
            $this->programmer($cible, $auteur);
        });
        $this->logger->info('Invitation renvoyée au compte #{id} par {auteur}.', ['id' => $cible->id, 'auteur' => $auteur->identifiant]);
    }

    /** @return array{envoyee_le: \DateTimeImmutable, expiree: bool}|null invitation ni acceptée ni annulée */
    public function enAttente(int $utilisateurId): ?array
    {
        return $this->jetons->invitationsEnAttente($utilisateurId)[$utilisateurId] ?? null;
    }

    /** @return array<int, array{envoyee_le: \DateTimeImmutable, expiree: bool}> par compte */
    public function toutesEnAttente(): array
    {
        return $this->jetons->invitationsEnAttente();
    }
}
