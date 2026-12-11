<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Identite\GroupeDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JetonReinitialisationDepot;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\SessionDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Service\Identite\FinAcces;
use Psr\Log\LoggerInterface;

/**
 * Administration des comptes (SPECIFICATION.md §17, ACCEPTANCE_TESTS 3.8, 3.9).
 *
 * - Le dernier administrateur actif ne peut être ni rétrogradé, ni désactivé, ni anonymisé.
 * - Un administrateur ne peut ni se désactiver ni s'anonymiser lui-même.
 * - Désactiver, anonymiser, imposer un mot de passe provisoire : toutes les sessions du compte sont fermées
 *   et ses liens « Mot de passe oublié » encore valables annulés (CORE-43).
 * - Suppression = anonymisation : aucune ligne n'est effacée.
 * - Chaque opération est journalisée dans la même transaction ; nom, e-mail et
 *   identifiant sont des données personnelles : leur changement est noté sans les valeurs.
 */
final class GestionComptes
{
    public const TYPE = 'utilisateur';

    public const CHAMPS_PERSONNELS = ['identifiant', 'nom_affiche', 'email'];

    /** Modes de création d'un compte (CORE-44). */
    public const MODE_INVITATION = 'invitation';

    public const MODE_PROVISOIRE = 'provisoire';

    public function __construct(
        private readonly UtilisateurDepot $utilisateurs,
        private readonly SessionDepot $sessions,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly LoggerInterface $logger,
        private readonly FinAcces $finAcces,
        private readonly GroupeDepot $groupes,
        private readonly JetonReinitialisationDepot $jetons,
        private readonly AlertesMotDePasse $alertes,
        private readonly Invitations $invitations,
        private readonly SuitesAnonymisation $suitesAnonymisation,
    ) {
    }

