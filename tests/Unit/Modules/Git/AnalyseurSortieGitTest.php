<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Git;

use Blobora\Modules\Git\Domain\AnalyseurSortieGit;
use Blobora\Modules\Git\Domain\TexteGit;
use PHPUnit\Framework\TestCase;

final class AnalyseurSortieGitTest extends TestCase
{
    private const OID = '0123456789abcdef0123456789abcdef01234567';

    public function testStatutPropreAvecAmont(): void
    {
        $sortie = '# branch.oid '.self::OID."\0# branch.head main\0# branch.upstream origin/main\0# branch.ab +1 -2\0";

        $statut = AnalyseurSortieGit::statut($sortie);

        self::assertSame('main', $statut['branch']);
        self::assertSame(self::OID, $statut['head']);
        self::assertSame('origin/main', $statut['upstream']);
        self::assertSame(1, $statut['ahead']);
        self::assertSame(2, $statut['behind']);
        self::assertSame('clean', $statut['worktree']);
        self::assertFalse($statut['detached']);
    }

    public function testStatutCompteLesModificationsEtSauteLeCheminDOrigineDUnRenommage(): void
    {
        $sortie = "# branch.oid (initial)\0# branch.head (detached)\0"
            ."1 M. N... 100644 100644 100644 aaa bbb indexe.txt\0"
            ."1 .M N... 100644 100644 100644 aaa bbb modifie.txt\0"
            ."2 R. N... 100644 100644 100644 aaa bbb R100 nouveau.txt\0? piege.txt\0"
            ."u UU N... 100644 100644 100644 100644 aaa bbb ccc conflit.txt\0"
            ."? libre.txt\0";

        $statut = AnalyseurSortieGit::statut($sortie);

        self::assertNull($statut['head']);
        self::assertTrue($statut['detached']);
        self::assertNull($statut['branch']);
        self::assertNull($statut['upstream']);
        self::assertSame(['staged' => 2, 'unstaged' => 1, 'untracked' => 1, 'conflicted' => 1], $statut['changes']);
        self::assertSame('dirty', $statut['worktree']);
    }

    public function testBranchesBorneesAvecAmontEtBrancheCourante(): void
    {
        $sortie = 'refs/heads/main'."\0".self::OID."\0refs/remotes/origin/main\0*\n"
            .'refs/heads/locale'."\0".self::OID."\0refs/heads/main\0 \n"
            .'refs/heads/troisieme'."\0".self::OID."\0\0 \n";

        $resultat = AnalyseurSortieGit::branches($sortie, 2);

        self::assertTrue($resultat['truncated']);
        self::assertSame([
            ['name' => 'main', 'head' => self::OID, 'upstream' => 'origin/main', 'current' => true],
            ['name' => 'locale', 'head' => self::OID, 'upstream' => 'main', 'current' => false],
        ], $resultat['branches']);
    }

    public function testHistoriqueBorneEtDonneesHostilesNettoyees(): void
    {
        $commit = static fn (string $sujet): string => self::OID."\0Auteur\x1b[31m\0".'2026-12-11T10:00:00+01:00'."\0".$sujet."\0\n";
        $sortie = $commit('<script>alert(1)</script>').$commit("Octets \xff invalides").$commit('troisième');

        $resultat = AnalyseurSortieGit::historique($sortie, 2);

        self::assertTrue($resultat['has_more']);
        self::assertCount(2, $resultat['commits']);
        self::assertSame('<script>alert(1)</script>', $resultat['commits'][0]['subject'], 'Le texte reste une donnée ; l’échappement est fait au rendu.');
        self::assertSame('Auteur[31m', $resultat['commits'][0]['author']);
        self::assertSame(substr(self::OID, 0, 12), $resultat['commits'][0]['short_hash']);
        self::assertTrue(mb_check_encoding($resultat['commits'][1]['subject'], 'UTF-8'));
    }

    public function testDifferencesBinairesTotauxEtTroncature(): void
    {
        $sortie = "3\t1\tsrc/a.php\x00-\t-\timage.png\x0010\t0\tchemin\tavec\ttabulations\x00";

        $resultat = AnalyseurSortieGit::differences($sortie, 2);

        self::assertTrue($resultat['truncated']);
        self::assertSame(['files' => 3, 'added' => 13, 'deleted' => 1], $resultat['totals']);
        self::assertSame(['path' => 'image.png', 'added' => null, 'deleted' => null, 'binary' => true], $resultat['files'][1]);
    }

    public function testTexteBorneEtSansCaracteresDeControle(): void
    {
        self::assertSame('abc', TexteGit::nettoyer("a\nb\rc", 10));
        self::assertSame('ab', TexteGit::nettoyer('abcdef', 2));
        self::assertNull(TexteGit::empreinte('pas-une-empreinte'));
    }
}
