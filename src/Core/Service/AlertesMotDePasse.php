<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\Traducteur;

/**
 * Courriels du « Mot de passe oublié » (CORE-43, mot-de-passe-oublie.md §3.3 et §4) :
 * le lien à usage unique, l'invitation d'un nouveau compte (CORE-44, §5), et l'alerte
 * envoyée à chaque changement de mot de passe.
 *
 * Programmés par la boîte d'envoi, **dans la transaction** du changement. L'alerte ne
 * contient ni lien (un courriel d'alerte avec un lien ressemble à de l'hameçonnage)
 * ni mot de passe ; rien n'est envoyé pour un compte de démonstration ou sans adresse.
 */
final class AlertesMotDePasse
{
    /** Origine du courriel qui porte le lien : son texte conservé est effacé après l'envoi. */
    public const ORIGINE_LIEN = 'core.mot_de_passe.lien';

    public const ORIGINE_ALERTE = 'core.mot_de_passe.alerte';

    /** Origine du courriel d'invitation (CORE-44) : son lien est aussi effacé après l'envoi. */
    public const ORIGINE_INVITATION = 'core.compte.invitation';

    /** Changement fait à l'aide du lien reçu par courriel. */
    public const PAR_LIEN = 'lien';

    /** Changement fait par la personne elle-même (`/mot-de-passe`). */
    public const PAR_LA_PERSONNE = 'personne';

    /** Mot de passe provisoire attribué par un administrateur. */
    public const PAR_PROVISOIRE = 'provisoire';

    public function __construct(
        private readonly Courriels $courriels,
        private readonly ParametreDepot $parametres,
        private readonly Traducteur $traducteur,
    ) {
    }

    /** Courriel qui porte le lien « Choisir un nouveau mot de passe ». */
    public function programmerLien(Utilisateur $utilisateur, string $adresseLien): bool
    {
        if (!self::peutEcrireA($utilisateur)) {
            return false;
        }
        $portail = $this->nomPortail();

        return $this->courriels->programmer(self::ORIGINE_LIEN, new Courriel(
            $utilisateur->email,
            $this->traducteur->t('core.mot_de_passe_oublie.courriel.sujet', ['portail' => $portail]),
            $this->traducteur->t('core.mot_de_passe_oublie.courriel.texte', [
                'nom' => $utilisateur->nomAffiche,
                'identifiant' => $utilisateur->identifiant,
                'portail' => $portail,
                'lien' => $adresseLien,
            ]),
        ), $utilisateur->estDemo);
    }

    /** Invitation « Votre compte sur … » : identifiant et lien valable 7 jours (CORE-44). */
    public function programmerInvitation(Utilisateur $utilisateur, string $adresseLien): bool
    {
        if (!self::peutEcrireA($utilisateur)) {
            return false;
        }
        $portail = $this->nomPortail();

        return $this->courriels->programmer(self::ORIGINE_INVITATION, new Courriel(
            $utilisateur->email,
            $this->traducteur->t('core.invitations.courriel.sujet', ['portail' => $portail]),
            $this->traducteur->t('core.invitations.courriel.texte', [
                'nom' => $utilisateur->nomAffiche,
                'identifiant' => $utilisateur->identifiant,
                'portail' => $portail,
                'lien' => $adresseLien,
            ]),
        ), $utilisateur->estDemo);
    }

    /**
     * Alerte « Votre mot de passe a été changé ».
     *
     * @param self::PAR_* $origine
     */
    public function programmerAlerte(Utilisateur $utilisateur, string $origine): bool
    {
        if (!self::peutEcrireA($utilisateur)) {
            return false;
        }
        $portail = $this->nomPortail();
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone(date_default_timezone_get()));

        return $this->courriels->programmer(self::ORIGINE_ALERTE, new Courriel(
            $utilisateur->email,
            $this->traducteur->t('core.mot_de_passe_oublie.alerte.sujet', ['portail' => $portail]),
            $this->traducteur->t('core.mot_de_passe_oublie.alerte.texte', [
                'nom' => $utilisateur->nomAffiche,
                'phrase' => $this->traducteur->t('core.mot_de_passe_oublie.alerte.origines.'.$origine),
                'date' => $maintenant->format('d/m/Y'),
                'heure' => $maintenant->format('H:i'),
            ]),
        ), $utilisateur->estDemo);
    }

    /**
     * Adresse utilisable par la boîte d'envoi. Une adresse enregistrée avant la règle des
     * 190 caractères ne doit pas faire échouer la transaction (ni trahir l'existence du compte).
     */
    private static function peutEcrireA(Utilisateur $utilisateur): bool
    {
        return null !== $utilisateur->email && Courriel::adresseValide($utilisateur->email);
    }

    private function nomPortail(): string
    {
        $nom = $this->parametres->lire('portail.nom', '');

        return \is_string($nom) && '' !== trim($nom) ? $nom : $this->traducteur->t('core.portail.nom');
    }
}
