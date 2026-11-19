<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Applique les migrations par composant (core, puis chaque module actif), dans
 * l'ordre des versions. Table `migrations (composant, version)` créée au besoin.
 *
 * Les instructions DDL de MySQL/MariaDB valident implicitement : une migration
 * est donc exécutée instruction par instruction, et un échec est signalé avec le
 * nombre d'instructions déjà passées (ACCEPTANCE_TESTS 1.9). La partie PHP
 * éventuelle est exécutée dans une transaction.
 */
final class Migrateur
{
    public const TABLE = 'migrations';

    /**
     * @param array<string, string> $dossiers composant => dossier ; "core" doit être premier
     */
    public function __construct(
        private readonly Connexion $connexion,
        private readonly array $dossiers,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function preparerTable(): void
    {
        $this->connexion->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS `'.self::TABLE.'` ('
            .' `composant` VARCHAR(30) NOT NULL,'
            .' `version` VARCHAR(20) NOT NULL,'
            .' `description` VARCHAR(190) NOT NULL,'
            .' `appliquee_le` DATETIME NOT NULL,'
            .' `duree_ms` INT UNSIGNED NOT NULL DEFAULT 0,'
            .' PRIMARY KEY (`composant`, `version`)'
            .') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    /** @return list<Migration> toutes les migrations disponibles sur le disque, ordonnées */
    public function disponibles(): array
    {
        $migrations = [];
        foreach ($this->dossiers as $composant => $dossier) {
            $fichiers = [];
            foreach (glob(rtrim($dossier, '/').'/*.{sql,php}', GLOB_BRACE) ?: [] as $fichier) {
                $base = pathinfo($fichier, PATHINFO_FILENAME);
                if (1 !== preg_match('/^(\d{4})_(.+)$/', $base, $m)) {
                    throw new \RuntimeException(sprintf('Nom de migration invalide : "%s" (attendu NNNN_description.sql).', basename($fichier)));
                }
                $fichiers[$m[1]]['description'] = $m[2];
                $fichiers[$m[1]][pathinfo($fichier, PATHINFO_EXTENSION)] = $fichier;
            }
            ksort($fichiers);
            foreach ($fichiers as $version => $infos) {
                $migrations[] = new Migration(
                    (string) $composant,
                    (string) $version,
                    str_replace('_', ' ', $infos['description']),
                    $infos['sql'] ?? null,
                    $infos['php'] ?? null,
                );
            }
        }

        return $migrations;
    }

    /** @return array<string, list<string>> composant => versions appliquées */
    public function appliquees(): array
    {
        if (!$this->connexion->tableExiste(self::TABLE)) {
            return [];
        }
        $appliquees = [];
        $lignes = $this->connexion->pdo()->query('SELECT composant, version FROM `'.self::TABLE.'` ORDER BY composant, version')->fetchAll();
        foreach ($lignes as $ligne) {
            $appliquees[(string) $ligne['composant']][] = (string) $ligne['version'];
        }

        return $appliquees;
    }

    /** @return list<Migration> */
    public function enAttente(): array
    {
        $appliquees = $this->appliquees();

        return array_values(array_filter(
            $this->disponibles(),
            static fn (Migration $m): bool => !in_array($m->version, $appliquees[$m->composant] ?? [], true),
        ));
    }

    /**
     * @param callable(Migration, int): void|null $progression appelée après chaque migration (durée en ms)
     *
     * @return list<Migration> migrations appliquées
     *
     * @throws MigrationException
     */
    public function appliquer(?callable $progression = null): array
    {
        $this->preparerTable();
        $faites = [];
        foreach ($this->enAttente() as $migration) {
            $debut = hrtime(true);
            $this->executer($migration);
            $duree = (int) ((hrtime(true) - $debut) / 1_000_000);
            $this->enregistrer($migration, $duree);
            $this->logger->info('Migration appliquée : {migration} ({duree} ms)', ['migration' => $migration->libelle(), 'duree' => $duree]);
            $faites[] = $migration;
            if (null !== $progression) {
                $progression($migration, $duree);
            }
        }

        return $faites;
    }

    private function executer(Migration $migration): void
    {
        $pdo = $this->connexion->pdo();
        $instructions = $migration->instructions();
        $total = \count($instructions) + (null === $migration->fichierPhp ? 0 : 1);
        $reussies = 0;
        foreach ($instructions as $sql) {
            try {
                $pdo->exec($sql);
            } catch (\PDOException $e) {
                throw new MigrationException($migration, $reussies, $total, sprintf(
                    'Échec de la migration %s à l\'instruction %d/%d : %s',
                    $migration->libelle(),
                    $reussies + 1,
                    $total,
                    $e->getMessage(),
                ), $e);
            }
            ++$reussies;
        }
        if (null !== $migration->fichierPhp) {
            $fonction = require $migration->fichierPhp;
            if (!\is_callable($fonction)) {
                throw new MigrationException($migration, $reussies, $total, sprintf('Le fichier %s doit retourner une fonction (\PDO): void.', basename($migration->fichierPhp)));
            }
            try {
                $this->connexion->transaction(static function (\PDO $pdo) use ($fonction): void {
                    $fonction($pdo);
                });
            } catch (\Throwable $e) {
                throw new MigrationException($migration, $reussies, $total, sprintf(
                    'Échec de la partie PHP de la migration %s : %s',
                    $migration->libelle(),
                    $e->getMessage(),
                ), $e);
            }
        }
    }

    private function enregistrer(Migration $migration, int $dureeMs): void
    {
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO `'.self::TABLE.'` (composant, version, description, appliquee_le, duree_ms) VALUES (:composant, :version, :description, UTC_TIMESTAMP(), :duree)',
        );
        $requete->execute([
            'composant' => $migration->composant,
            'version' => $migration->version,
            'description' => mb_substr($migration->description, 0, 190),
            'duree' => $dureeMs,
        ]);
    }
}