    /**
     * Création d'un compte, avec l'un des deux modes (CORE-44, mot-de-passe-oublie.md §5) :
     * - `invitation` : la personne reçoit un lien valable 7 jours et choisit elle-même son
     *   mot de passe ; exige une adresse et la fonction disponible ;
     * - `provisoire` (par défaut) : l'administrateur choisit un mot de passe à remplacer.
     *
     * @param array<string, mixed> $saisie identifiant, nom_affiche, email, role, mode, mot_de_passe, confirmation
     *
     * @return array{0: ?int, 1: array<string, string>} identifiant créé, ou erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $identifiant = self::texte($saisie, 'identifiant');
        $invitation = self::MODE_INVITATION === self::texte($saisie, 'mode');
        $erreurs = $this->validerFiche($saisie, null);
        if (1 !== preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $identifiant)) {
            $erreurs['identifiant'] = 'core.utilisateurs.erreurs.identifiant_invalide';
        } elseif ($this->utilisateurs->identifiantExiste($identifiant)) {
            $erreurs['identifiant'] = 'core.utilisateurs.erreurs.identifiant_pris';
        }
        if ($invitation) {
            if (!$this->invitations->disponible()) {
                $erreurs['mode'] = 'core.invitations.erreurs.indisponible';
            } elseif (null === self::email($saisie) && !isset($erreurs['email'])) {
                $erreurs['email'] = 'core.invitations.erreurs.adresse_requise';
            }
        } else {
            $erreurs += Authentification::validerNouveau(self::texteBrut($saisie, 'mot_de_passe'), self::texteBrut($saisie, 'confirmation'), 'mot_de_passe');
        }
        if ([] !== $erreurs) {
            return [null, $erreurs];
        }
        $nom = self::texte($saisie, 'nom_affiche');
        $role = Role::from(self::texte($saisie, 'role'));
        $id = $this->connexion->transaction(function () use ($identifiant, $nom, $saisie, $role, $auteur, $invitation): int {
            $id = $this->utilisateurs->creer(
                $identifiant,
                '' === $nom ? $identifiant : $nom,
                self::email($saisie),
                $role,
                // Invitation : personne, pas même l'administrateur, ne connaît ce mot de passe.
                $invitation ? Invitations::empreinteInutilisable() : password_hash(self::texteBrut($saisie, 'mot_de_passe'), PASSWORD_DEFAULT),
                !$invitation,
            );
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'contexte' => ['role' => $role->value]]);
            if ($invitation) {
                $cree = $this->utilisateurs->parId($id) ?? throw new \LogicException('Compte créé introuvable.');
                $this->invitations->programmer($cree, $auteur);
            }

            return $id;
        });
        $this->logger->info($invitation ? 'Compte {identifiant} créé par {auteur}, invitation envoyée.' : 'Compte {identifiant} créé par {auteur}.', ['identifiant' => $identifiant, 'auteur' => $auteur->identifiant]);

        return [$id, []];
    }

    /**
     * @param array<string, mixed> $saisie nom_affiche, email, role, version
     *
     * @return array<string, string> erreurs (vide si réussi)
     *
     * @throws OperationRefusee conflit de version, dernier administrateur
     */
    public function modifier(Utilisateur $cible, array $saisie, Utilisateur $auteur): array
    {
        $erreurs = $this->validerFiche($saisie, $cible->id);
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $role = Role::from(self::texte($saisie, 'role'));
        if (Role::Admin === $cible->role && Role::Admin !== $role) {
            $this->exigerAutreAdministrateur($cible);
        }
        $nom = self::texte($saisie, 'nom_affiche');
        $nom = '' === $nom ? $cible->identifiant : $nom;
        $email = self::email($saisie);
        $this->connexion->transaction(function () use ($cible, $saisie, $nom, $email, $role, $auteur): void {
            if (!$this->utilisateurs->modifier($cible->id, (int) self::texte($saisie, 'version'), $nom, $email, $role)) {
                throw new OperationRefusee('core.utilisateurs.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $cible->id, null, [
                'nom_affiche' => [$cible->nomAffiche, $nom],
                'email' => [$cible->email, $email],
                'role' => [$cible->role->value, $role->value],
            ], self::CHAMPS_PERSONNELS);
        });
        $this->logger->info('Compte {identifiant} modifié par {auteur} (rôle {role}).', ['identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant, 'role' => $role->value]);
        if (!$role->inclut($cible->role)) {
            // Rôle abaissé : fin d'accès aux applications que le nouveau rôle n'ouvre plus.
            $this->finAcces->couper($cible->id, $role);
        }

        return [];
    }

    /** @throws OperationRefusee */
    public function desactiver(Utilisateur $cible, Utilisateur $auteur): void
    {
        if ($cible->id === $auteur->id) {
            throw new OperationRefusee('core.utilisateurs.erreurs.soi_meme');
        }
        if ($cible->estAdministrateur()) {
            $this->exigerAutreAdministrateur($cible);
        }
        $this->connexion->transaction(function () use ($cible, $auteur): void {
            $this->utilisateurs->definirActif($cible->id, false);
            $this->sessions->revoquerPourUtilisateur($cible->id);
            $this->jetons->annulerPourUtilisateur($cible->id);
            $groupes = $this->groupes->retirerDeTous($cible->id);
            $this->journal->ecrire($auteur, self::TYPE, 'desactivation', ['entite_id' => $cible->id, 'contexte' => ['groupes_quittes' => $groupes]]);
        });
        $this->logger->info('Compte {identifiant} désactivé par {auteur}.', ['identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant]);
        $this->finAcces->couper($cible->id);
    }

    public function reactiver(Utilisateur $cible, Utilisateur $auteur): void
    {
        if ($cible->estAnonymise()) {
            throw new OperationRefusee('core.utilisateurs.erreurs.anonymise');
        }
        $this->connexion->transaction(function () use ($cible, $auteur): void {
            $this->utilisateurs->definirActif($cible->id, true);
            $this->journal->ecrire($auteur, self::TYPE, 'reactivation', ['entite_id' => $cible->id]);
        });
        $this->logger->info('Compte {identifiant} réactivé par {auteur}.', ['identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant]);
    }

    /**
     * Mot de passe provisoire choisi par l'administrateur (pas d'e-mail requis) :
     * le titulaire devra le changer à sa prochaine connexion.
     *
     * @param array<string, mixed> $saisie mot_de_passe, confirmation
     *
     * @return array<string, string> erreurs
     */
    public function motDePasseProvisoire(Utilisateur $cible, array $saisie, Utilisateur $auteur): array
    {
        if ($cible->estAnonymise()) {
            throw new OperationRefusee('core.utilisateurs.erreurs.anonymise');
        }
        $erreurs = Authentification::validerNouveau(self::texteBrut($saisie, 'mot_de_passe'), self::texteBrut($saisie, 'confirmation'), 'mot_de_passe');
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($cible, $saisie, $auteur): void {
            $this->utilisateurs->definirMotDePasse($cible->id, password_hash(self::texteBrut($saisie, 'mot_de_passe'), PASSWORD_DEFAULT), true);
            $this->sessions->revoquerPourUtilisateur($cible->id);
            // Un lien « Mot de passe oublié » encore valable est annulé (mot-de-passe-oublie.md §5).
            $this->jetons->annulerPourUtilisateur($cible->id);
            $this->journal->ecrire($auteur, self::TYPE, 'mot_de_passe_provisoire', ['entite_id' => $cible->id]);
            // Alerte sans le mot de passe (mot-de-passe-oublie.md §4).
            $this->alertes->programmerAlerte($cible, AlertesMotDePasse::PAR_PROVISOIRE);
        });
        $this->logger->info('Mot de passe provisoire défini pour {identifiant} par {auteur}.', ['identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant]);
        $this->finAcces->couper($cible->id);

        return [];
    }

    /** @return int sessions fermées */
    public function fermerSessions(Utilisateur $cible, Utilisateur $auteur, ?int $saufSessionId = null): int
    {
        $nombre = $this->connexion->transaction(function () use ($cible, $auteur, $saufSessionId): int {
            $nombre = $this->sessions->revoquerPourUtilisateur($cible->id, $saufSessionId);
            $this->journal->ecrire($auteur, self::TYPE, 'sessions_fermees', ['entite_id' => $cible->id, 'contexte' => ['nombre' => $nombre]]);

            return $nombre;
        });
        $this->logger->info('{nombre} session(s) de {identifiant} fermée(s) par {auteur}.', ['nombre' => $nombre, 'identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant]);
        $this->finAcces->couper($cible->id);

        return $nombre;
    }

    /** @throws OperationRefusee */
    public function anonymiser(Utilisateur $cible, Utilisateur $auteur): void
    {
        if ($cible->id === $auteur->id) {
            throw new OperationRefusee('core.utilisateurs.erreurs.soi_meme');
        }
        if ($cible->estAdministrateur() && $cible->actif) {
            $this->exigerAutreAdministrateur($cible);
        }
        $this->connexion->transaction(function () use ($cible, $auteur): void {
            $this->utilisateurs->anonymiser($cible->id);
            $this->sessions->revoquerPourUtilisateur($cible->id);
            $this->jetons->annulerPourUtilisateur($cible->id);
            $this->groupes->retirerDeTous($cible->id);
            $this->suitesAnonymisation->appliquer($cible->id, $auteur);
            $this->journal->ecrire($auteur, self::TYPE, 'anonymisation', ['entite_id' => $cible->id]);
        });
        $this->logger->info('Compte #{id} anonymisé par {auteur}.', ['id' => $cible->id, 'auteur' => $auteur->identifiant]);
        $this->finAcces->couper($cible->id);
    }

    private function exigerAutreAdministrateur(Utilisateur $cible): void
    {
        if ($cible->actif && $this->utilisateurs->nombreAdministrateursActifs() <= 1) {
            throw new OperationRefusee('core.utilisateurs.erreurs.dernier_admin');
        }
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string>
     */
    private function validerFiche(array $saisie, ?int $id): array
    {
        $erreurs = [];
        if (mb_strlen(self::texte($saisie, 'nom_affiche')) > 100) {
            $erreurs['nom_affiche'] = 'core.utilisateurs.erreurs.nom_long';
        }
        $email = self::texte($saisie, 'email');
        if ('' !== $email) {
            // Même règle que l'envoi des courriels (190 caractères au plus) : une adresse acceptée
            // ici doit pouvoir recevoir une invitation ou un lien « Mot de passe oublié ».
            if (!Courriel::adresseValide($email)) {
                $erreurs['email'] = 'core.utilisateurs.erreurs.email_invalide';
            } elseif ($this->utilisateurs->emailExiste($email, $id)) {
                $erreurs['email'] = 'core.utilisateurs.erreurs.email_pris';
            }
        }
        if (null === Role::tryFrom(self::texte($saisie, 'role'))) {
            $erreurs['role'] = 'core.utilisateurs.erreurs.role_invalide';
        }

        return $erreurs;
    }

    /** @param array<string, mixed> $saisie */
    private static function texte(array $saisie, string $cle): string
    {
        return trim(self::texteBrut($saisie, $cle));
    }

    /** @param array<string, mixed> $saisie */
    private static function texteBrut(array $saisie, string $cle): string
    {
        return \is_scalar($saisie[$cle] ?? null) ? (string) $saisie[$cle] : '';
    }

    /** @param array<string, mixed> $saisie */
    private static function email(array $saisie): ?string
    {
        $email = mb_strtolower(self::texte($saisie, 'email'));

        return '' === $email ? null : $email;
    }
}
