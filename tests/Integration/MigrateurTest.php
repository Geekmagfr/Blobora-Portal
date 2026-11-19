<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\Migrateur;
use PortailAsso\Core\Infrastructure\Persistence\MigrationException;
use PortailAsso\Tests\Support\BaseDeTest;

/** ACCEPTANCE_TESTS 1.8, 1.9 — migrations par composant. */
final class MigrateurTest extends TestCase
{
    private \PDO $pdo;

    private Connexion $connexion;

    private string $dossier;

    protected function setUp(): void
    {
        $this->pdo = BaseDeTest::pdoOuIgnorer($this);
        BaseDeTest::vider($this->pdo);
        $this->connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        $this->dossier = sys_get_temp_dir().'/migrations-'.bin2hex(random_bytes(4));
        mkdir($this->dossier.'/core', 0o777, true);
        mkdir($this->dossier.'/essai', 0o777, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->dossier)) {
            array_map('unlink', glob($this->dossier.'/*/*') ?: []);
            @rmdir($this->dossier.'/core');
            @rmdir($this->dossier.'/essai');
            @rmdir($this->dossier);
        }
        if (isset($this->pdo)) {
            BaseDeTest::vider($this->pdo);
        }
    }

    private function migrateur(): Migrateur
    {
        return new Migrateur($this->connexion, ['core' => $this->dossier.'/core', 'essai' => $this->dossier.'/essai']);
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_map('strval', $this->pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testLesMigrationsReellesDuNoyauSAppliquentEtSontIdempotentes(): void
    {
        $migrateur = new Migrateur($this->connexion, ['core' => \dirname(__DIR__, 2).'/migrations/core']);

        $faites = $migrateur->appliquer();

        self::assertNotEmpty($faites);
        self::assertContains('migrations', $this->tables());
        self::assertContains('parametres', $this->tables());
        self::assertSame([], $migrateur->appliquer(), 'relancé, il n\'applique rien');
        self::assertSame([], $migrateur->enAttente());
    }

    public function testAppliqueNoyauPuisModulesDansLOrdreDesVersions(): void
    {
        file_put_contents($this->dossier.'/core/0002_b.sql', 'CREATE TABLE b (id INT);');
        file_put_contents($this->dossier.'/core/0001_a.sql', 'CREATE TABLE a (id INT PRIMARY KEY);');
        file_put_contents($this->dossier.'/essai/0001_e.sql', 'CREATE TABLE essai_e (id INT, FOREIGN KEY (id) REFERENCES a(id));');

        $libelles = [];
        $this->migrateur()->appliquer(static function ($m, int $duree) use (&$libelles): void {
            $libelles[] = $m->libelle();
        });

        self::assertSame(['core/0001 a', 'core/0002 b', 'essai/0001 e'], $libelles);
        $lignes = $this->pdo->query('SELECT composant, version, description FROM migrations ORDER BY composant, version')->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame([
            ['composant' => 'core', 'version' => '0001', 'description' => 'a'],
            ['composant' => 'core', 'version' => '0002', 'description' => 'b'],
            ['composant' => 'essai', 'version' => '0001', 'description' => 'e'],
        ], $lignes);
    }

    public function testUneNouvelleMigrationEstDetecteeEnAttente(): void
    {
        file_put_contents($this->dossier.'/core/0001_a.sql', 'CREATE TABLE a (id INT);');
        $this->migrateur()->appliquer();
        file_put_contents($this->dossier.'/core/0002_b.sql', 'CREATE TABLE b (id INT);');

        $attente = $this->migrateur()->enAttente();

        self::assertCount(1, $attente);
        self::assertSame('0002', $attente[0]->version);
    }

    public function testUnEchecSansEffetEstSignaleCommeTel(): void
    {
        file_put_contents($this->dossier.'/core/0001_casse.sql', 'CREATE TABL erreur;');

        try {
            $this->migrateur()->appliquer();
            self::fail('Une MigrationException était attendue.');
        } catch (MigrationException $e) {
            self::assertFalse($e->estPartielle());
            self::assertStringContainsString('instruction 1/1', $e->getMessage());
            self::assertStringContainsString('n\'a rien modifié', $e->conseilReprise());
        }
        self::assertSame([], $this->pdo->query('SELECT * FROM migrations')->fetchAll(), 'la migration n\'est pas enregistrée');
    }

    public function testUnEchecPartielEstSignaleAvecInstructionDeReprise(): void
    {
        file_put_contents($this->dossier.'/core/0001_partielle.sql', "CREATE TABLE p1 (id INT);\nCREATE TABLE p1 (id INT);\n");

        try {
            $this->migrateur()->appliquer();
            self::fail('Une MigrationException était attendue.');
        } catch (MigrationException $e) {
            self::assertTrue($e->estPartielle());
            self::assertSame(1, $e->instructionsReussies);
            self::assertSame(2, $e->instructionsTotal);
            self::assertStringContainsString('partiellement appliquée', $e->conseilReprise());
        }
        self::assertContains('p1', $this->tables());
        self::assertCount(1, $this->migrateur()->enAttente(), 'elle reste en attente');
    }

    public function testLaPartiePhpEstTransactionnelle(): void
    {
        file_put_contents($this->dossier.'/core/0001_donnees.sql', 'CREATE TABLE d (id INT) ENGINE=InnoDB;');
        file_put_contents($this->dossier.'/core/0001_donnees.php', '<?php return static function (\PDO $pdo): void { $pdo->exec("INSERT INTO d VALUES (1)"); throw new \RuntimeException("échec volontaire"); };');

        try {
            $this->migrateur()->appliquer();
            self::fail('Une MigrationException était attendue.');
        } catch (MigrationException $e) {
            self::assertStringContainsString('partie PHP', $e->getMessage());
        }
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM d')->fetchColumn(), 'l\'insertion est annulée');
    }

    public function testRefuseUnNomDeFichierInvalide(): void
    {
        file_put_contents($this->dossier.'/core/sans_numero.sql', 'SELECT 1;');

        $this->expectException(\RuntimeException::class);
        $this->migrateur()->disponibles();
    }
}
