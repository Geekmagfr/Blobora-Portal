<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Persistence;

/**
 * Tentatives de connexion, pour limiter les essais de mots de passe
 * (SECURITY.md §1), et demandes de lien « Mot de passe oublié » (nature
 * `reinitialisation`, CORE-43), comptées à part. Avec `jetons_reinitialisation`,
 * seules tables du portail qui conservent des adresses IP, purgées au-delà de 30 jours.
 */
final class TentativeDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function enregistrer(string $identifiant, string $ip, bool $reussie): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO tentatives_connexion (identifiant, ip, reussie, nature, le) VALUES (:identifiant, :ip, :reussie, \'connexion\', UTC_TIMESTAMP())')->execute([
            'identifiant' => mb_substr(mb_strtolower($identifiant), 0, 50),
            'ip' => self::ipBinaire($ip),
            'reussie' => $reussie ? 1 : 0,
        ]);
    }

    /**
     * Demande de lien « Mot de passe oublié » (CORE-43) : comptée à part, sans conserver
     * la saisie (identifiant ou adresse de courriel), pour la limite par adresse IP.
     */
    public function enregistrerDemandeLien(string $ip): void
    {
        $this->connexion->pdo()->prepare("INSERT INTO tentatives_connexion (identifiant, ip, reussie, nature, le) VALUES ('', :ip, 0, 'reinitialisation', UTC_TIMESTAMP())")
            ->execute(['ip' => self::ipBinaire($ip)]);
    }

    public function demandesLienRecentesIp(string $ip, int $minutes): int
    {
        $requete = $this->connexion->pdo()->prepare(
            "SELECT COUNT(*) FROM tentatives_connexion WHERE nature = 'reinitialisation' AND ip = :ip AND le > UTC_TIMESTAMP() - INTERVAL :minutes MINUTE",
        );
        $requete->execute(['ip' => self::ipBinaire($ip), 'minutes' => $minutes]);

        return (int) $requete->fetchColumn();
    }

    public function echecsRecentsIdentifiant(string $identifiant, int $minutes): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'SELECT COUNT(*) FROM tentatives_connexion WHERE identifiant = :identifiant AND nature = \'connexion\' AND reussie = 0 AND le > UTC_TIMESTAMP() - INTERVAL :minutes MINUTE',
        );
        $requete->execute(['identifiant' => mb_substr(mb_strtolower($identifiant), 0, 50), 'minutes' => $minutes]);

        return (int) $requete->fetchColumn();
    }

    public function echecsRecentsIp(string $ip, int $minutes): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'SELECT COUNT(*) FROM tentatives_connexion WHERE ip = :ip AND nature = \'connexion\' AND reussie = 0 AND le > UTC_TIMESTAMP() - INTERVAL :minutes MINUTE',
        );
        $requete->execute(['ip' => self::ipBinaire($ip), 'minutes' => $minutes]);

        return (int) $requete->fetchColumn();
    }

    public function purger(int $jours = 30): int
    {
        $requete = $this->connexion->pdo()->prepare('DELETE FROM tentatives_connexion WHERE le < UTC_TIMESTAMP() - INTERVAL :jours DAY');
        $requete->execute(['jours' => $jours]);

        return $requete->rowCount();
    }

    /** Adresse IP au format binaire de la base (VARBINARY(16)) ; « 0.0.0.0 » si elle est illisible. */
    public static function ipBinaire(string $ip): string
    {
        $binaire = @inet_pton($ip);

        return false === $binaire ? (string) inet_pton('0.0.0.0') : $binaire;
    }
}
