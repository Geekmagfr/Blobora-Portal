<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Infrastructure\Catalogue;

use Blobora\Core\Infrastructure\Archive\ExtracteurArchive;
use Blobora\Core\Infrastructure\Catalogue\GenerateurCatalogue;
use Blobora\Core\Infrastructure\Catalogue\PublicationArchives;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/** Publication sur le poste du mainteneur (docs/specifications/mises-a-jour.md §4.3, §4.5). */
#[RequiresPhpExtension('zip')]
#[RequiresPhpExtension('sodium')]
final class PublicationArchivesTest extends TestCase
{
    private const PHRASE = 'phrase de test assez longue';

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/publication-'.bin2hex(random_bytes(4));
        mkdir($this->dossier, 0o777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dossier));
    }

    private function module(string $nom, string $id, string $version, string $noyau): string
    {
        $chemin = $this->dossier.'/'.GenerateurCatalogue::archiveModule($id, $version);
        $zip = new \ZipArchive();
        $zip->open($chemin, \ZipArchive::CREATE);
        $zip->addFromString($nom.'/module.json', (string) json_encode(['id' => $id, 'version' => $version, 'noyau' => $noyau]));
        $zip->addFromString($nom.'/Module.php', '<?php');
        $zip->close();

        return $chemin;
    }

    /** @param array<string, array<string, mixed>> $composants */
    private static function catalogue(array $composants): string
    {
        return GenerateurCatalogue::encoder(['format' => 1, 'sequence' => 202601010000, 'publie_le' => '2026-01-01T00:00:00Z', 'expire_le' => '2026-01-31T00:00:00Z', 'composants' => $composants]);
    }

    public function testSigneLArchiveEtCompleteLeCatalogue(): void
    {
        $cle = SignatureCatalogue::generer(self::PHRASE);
        $archive = $this->module('Stock', 'stock', '1.10.0', '>=1.18 <2');
        $publication = new PublicationArchives();

        $info = $publication->signerArchive($archive, $cle['fichier'], self::PHRASE);
        self::assertSame(['stock', '1.10.0'], [$info['id'], $info['version']]);
        self::assertSame(hash_file('sha256', $archive), $info['sha256']);

        // L'archive porte maintenant un signature.json valide, par la clé du projet.
        mkdir($this->dossier.'/x');
        $racine = (new ExtracteurArchive())->extraire($archive, $this->dossier.'/x');
        $verification = SignatureModule::verifier($racine, 'stock', '1.10.0');
        self::assertSame('valide', $verification['etat']);
        self::assertSame($cle['cle_publique'], $verification['cle_publique']);

        $catalogue = $publication->completerCatalogue(self::catalogue([
            'core' => ['version' => '1.18.0', 'archive' => 'https://exemple.org/v1.18.0/blobora-1.18.0.zip'],
            'stock' => ['version' => '1.10.0', 'noyau' => '>=1.18 <2', 'archive' => 'https://exemple.org/v1.18.0/blobora-stock-1.10.0.zip'],
        ]), ['blobora-stock-1.10.0.zip' => $info, 'blobora-1.18.0.zip' => ['id' => 'core', 'version' => '1.18.0', 'sha256' => str_repeat('b', 64), 'taille' => 9]], new \DateTimeImmutable('2026-12-05 10:00', new \DateTimeZone('UTC')));
        $donnees = json_decode($catalogue, true);
        self::assertSame($info['sha256'], $donnees['composants']['stock']['sha256']);
        self::assertSame($info['taille'], $donnees['composants']['stock']['taille']);
        self::assertSame(202612051000, $donnees['sequence'], 'dates renouvelées');
    }

    public function testRefuseUnModuleIncompatibleOuUneArchiveAbsente(): void
    {
        $info = ['id' => 'stock', 'version' => '1.10.0', 'sha256' => 'x', 'taille' => 1];
        try {
            (new PublicationArchives())->completerCatalogue(self::catalogue([
                'core' => ['version' => '2.0.0'],
                'stock' => ['version' => '1.10.0', 'noyau' => '>=1.18 <2', 'archive' => 'https://exemple.org/blobora-stock-1.10.0.zip'],
                'caisse' => ['version' => '1.7.0', 'noyau' => '*', 'archive' => 'https://exemple.org/blobora-caisse-1.7.0.zip'],
            ]), ['blobora-stock-1.10.0.zip' => $info], new \DateTimeImmutable());
            self::fail('publication acceptée');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('stock 1.10.0 demande le portail >=1.18 <2', $e->getMessage());
            self::assertStringContainsString('caisse : archive blobora-caisse-1.7.0.zip absente', $e->getMessage());
        }
    }

    public function testLeRenouvellementGardeLesArchivesEtAugmenteLaSequence(): void
    {
        $avant = self::catalogue(['core' => ['version' => '1.18.0', 'archive' => 'https://exemple.org/a.zip', 'sha256' => 'abc', 'taille' => 3]]);
        $apres = json_decode(GenerateurCatalogue::renouveler($avant, new \DateTimeImmutable('2025-01-01', new \DateTimeZone('UTC'))), true);
        self::assertSame(202601010001, $apres['sequence'], 'jamais plus petite que la précédente');
        self::assertSame('abc', $apres['composants']['core']['sha256']);
        self::assertSame('2025-01-31T00:00:00Z', $apres['expire_le']);
    }
}
