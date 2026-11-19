<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

/**
 * Tentatives de connexion, pour limiter les essais de mots de passe
 * (SECURITY.md §1). Seule table du portail qui conserve des adresses IP,
 * purgée au-delà de 30 jours.
 */
final class TentativeDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function enregistrer(string $identifiant, string $ip, bool $reussie): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO tentatives_connexion (identifiant, ip, reussie, le) VALUES (:identifiant, :ip, :reussie, UTC_TIMESTAMP())')->execute([
            'identifiant' => mb_substr(mb_strtolower($identifiant), 0, 50),
            'ip' => self::ipBinaire($ip),
            'reussie' => $reussie ? 1 : 0,
        ]);
    }

    public function echecsRecentsIdentifiant(string $identifiant, int $minutes): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'SELECT COUNT(*) FROM tentatives_connexion WHERE identifiant = :identifiant AND reussie = 0 AND le > UTC_TIMESTAMP() - INTERVAL :minutes MINUTE',
        );
        $requete->execute(['identifiant' => mb_substr(mb_strtolower($identifiant), 0, 50), 'minutes' => $minutes]);

        return (int) $requete->fetchColumn();
    }

    public function echecsRecentsIp(string $ip, int $minutes): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'SELECT COUNT(*) FROM tentatives_connexion WHERE ip = :ip AND reussie = 0 AND le > UTC_TIMESTAMP() - INTERVAL :minutes MINUTE',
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

    private static function ipBinaire(string $ip): string
    {
        $binaire = @inet_pton($ip);

        return false === $binaire ? (string) inet_pton('0.0.0.0') : $binaire;
    }
}
