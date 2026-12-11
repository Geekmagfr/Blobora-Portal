<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Git;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;
use Blobora\Modules\Git\Domain\OperationGit;
use Blobora\Modules\Git\Domain\ReponseGit;
use Blobora\Modules\Git\Domain\RequeteGit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequeteGitTest extends TestCase
{
    public function testAccepteLExempleDuContrat(): void
    {
        $requete = RequeteGit::depuisTableau([
            'contract_version' => '1',
            'request_id' => 'req-20261207-0001',
            'operation' => 'repository.inspect',
            'repository_id' => 'blobora-portal',
        ]);

        self::assertSame(OperationGit::InspecterDepot, $requete->operation);
        self::assertSame('blobora-portal', $requete->depot);
    }

    public function testRequeteDuPortailValide(): void
    {
        $requete = RequeteGit::nouvelle(OperationGit::ListerHistorique, 'portail', 5);

        self::assertMatchesRegularExpression('/^portal-[0-9a-f]{16}$/', $requete->identifiant);
        self::assertSame(5, $requete->limite);
    }

    /** @return iterable<string, array{array<string, mixed>, CodeErreurGit}> */
    public static function requetesRefusees(): iterable
    {
        $base = ['contract_version' => '1', 'request_id' => 'r1', 'operation' => 'repository.inspect', 'repository_id' => 'portail'];

        yield 'champ supplémentaire (chemin)' => [$base + ['path' => '/etc'], CodeErreurGit::RequeteInvalide];
        yield 'champ supplémentaire (options)' => [$base + ['args' => ['--exec']], CodeErreurGit::RequeteInvalide];
        yield 'version inconnue' => [['contract_version' => '2'] + $base, CodeErreurGit::VersionContratNonPriseEnCharge];
        yield 'version numérique' => [['contract_version' => 1] + $base, CodeErreurGit::RequeteInvalide];
        yield 'opération inconnue' => [['operation' => 'repository.exec'] + $base, CodeErreurGit::OperationNonPriseEnCharge];
        yield 'identifiant de requête hostile' => [['request_id' => 'a b;rm'] + $base, CodeErreurGit::RequeteInvalide];
        yield 'dépôt manquant' => [array_diff_key($base, ['repository_id' => true]), CodeErreurGit::RequeteInvalide];
        yield 'dépôt en chemin' => [['repository_id' => '../portail'] + $base, CodeErreurGit::RequeteInvalide];
        yield 'dépôt absolu' => [['repository_id' => '/srv/git'] + $base, CodeErreurGit::RequeteInvalide];
        yield 'limite hors bornes' => [$base + ['limit' => 101], CodeErreurGit::RequeteInvalide];
        yield 'limite texte' => [$base + ['limit' => '5'], CodeErreurGit::RequeteInvalide];
    }

    /** @param array<string, mixed> $donnees */
    #[DataProvider('requetesRefusees')]
    public function testRefuseLesRequetesNonConformes(array $donnees, CodeErreurGit $attendu): void
    {
        try {
            RequeteGit::depuisTableau($donnees);
            self::fail('La requête aurait dû être refusée.');
        } catch (ErreurGit $erreur) {
            self::assertSame($attendu, $erreur->codeErreur());
        }
    }

    public function testLaReponseRespecteLEnveloppeDuContrat(): void
    {
        $requete = RequeteGit::nouvelle(OperationGit::InspecterDepot, 'portail');
        $succes = ReponseGit::succes($requete, ['worktree' => 'clean'], 12)->versTableau();
        $echec = ReponseGit::echec('r1', 'repository.inspect', 'portail', new ErreurGit(CodeErreurGit::DelaiDepasse), 3)->versTableau();

        $champs = ['contract_version', 'request_id', 'operation', 'repository_id', 'status', 'result', 'error', 'duration_ms'];
        self::assertSame($champs, array_keys($succes));
        self::assertSame($champs, array_keys($echec));
        self::assertSame('1', $succes['contract_version']);
        self::assertSame('success', $succes['status']);
        self::assertNull($succes['error']);
        self::assertSame('error', $echec['status']);
        self::assertSame(['code' => 'OPERATION_TIMEOUT', 'message' => CodeErreurGit::DelaiDepasse->message(), 'retryable' => true], $echec['error']);
    }

    public function testChaqueCodeErreurRespecteLeMotifDuContrat(): void
    {
        foreach (CodeErreurGit::cases() as $code) {
            self::assertMatchesRegularExpression('/^[A-Z][A-Z0-9_]+$/', $code->value);
            self::assertLessThanOrEqual(500, mb_strlen($code->message()));
            self::assertStringNotContainsString('/', $code->message());
        }
    }
}
