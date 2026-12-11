<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Git;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;
use Blobora\Modules\Git\Infrastructure\ExecuteurGit;
use Blobora\Modules\Git\Infrastructure\ExecuteurProcessus;
use PHPUnit\Framework\TestCase;

/**
 * Bornes de l'exécuteur, vérifiées avec des programmes système simples
 * (sleep, yes, env, cat) plutôt qu'avec Git.
 */
final class ExecuteurProcessusTest extends TestCase
{
    public function testArreteUnProcessusQuiDepasseLeDelai(): void
    {
        $debut = microtime(true);
        try {
            (new ExecuteurProcessus(1, 1024, 1024))->executer([self::programme('sleep'), '5'], sys_get_temp_dir(), []);
            self::fail('Le délai aurait dû être dépassé.');
        } catch (ErreurGit $erreur) {
            self::assertSame(CodeErreurGit::DelaiDepasse, $erreur->codeErreur());
            self::assertTrue($erreur->codeErreur()->reessayable());
        }
        self::assertLessThan(3.0, microtime(true) - $debut, 'Le processus doit être tué, pas attendu.');
    }

    public function testArreteUnProcessusQuiFermeSesSortiesSansSeTerminer(): void
    {
        $debut = microtime(true);
        try {
            // Le shell ferme sa sortie et ses erreurs, puis attend : plus rien à lire, mais pas fini.
            (new ExecuteurProcessus(1, 1024, 1024))->executer([self::programme('sh'), '-c', 'exec >&- 2>&-; sleep 5'], sys_get_temp_dir(), []);
            self::fail('Le délai aurait dû être dépassé.');
        } catch (ErreurGit $erreur) {
            self::assertSame(CodeErreurGit::DelaiDepasse, $erreur->codeErreur());
        }
        self::assertLessThan(3.0, microtime(true) - $debut, 'Le processus doit être tué, pas attendu.');
    }

    public function testRendLeCodeDeSortieDuProcessus(): void
    {
        $resultat = (new ExecuteurProcessus(2, 1024, 1024))->executer([self::programme('sh'), '-c', 'echo fin; exit 3'], sys_get_temp_dir(), []);

        self::assertSame(3, $resultat->codeSortie);
        self::assertSame("fin\n", $resultat->sortie);
    }

    public function testArreteUnProcessusDontLaSortieDepasseLePlafond(): void
    {
        try {
            (new ExecuteurProcessus(5, 4096, 1024))->executer([self::programme('yes')], sys_get_temp_dir(), []);
            self::fail('Le plafond de sortie aurait dû être dépassé.');
        } catch (ErreurGit $erreur) {
            self::assertSame(CodeErreurGit::SortieTropVolumineuse, $erreur->codeErreur());
            self::assertSame(['stream' => 'stdout'], $erreur->details());
        }
    }

    public function testEntreeStandardFermee(): void
    {
        // cat attendrait indéfiniment si l'entrée standard restait ouverte.
        $resultat = (new ExecuteurProcessus(2, 1024, 1024))->executer([self::programme('cat')], sys_get_temp_dir(), []);

        self::assertTrue($resultat->reussi());
        self::assertSame('', $resultat->sortie);
    }

    public function testArgumentsTransmisSansShell(): void
    {
        $hostile = '$(touch /tmp/blobora-git-pirate); `id`; | cat > /dev/null && echo';
        $resultat = (new ExecuteurProcessus(2, 1024, 1024))->executer([self::programme('echo'), $hostile], sys_get_temp_dir(), []);

        self::assertSame($hostile."\n", $resultat->sortie);
        self::assertFileDoesNotExist('/tmp/blobora-git-pirate');
    }

    public function testEnvironnementDeGitReconstruitSansHeritage(): void
    {
        putenv('BLOBORA_SECRET_TEST=fuite');
        putenv('GIT_DIR=/tmp/ailleurs');
        try {
            $resultat = (new ExecuteurProcessus(2, 65536, 1024))->executer(
                [self::programme('env')],
                sys_get_temp_dir(),
                ExecuteurGit::environnement('/srv/git/portail'),
            );
        } finally {
            putenv('BLOBORA_SECRET_TEST');
            putenv('GIT_DIR');
        }

        $variables = [];
        foreach (explode("\n", trim($resultat->sortie)) as $ligne) {
            [$nom, $valeur] = explode('=', $ligne, 2);
            $variables[$nom] = $valeur;
        }
        self::assertArrayNotHasKey('BLOBORA_SECRET_TEST', $variables);
        self::assertArrayNotHasKey('GIT_DIR', $variables);
        self::assertSame('0', $variables['GIT_TERMINAL_PROMPT']);
        self::assertSame('1', $variables['GIT_CONFIG_NOSYSTEM']);
        self::assertSame('/dev/null', $variables['GIT_CONFIG_GLOBAL']);
        self::assertSame('/srv/git', $variables['GIT_CEILING_DIRECTORIES']);
    }

    public function testRefuseUnBinaireRelatifOuAbsent(): void
    {
        foreach (['git', '/nexiste/pas/git'] as $binaire) {
            try {
                (new ExecuteurProcessus(1, 1024, 1024))->executer([$binaire, '--version'], sys_get_temp_dir(), []);
                self::fail('Le binaire aurait dû être refusé.');
            } catch (ErreurGit $erreur) {
                self::assertSame(CodeErreurGit::GitIndisponible, $erreur->codeErreur());
            }
        }
    }

    private static function programme(string $nom): string
    {
        foreach (['/bin/', '/usr/bin/'] as $dossier) {
            if (is_executable($dossier.$nom)) {
                return $dossier.$nom;
            }
        }
        self::markTestSkipped($nom.' est introuvable sur ce système.');
    }
}
