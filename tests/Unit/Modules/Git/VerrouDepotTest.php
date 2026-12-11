<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Git;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;
use Blobora\Modules\Git\Infrastructure\VerrouDepot;
use PHPUnit\Framework\TestCase;

/** GIT-01C — verrou applicatif par dépôt (spécification §5). */
final class VerrouDepotTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/blobora-verrous-'.bin2hex(random_bytes(6)).'/verrous';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier.'/*') ?: [] as $fichier) {
            unlink($fichier);
        }
        @rmdir($this->dossier);
        @rmdir(\dirname($this->dossier));
    }

    /** Deux verrous indépendants : chacun ouvre son propre descripteur, comme deux requêtes. */
    private function verrou(int $attenteMs = 100): VerrouDepot
    {
        return new VerrouDepot($this->dossier, $attenteMs);
    }

    public function testDesLecturesSimultaneesNeSAttendentPas(): void
    {
        $resultat = $this->verrou()->enLecture('portail', fn (): string => $this->verrou()->enLecture('portail', static fn (): string => 'deux lectures'));

        self::assertSame('deux lectures', $resultat);
        self::assertFileExists($this->dossier.'/portail.lock');
        self::assertSame(0o700, fileperms($this->dossier) & 0o777, 'dossier des verrous réservé au compte PHP');
    }

    public function testUneEcritureEnCoursBloqueLesLecturesAuDelaDuDelai(): void
    {
        $erreur = null;
        $debut = hrtime(true);
        $this->verrou()->enEcriture('portail', function () use (&$erreur): void {
            try {
                $this->verrou(150)->enLecture('portail', static fn (): bool => true);
            } catch (ErreurGit $e) {
                $erreur = $e;
            }
        });

        self::assertInstanceOf(ErreurGit::class, $erreur);
        self::assertSame(CodeErreurGit::DelaiDepasse, $erreur->codeErreur());
        self::assertSame(['reason' => 'repository_locked'], $erreur->details());
        self::assertTrue($erreur->codeErreur()->reessayable());
        self::assertGreaterThanOrEqual(150, (hrtime(true) - $debut) / 1_000_000, 'la lecture a attendu le délai avant de renoncer');
    }

    public function testUneLectureEnCoursBloqueLEcriture(): void
    {
        $this->expectExceptionObject(new ErreurGit(CodeErreurGit::DelaiDepasse));
        $this->verrou()->enLecture('portail', fn (): mixed => $this->verrou(50)->enEcriture('portail', static fn (): bool => true));
    }

    public function testLeVerrouEstLibereApresUneErreur(): void
    {
        try {
            $this->verrou()->enEcriture('portail', static function (): never {
                throw new \RuntimeException('échec du travail');
            });
        } catch (\RuntimeException) {
        }

        self::assertTrue($this->verrou(50)->enEcriture('portail', static fn (): bool => true), 'le verrou n’est pas resté posé');
    }

    public function testLesDepotsSontVerrouillesSeparement(): void
    {
        $resultat = $this->verrou()->enEcriture('portail', fn (): string => $this->verrou(50)->enEcriture('local-manager', static fn (): string => 'indépendants'));

        self::assertSame('indépendants', $resultat);
    }

    public function testUnIdentifiantQuiNeFeraitPasUnNomDeFichierSurEstRefuse(): void
    {
        foreach (['../portail', 'a/b', '', '.cache', 'a..b'] as $depot) {
            try {
                $this->verrou()->enLecture($depot, static fn (): bool => true);
                self::fail('identifiant accepté : '.$depot);
            } catch (ErreurGit $e) {
                self::assertSame(CodeErreurGit::RequeteInvalide, $e->codeErreur());
            }
        }
        self::assertDirectoryDoesNotExist($this->dossier, 'aucun fichier créé pour un identifiant refusé');
    }
}
