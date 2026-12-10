<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Persistence;

use Blobora\Core\Domain\Securite\NatureJeton;

/**
 * Table `jetons_reinitialisation` (CORE-43, ADR 0044) : liens à usage unique
 * envoyés par courriel. Seule l'empreinte du jeton est stockée ; toutes les
 * comparaisons de dates se font en UTC côté base.
 */
final class JetonReinitialisationDepot
{
    /** Condition d'un jeton encore utilisable. */
    private const VALIDE = 'utilise_le IS NULL AND annule_le IS NULL AND expire_le > UTC_TIMESTAMP()';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** Crée un jeton et annule les précédents du même compte et de même nature : un seul lien actif. */
    public function creer(int $utilisateurId, NatureJeton $nature, string $empreinte, ?string $ip): void
    {
        $this->annulerPourUtilisateur($utilisateurId, $nature);
        $this->connexion->pdo()->prepare(
            'INSERT INTO jetons_reinitialisation (utilisateur_id, nature, jeton_hash, cree_le, expire_le, ip) '
            .'VALUES (:utilisateur, :nature, :hash, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL :duree SECOND, :ip)',
        )->execute([
            'utilisateur' => $utilisateurId,
            'nature' => $nature->value,
            'hash' => $empreinte,
            'duree' => $nature->dureeSecondes(),
            'ip' => null === $ip ? null : TentativeDepot::ipBinaire($ip),
        ]);
    }

    /** Liens créés pour ce compte depuis $minutes (limite de 3 par heure). */
    public function nombreRecents(int $utilisateurId, NatureJeton $nature, int $minutes): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilisateur_id = :utilisateur AND nature = :nature AND cree_le > UTC_TIMESTAMP() - INTERVAL :minutes MINUTE',
        );
        $requete->execute(['utilisateur' => $utilisateurId, 'nature' => $nature->value, 'minutes' => $minutes]);

        return (int) $requete->fetchColumn();
    }

    /**
     * Compte d'un jeton encore utilisable, sans le consommer (affichage de la page du lien).
     *
     * @return array{utilisateur_id: int, nature: NatureJeton}|null
     */
    public function valide(string $empreinte): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT utilisateur_id, nature FROM jetons_reinitialisation WHERE jeton_hash = :hash AND '.self::VALIDE);
        $requete->execute(['hash' => $empreinte]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? ['utilisateur_id' => (int) $ligne['utilisateur_id'], 'nature' => NatureJeton::from((string) $ligne['nature'])] : null;
    }

    /**
     * Réclamation atomique (mot-de-passe-oublie.md §6), à appeler dans la transaction qui
     * change le mot de passe : de deux envois simultanés, un seul obtient la ligne.
     *
     * @return array{utilisateur_id: int, nature: NatureJeton}|null null si le jeton est inconnu, expiré, utilisé ou annulé
     */
    public function reclamer(string $empreinte): ?array
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE jetons_reinitialisation SET utilise_le = UTC_TIMESTAMP() WHERE jeton_hash = :hash AND '.self::VALIDE);
        $requete->execute(['hash' => $empreinte]);
        if (1 !== $requete->rowCount()) {
            return null;
        }
        $lecture = $this->connexion->pdo()->prepare('SELECT utilisateur_id, nature FROM jetons_reinitialisation WHERE jeton_hash = :hash');
        $lecture->execute(['hash' => $empreinte]);
        $ligne = $lecture->fetch();

        return \is_array($ligne) ? ['utilisateur_id' => (int) $ligne['utilisateur_id'], 'nature' => NatureJeton::from((string) $ligne['nature'])] : null;
    }

    /**
     * Annule les jetons encore utilisables d'un compte.
     *
     * @param NatureJeton|null $nature null : toutes natures
     *
     * @return int jetons annulés
     */
    public function annulerPourUtilisateur(int $utilisateurId, ?NatureJeton $nature = null): int
    {
        $sql = 'UPDATE jetons_reinitialisation SET annule_le = UTC_TIMESTAMP() WHERE utilisateur_id = :utilisateur AND utilise_le IS NULL AND annule_le IS NULL';
        $parametres = ['utilisateur' => $utilisateurId];
        if (null !== $nature) {
            $sql .= ' AND nature = :nature';
            $parametres['nature'] = $nature->value;
        }
        $requete = $this->connexion->pdo()->prepare($sql);
        $requete->execute($parametres);

        return $requete->rowCount();
    }

    /**
     * Invitations en attente (CORE-44) : la dernière invitation ni utilisée ni annulée de
     * chaque compte, expirée ou non. Une nouvelle invitation annule la précédente : il y en
     * a au plus une par compte.
     *
     * @return array<int, array{envoyee_le: \DateTimeImmutable, expiree: bool}> par identifiant de compte (dates en UTC)
     */
    public function invitationsEnAttente(?int $utilisateurId = null): array
    {
        $sql = "SELECT utilisateur_id, cree_le, expire_le <= UTC_TIMESTAMP() AS expiree FROM jetons_reinitialisation WHERE nature = 'invitation' AND utilise_le IS NULL AND annule_le IS NULL";
        $parametres = [];
        if (null !== $utilisateurId) {
            $sql .= ' AND utilisateur_id = :utilisateur';
            $parametres['utilisateur'] = $utilisateurId;
        }
        $requete = $this->connexion->pdo()->prepare($sql.' ORDER BY id');
        $requete->execute($parametres);
        $invitations = [];
        foreach ($requete->fetchAll() as $ligne) {
            if (\is_array($ligne)) {
                $invitations[(int) $ligne['utilisateur_id']] = [
                    'envoyee_le' => new \DateTimeImmutable((string) $ligne['cree_le'], new \DateTimeZone('UTC')),
                    'expiree' => (bool) $ligne['expiree'],
                ];
            }
        }

        return $invitations;
    }

    /**
     * Verrouille l'invitation en attente d'un compte (`SELECT … FOR UPDATE`), à appeler dans
     * la transaction qui la remplace. La lecture verrouillante voit la dernière version
     * validée : une invitation acceptée entre-temps n'est plus en attente.
     */
    public function verrouillerInvitationEnAttente(int $utilisateurId): bool
    {
        $requete = $this->connexion->pdo()->prepare(
            "SELECT id FROM jetons_reinitialisation WHERE utilisateur_id = :utilisateur AND nature = 'invitation' AND utilise_le IS NULL AND annule_le IS NULL FOR UPDATE",
        );
        $requete->execute(['utilisateur' => $utilisateurId]);

        return false !== $requete->fetchColumn();
    }

    /**
     * Supprime les jetons créés depuis plus de $jours jours. Une invitation encore en attente
     * (ni utilisée ni annulée, même expirée) est gardée pour que l'écran Comptes la signale et
     * propose de la renvoyer ; son adresse IP est tout de même effacée.
     *
     * @return int lignes supprimées
     */
    public function purger(int $jours = 30): int
    {
        $enAttente = "nature = 'invitation' AND utilise_le IS NULL AND annule_le IS NULL";
        $this->connexion->pdo()->prepare('UPDATE jetons_reinitialisation SET ip = NULL WHERE ip IS NOT NULL AND cree_le < UTC_TIMESTAMP() - INTERVAL :jours DAY AND '.$enAttente)
            ->execute(['jours' => $jours]);
        $requete = $this->connexion->pdo()->prepare('DELETE FROM jetons_reinitialisation WHERE cree_le < UTC_TIMESTAMP() - INTERVAL :jours DAY AND NOT ('.$enAttente.')');
        $requete->execute(['jours' => $jours]);

        return $requete->rowCount();
    }
}
