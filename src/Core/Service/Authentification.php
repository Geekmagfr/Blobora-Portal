<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\SessionDepot;
use Blobora\Core\Infrastructure\Persistence\TentativeDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Psr\Log\LoggerInterface;

/**
 * Connexion, déconnexion, changement de mot de passe (SECURITY.md §1).
 *
 * - Même message d'échec que l'identifiant existe ou non, compte actif ou non,
 *   et même coût de calcul (vérification contre une empreinte factice).
 * - Au-delà de 10 échecs en 15 minutes pour un identifiant ou une adresse IP,
 *   connexion bloquée temporairement.
 */
final class Authentification
{
    public const ECHECS_MAXIMUM = 10;

    public const FENETRE_MINUTES = 15;

    public const MOT_DE_PASSE_MINIMUM = 12;

    private static ?string $empreinteFactice = null;

    public function __construct(
        private readonly UtilisateurDepot $utilisateurs,
        private readonly SessionDepot $sessions,
        private readonly TentativeDepot $tentatives,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly LoggerInterface $logger,
        private readonly AlertesMotDePasse $alertes,
    ) {
    }

    public function connecter(string $identifiant, string $motDePasse, string $ip, ?string $agent): ResultatConnexion
    {
        $identifiant = trim($identifiant);
        if ($this->estBloque($identifiant, $ip)) {
            // Coût identique à une vraie vérification : le blocage ne se devine pas au temps de réponse.
            password_verify($motDePasse, self::empreinteFactice());
            $this->logger->notice('Connexion bloquée (trop de tentatives) pour {identifiant}.', ['identifiant' => $identifiant]);

            return ResultatConnexion::echec('core.connexion.erreurs.bloque');
        }

        $trouve = '' === $identifiant ? null : $this->utilisateurs->avecEmpreinte($identifiant);
        $empreinte = $trouve[1] ?? self::empreinteFactice();
        $valide = password_verify($motDePasse, $empreinte);
        $utilisateur = $trouve[0] ?? null;

        if (!$valide || null === $utilisateur || !$utilisateur->actif) {
            $this->tentatives->enregistrer($identifiant, $ip, false);
            $this->logger->info('Échec de connexion pour {identifiant}.', ['identifiant' => $identifiant]);

            return ResultatConnexion::echec('core.connexion.erreurs.invalide');
        }

        if (password_needs_rehash($empreinte, PASSWORD_DEFAULT)) {
            $this->utilisateurs->remplacerEmpreinte($utilisateur->id, password_hash($motDePasse, PASSWORD_DEFAULT));
        }
        $this->tentatives->enregistrer($identifiant, $ip, true);
        [$jeton, $session] = $this->connexion->transaction(function () use ($utilisateur, $agent): array {
            $this->utilisateurs->noterConnexion($utilisateur->id);
            $creee = $this->sessions->creer($utilisateur->id, $agent);
            $this->journal->ecrire($utilisateur, 'utilisateur', 'connexion', ['entite_id' => $utilisateur->id]);

            return $creee;
        });
        $this->logger->info('Connexion de {identifiant}.', ['identifiant' => $utilisateur->identifiant]);

        return ResultatConnexion::reussie($utilisateur, $session, $jeton);
    }

    public function estBloque(string $identifiant, string $ip): bool
    {
        return $this->tentatives->echecsRecentsIdentifiant($identifiant, self::FENETRE_MINUTES) >= self::ECHECS_MAXIMUM
            || $this->tentatives->echecsRecentsIp($ip, self::FENETRE_MINUTES) >= self::ECHECS_MAXIMUM;
    }

    public function deconnecter(int $sessionId, ?Utilisateur $utilisateur = null): void
    {
        $this->connexion->transaction(function () use ($sessionId, $utilisateur): void {
            $this->sessions->revoquer($sessionId);
            if (null !== $utilisateur) {
                $this->journal->ecrire($utilisateur, 'utilisateur', 'deconnexion', ['entite_id' => $utilisateur->id]);
            }
        });
    }

    /**
     * Changement de son propre mot de passe : les autres sessions de l'utilisateur sont fermées,
     * une alerte part à son adresse de courriel (CORE-43).
     *
     * @return array<string, string> erreurs par champ (clés de traduction) ; vide si réussi
     */
    public function changerMotDePasse(Utilisateur $utilisateur, string $actuel, string $nouveau, string $confirmation, int $sessionCourante): array
    {
        $empreinte = $this->utilisateurs->empreinte($utilisateur->id);
        if (null === $empreinte || !password_verify($actuel, $empreinte)) {
            return ['actuel' => 'core.mot_de_passe.erreurs.actuel'];
        }
        $erreurs = self::validerNouveau($nouveau, $confirmation);
        if ([] === $erreurs && hash_equals($actuel, $nouveau)) {
            $erreurs['nouveau'] = 'core.mot_de_passe.erreurs.identique';
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($utilisateur, $nouveau, $sessionCourante): void {
            $this->utilisateurs->definirMotDePasse($utilisateur->id, password_hash($nouveau, PASSWORD_DEFAULT), false);
            $this->sessions->revoquerPourUtilisateur($utilisateur->id, $sessionCourante);
            $this->journal->ecrire($utilisateur, 'utilisateur', 'mot_de_passe_change', ['entite_id' => $utilisateur->id]);
            $this->alertes->programmerAlerte($utilisateur, AlertesMotDePasse::PAR_LA_PERSONNE);
        });
        $this->logger->info('Mot de passe changé par {identifiant}.', ['identifiant' => $utilisateur->identifiant]);

        return [];
    }

    /** @return array<string, string> */
    public static function validerNouveau(string $nouveau, string $confirmation, string $champ = 'nouveau'): array
    {
        if (mb_strlen($nouveau) < self::MOT_DE_PASSE_MINIMUM) {
            return [$champ => 'core.mot_de_passe.erreurs.court'];
        }
        if (mb_strlen($nouveau) > 4096) {
            return [$champ => 'core.mot_de_passe.erreurs.long'];
        }
        if (!hash_equals($nouveau, $confirmation)) {
            return ['confirmation' => 'core.mot_de_passe.erreurs.confirmation'];
        }

        return [];
    }

    /** Empreinte d'un mot de passe aléatoire : même coût de vérification qu'un vrai compte. */
    public static function empreinteFactice(): string
    {
        return self::$empreinteFactice ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    }
}
