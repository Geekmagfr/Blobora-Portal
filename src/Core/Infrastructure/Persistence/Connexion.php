<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Kernel\Config;

/**
 * Fabrique de connexion PDO (MySQL / MariaDB). Requêtes préparées natives,
 * exceptions activées, UTF-8 complet. Une seule connexion par requête HTTP.
 */
final class Connexion
{
    private ?\PDO $pdo = null;

    public function __construct(
        private readonly string $dsn,
        private readonly string $utilisateur,
        private readonly string $motDePasse,
    ) {
    }

    public static function depuisConfig(Config $config): self
    {
        return new self(
            $config->chaine('db.dsn'),
            $config->chaine('db.utilisateur'),
            $config->chaine('db.mot_de_passe'),
        );
    }

    /**
     * Construit le DSN à partir des champs de l'assistant d'installation.
     */
    public static function dsn(string $hote, int $port, string $base, string $charset = 'utf8mb4'): string
    {
        return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $hote, $port, $base, $charset);
    }

    public function pdo(): \PDO
    {
        if (null === $this->pdo) {
            $this->pdo = self::ouvrir($this->dsn, $this->utilisateur, $this->motDePasse);
        }

        return $this->pdo;
    }

    /**
     * Ouvre une connexion sans la conserver : sert au bouton « Tester la connexion ».
     *
     * @throws \PDOException
     */
    public static function ouvrir(string $dsn, string $utilisateur, string $motDePasse): \PDO
    {
        $pdo = new \PDO($dsn, $utilisateur, $motDePasse, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
            \PDO::ATTR_STRINGIFY_FETCHES => false,
            \PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO', time_zone = '+00:00'",
        ]);

        return $pdo;
    }

    public function estOuverte(): bool
    {
        return null !== $this->pdo;
    }

    /**
     * Exécute une fermeture dans une transaction ; les transactions imbriquées
     * réutilisent la transaction en cours (pas de points de sauvegarde).
     *
     * @template T
     *
     * @param callable(\PDO): T $travail
     *
     * @return T
     */
    public function transaction(callable $travail): mixed
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            return $travail($pdo);
        }
        $pdo->beginTransaction();
        try {
            $resultat = $travail($pdo);
            $pdo->commit();

            return $resultat;
        } catch (\Throwable $e) {
            try {
                $pdo->rollBack();
            } catch (\PDOException) {
                // Transaction déjà close (instruction DDL à validation implicite) : rien à annuler.
            }
            throw $e;
        }
    }

    public function tableExiste(string $table): bool
    {
        $requete = $this->pdo()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table');
        $requete->execute(['table' => $table]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function versionServeur(): string
    {
        $version = $this->pdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);

        return \is_string($version) ? $version : '';
    }
}
