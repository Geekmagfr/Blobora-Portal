<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\SessionDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use Psr\Log\LoggerInterface;

/**
 * Administration des comptes (SPECIFICATION.md §17, ACCEPTANCE_TESTS 3.8, 3.9).
 *
 * - Le dernier administrateur actif ne peut être ni rétrogradé, ni désactivé, ni anonymisé.
 * - Un administrateur ne peut ni se désactiver ni s'anonymiser lui-même.
 * - Désactiver, anonymiser, imposer un mot de passe provisoire : toutes les sessions du compte sont fermées.
 * - Suppression = anonymisation : aucune ligne n'est effacée.
 */
final class GestionComptes
{
    public function __construct(
        private readonly UtilisateurDepot $utilisateurs,
        private readonly SessionDepot $sessions,
        private readonly Connexion $connexion,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie identifiant, nom_affiche, email, role, mot_de_passe, confirmation
     *
     * @return array{0: ?int, 1: array<string, string>} identifiant créé, ou erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $identifiant = self::texte($saisie, 'identifiant');
        $erreurs = $this->validerFiche($saisie, null);
        if (1 !== preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $identifiant)) {
            $erreurs['identifiant'] = 'core.utilisateurs.erreurs.identifiant_invalide';
        } elseif ($this->utilisateurs->identifiantExiste($identifiant)) {
            $erreurs['identifiant'] = 'core.utilisateurs.erreurs.identifiant_pris';
        }
        $erreurs += Authentification::validerNouveau(self::texteBrut($saisie, 'mot_de_passe'), self::texteBrut($saisie, 'confirmation'), 'mot_de_passe');
        if ([] !== $erreurs) {
            return [null, $erreurs];
        }
        $nom = self::texte($saisie, 'nom_affiche');
        $id = $this->utilisateurs->creer(
            $identifiant,
            '' === $nom ? $identifiant : $nom,
            self::email($saisie),
            Role::from(self::texte($saisie, 'role')),
            password_hash(self::texteBrut($saisie, 'mot_de_passe'), PASSWORD_DEFAULT),
            true,
        );
        $this->logger->info('Compte {identifiant} créé par {auteur}.', ['identifiant' => $identifiant, 'auteur' => $auteur->identifiant]);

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
        $modifie = $this->utilisateurs->modifier($cible->id, (int) self::texte($saisie, 'version'), '' === $nom ? $cible->identifiant : $nom, self::email($saisie), $role);
        if (!$modifie) {
            throw new OperationRefusee('core.utilisateurs.erreurs.conflit');
        }
        $this->logger->info('Compte {identifiant} modifié par {auteur} (rôle {role}).', ['identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant, 'role' => $role->value]);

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
        $this->connexion->transaction(function () use ($cible): void {
            $this->utilisateurs->definirActif($cible->id, false);
            $this->sessions->revoquerPourUtilisateur($cible->id);
        });
        $this->logger->info('Compte {identifiant} désactivé par {auteur}.', ['identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant]);
    }

    public function reactiver(Utilisateur $cible, Utilisateur $auteur): void
    {
        if ($cible->estAnonymise()) {
            throw new OperationRefusee('core.utilisateurs.erreurs.anonymise');
        }
        $this->utilisateurs->definirActif($cible->id, true);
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
        $this->connexion->transaction(function () use ($cible, $saisie): void {
            $this->utilisateurs->definirMotDePasse($cible->id, password_hash(self::texteBrut($saisie, 'mot_de_passe'), PASSWORD_DEFAULT), true);
            $this->sessions->revoquerPourUtilisateur($cible->id);
        });
        $this->logger->info('Mot de passe provisoire défini pour {identifiant} par {auteur}.', ['identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant]);

        return [];
    }

    /** @return int sessions fermées */
    public function fermerSessions(Utilisateur $cible, Utilisateur $auteur, ?int $saufSessionId = null): int
    {
        $nombre = $this->sessions->revoquerPourUtilisateur($cible->id, $saufSessionId);
        $this->logger->info('{nombre} session(s) de {identifiant} fermée(s) par {auteur}.', ['nombre' => $nombre, 'identifiant' => $cible->identifiant, 'auteur' => $auteur->identifiant]);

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
        $this->connexion->transaction(function () use ($cible): void {
            $this->utilisateurs->anonymiser($cible->id);
            $this->sessions->revoquerPourUtilisateur($cible->id);
        });
        $this->logger->info('Compte #{id} anonymisé par {auteur}.', ['id' => $cible->id, 'auteur' => $auteur->identifiant]);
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
            if (false === filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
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
