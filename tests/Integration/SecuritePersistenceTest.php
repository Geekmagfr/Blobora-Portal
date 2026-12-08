<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Modules\Securite\Infrastructure\AnalyseDepot;
use Blobora\Modules\Securite\Infrastructure\ComposantDepot;
use Blobora\Modules\Securite\Infrastructure\ConsommateurDepot;
use Blobora\Modules\Securite\Infrastructure\CreditPublicDepot;
use Blobora\Modules\Securite\Infrastructure\JetonDepot;
use Blobora\Modules\Securite\Infrastructure\ProjetDepot;
use Blobora\Modules\Securite\Infrastructure\RelationDepot;
use Blobora\Tests\Support\BaseDeTest;
use PHPUnit\Framework\TestCase;

final class SecuritePersistenceTest extends TestCase
{
    private \PDO $pdo;

    private Connexion $connexion;

    protected function setUp(): void
    {
        $this->pdo = BaseDeTest::pdoOuIgnorer($this);
        BaseDeTest::vider($this->pdo);
        $this->connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        (new Migrateur($this->connexion, ['securite' => dirname(__DIR__, 2).'/src/Modules/Securite/migrations']))->appliquer();
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            BaseDeTest::vider($this->pdo);
        }
    }

    public function testLaMigrationCreeLesSeptTablesDuModule(): void
    {
        $tables = $this->pdo->query(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'securite_%' ORDER BY table_name",
        )->fetchAll(\PDO::FETCH_COLUMN);

        self::assertSame([
            'securite_analyses',
            'securite_consommateurs',
            'securite_credits_publics',
            'securite_jetons',
            'securite_projets',
            'securite_sbom_composants',
            'securite_sbom_relations',
        ], $tables);
    }

    public function testLesDepotsPreserventLeProjetLeJetonEtLaCleDIdempotence(): void
    {
        $projets = new ProjetDepot($this->connexion);
        $projetId = $projets->creer('blobora-portal', 'Blobora Portal', 'https://github.com/Geekmagfr/Blobora-Portal', ['refs/heads/main'], ['sbom'], ['sbom' => 7]);
        self::assertSame('blobora-portal', $projets->parSlug('blobora-portal')['slug']);

        $jetons = new JetonDepot($this->connexion);
        $jetonId = $jetons->creer($projetId, 'public-id-01', hash('sha256', 'secret-test'), 'CI', ['sbom'], ['refs/heads/main']);
        self::assertSame($jetonId, (int) $jetons->parIdentifiantPublic('public-id-01')['id']);
        self::assertNotSame('secret-test', $jetons->parIdentifiantPublic('public-id-01')['empreinte_sha256']);
        self::assertTrue($jetons->revoquer($jetonId));
        self::assertFalse($jetons->revoquer($jetonId));
    }

    public function testLesObservationsEtCreditsRestentDistinctsEtLaPublicationEstApprouvee(): void
    {
        $projetId = (new ProjetDepot($this->connexion))->creer('blobora-portal', 'Blobora Portal', 'https://github.com/Geekmagfr/Blobora-Portal', ['refs/heads/main'], ['sbom'], []);
        $analyses = new AnalyseDepot($this->connexion);
        $analyseId = $analyses->creer(
            $projetId,
            '018f5c2e-7a11-7c31-a95e-4e31b6d38b21',
            'sbom',
            'https://github.com/Geekmagfr/Blobora-Portal',
            'refs/heads/main',
            str_repeat('a', 40),
            null,
            'blobora-sbom-adapter',
            '0.1.0',
            'cyclonedx-json',
            '1.6',
            new \DateTimeImmutable('2026-12-08T12:00:00Z'),
            str_repeat('b', 64),
            ['production-dependencies'],
            ['development-dependencies'],
            'complete',
        );

        self::assertSame($analyseId, (int) $analyses->parCleIdempotence($projetId, '018f5c2e-7a11-7c31-a95e-4e31b6d38b21', 'blobora-sbom-adapter')['id']);

        $composants = new ComposantDepot($this->connexion);
        $composantId = $composants->ajouter($analyseId, ['bom_ref' => 'pkg:generic/example@1.0', 'nom' => 'example', 'type' => 'library']);
        self::assertCount(1, $composants->parAnalyse($analyseId));

        (new RelationDepot($this->connexion))->ajouter($analyseId, $composantId, null, 'unresolved-ref', 'dependsOn');
        (new ConsommateurDepot($this->connexion))->lier($analyseId, $composantId, 'core', 'declared', ['manifest' => 'composer.lock']);

        $credits = new CreditPublicDepot($this->connexion);
        $creditId = $credits->creer('pkg:generic/example@1.0', null, 'Example', 'Example authors', 'MIT', 'https://example.invalid', 'Utilisé pour les tests');
        self::assertSame([], $credits->publics());
        self::assertTrue($credits->definirPublication($creditId, true, 1, 42));
        self::assertCount(1, $credits->publics());
    }

    public function testUnSecretEnClairNePeutPasEtreEnregistreCommeEmpreinte(): void
    {
        $projetId = (new ProjetDepot($this->connexion))->creer('blobora-portal', 'Blobora Portal', 'https://github.com/Geekmagfr/Blobora-Portal', [], ['sbom'], []);

        $this->expectException(\InvalidArgumentException::class);
        (new JetonDepot($this->connexion))->creer($projetId, 'public-id-02', 'secret-en-clair', 'CI', ['sbom']);
    }
}
