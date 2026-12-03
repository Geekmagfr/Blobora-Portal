<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Infrastructure\Archive;

use Blobora\Core\Infrastructure\Archive\ArchiveRefusee;
use Blobora\Core\Infrastructure\Archive\ExtracteurArchive;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/** Garde-fous sur les archives (docs/specifications/mises-a-jour.md §12.3). */
#[RequiresPhpExtension('zip')]
final class ExtracteurArchiveTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/extracteur-'.bin2hex(random_bytes(4));
        mkdir($this->dossier.'/sortie', 0o777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dossier));
    }

    /** @param array<string, string> $entrees */
    private function archive(array $entrees, ?\Closure $apres = null): string
    {
        $chemin = $this->dossier.'/a.zip';
        $zip = new \ZipArchive();
        $zip->open($chemin, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($entrees as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        if (null !== $apres) {
            $apres($zip);
        }
        $zip->close();

        return $chemin;
    }

    public function testExtraitUneArchiveSaine(): void
    {
        $archive = $this->archive(['Stock/module.json' => '{}', 'Stock/src/A.php' => '<?php']);
        $extracteur = new ExtracteurArchive();
        self::assertSame('Stock', $extracteur->controler($archive));
        $racine = $extracteur->extraire($archive, $this->dossier.'/sortie');
        self::assertSame($this->dossier.'/sortie/Stock', $racine);
        self::assertSame('<?php', file_get_contents($racine.'/src/A.php'));
    }

    /** @return iterable<string, array{0: array<string, string>, 1: string}> */
    public static function archivesPiegees(): iterable
    {
        yield 'remontée' => [['Stock/../../evil.php' => 'x'], 'Chemin refusé'];
        yield 'chemin absolu' => [['/etc/evil' => 'x'], 'Chemin refusé'];
        yield 'antislash' => [['Stock\\..\\evil.php' => 'x'], 'Chemin refusé'];
        yield 'deux racines' => [['Stock/a' => 'x', 'Caisse/b' => 'y'], 'un seul dossier racine'];
        yield 'fichier à la racine' => [['evil.php' => 'x'], 'hors du dossier racine'];
    }

    /** @param array<string, string> $entrees */
    #[DataProvider('archivesPiegees')]
    public function testRefuseUneArchivePiegee(array $entrees, string $raison): void
    {
        $archive = $this->archive($entrees);
        $this->expectException(ArchiveRefusee::class);
        $this->expectExceptionMessage($raison);
        (new ExtracteurArchive())->extraire($archive, $this->dossier.'/sortie');
    }

    public function testRienNEstEcritAvantLeControleComplet(): void
    {
        $archive = $this->archive(['Stock/a.php' => 'x', 'Stock/../b.php' => 'y']);
        try {
            (new ExtracteurArchive())->extraire($archive, $this->dossier.'/sortie');
            self::fail('archive acceptée');
        } catch (ArchiveRefusee) {
        }
        self::assertSame(['.', '..'], scandir($this->dossier.'/sortie'));
    }

    public function testRefuseUnLienSymbolique(): void
    {
        $archive = $this->archive(['Stock/lien' => '/etc/passwd'], static function (\ZipArchive $zip): void {
            $zip->setExternalAttributesName('Stock/lien', \ZipArchive::OPSYS_UNIX, 0o120777 << 16);
        });
        $this->expectExceptionMessage('Lien symbolique');
        (new ExtracteurArchive())->controler($archive);
    }

    public function testBorneLaTailleEtLeNombre(): void
    {
        $archive = $this->archive(['Stock/gros' => str_repeat('0', 5000), 'Stock/b' => 'x', 'Stock/c' => 'x']);
        try {
            (new ExtracteurArchive(tailleMax: 1000))->controler($archive);
            self::fail('bombe acceptée');
        } catch (ArchiveRefusee $e) {
            self::assertStringContainsString('décompressée', $e->getMessage());
        }
        $this->expectExceptionMessage('trop de fichiers');
        (new ExtracteurArchive(nombreMax: 2))->controler($archive);
    }

    public function testRefuseUnFichierQuiNEstPasUneArchive(): void
    {
        file_put_contents($this->dossier.'/faux.zip', '<?php echo 1;');
        $this->expectExceptionMessage('pas une archive');
        (new ExtracteurArchive())->controler($this->dossier.'/faux.zip');
    }
}
