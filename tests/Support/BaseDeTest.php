<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * Accès à la base de test MariaDB/MySQL. Les tests d'intégration sont ignorés
 * (et non en échec) si la base n'est pas joignable en local ; la CI, elle,
 * fournit toujours la base et exige PORTAIL_TEST_DB_OBLIGATOIRE=1.
 */
final class BaseDeTest
{
    public static function dsn(): string
    {
        return (string) (getenv('PORTAIL_TEST_DB_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=portail_test;charset=utf8mb4');
    }

    public static function utilisateur(): string
    {
        return (string) (getenv('PORTAIL_TEST_DB_UTILISATEUR') ?: 'portail');
    }

    public static function motDePasse(): string
    {
        return (string) (getenv('PORTAIL_TEST_DB_MOT_DE_PASSE') ?: 'portail');
    }

    /** @return array{dsn: string, utilisateur: string, mot_de_passe: string} */
    public static function configDb(): array
    {
        return ['dsn' => self::dsn(), 'utilisateur' => self::utilisateur(), 'mot_de_passe' => self::motDePasse()];
    }

    public static function pdoOuIgnorer(TestCase $test): \PDO
    {
        try {
            $pdo = new \PDO(self::dsn(), self::utilisateur(), self::motDePasse(), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        } catch (\PDOException $e) {
            if ('1' === getenv('PORTAIL_TEST_DB_OBLIGATOIRE')) {
                throw $e;
            }
            $test->markTestSkipped('Base de test indisponible : '.$e->getMessage());
        }

        return $pdo;
    }

    /** Supprime toutes les tables de la base de test. */
    public static function vider(\PDO $pdo): void
    {
        $tables = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(\PDO::FETCH_COLUMN);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '', (string) $table).'`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
