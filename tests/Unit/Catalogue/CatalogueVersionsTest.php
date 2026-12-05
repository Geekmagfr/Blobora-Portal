<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Catalogue;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Infrastructure\Catalogue\GenerateurCatalogue;
use PHPUnit\Framework\TestCase;

/** Phase 47 — lecture du catalogue des versions : format, péremption, anti-rejeu (modules.md §8). */
final class CatalogueVersionsTest extends TestCase
{
    private function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-10T12:00:00Z');
    }

    /** @param array<string, mixed> $modif */
    private function json(array $modif = []): string
    {
        return (string) json_encode($modif + [
            'format' => 1,
            'sequence' => 202612051030,
            'publie_le' => '2026-12-05T10:30:00Z',
            'expire_le' => '2027-01-04T10:30:00Z',
            'composants' => [
                'core' => ['version' => '1.17.0', 'date' => '2026-12-05', 'nouveautes' => "Versions   disponibles.\n"],
                'stock' => ['version' => '1.10.0', 'noyau' => '>=1.17 <2', 'nouveautes' => 'Inventaire.', 'archive' => 'https://exemple.org/stock.zip'],
            ],
        ]);
    }

    private function refus(string $json, ?int $derniere = null): string
    {
        try {
            CatalogueVersions::lire($json, $this->maintenant(), $derniere);
        } catch (CatalogueRefuse $e) {
            return $e->raison;
        }

        return 'accepte';
    }

    public function testCatalogueValable(): void
    {
        $c = CatalogueVersions::lire($this->json(), $this->maintenant(), 202612051030);
        self::assertSame(202612051030, $c->sequence, 'même séquence : relu chaque jour sans refus');
        self::assertSame('Versions disponibles.', $c->composants['core']['nouveautes']);
        self::assertSame('>=1.17 <2', $c->composants['stock']['noyau']);
        self::assertNull($c->composants['core']['noyau']);
    }

    public function testRefus(): void
    {
        self::assertSame(CatalogueRefuse::EXPIRE, $this->refus($this->json(['expire_le' => '2026-12-09T00:00:00Z'])));
        self::assertSame(CatalogueRefuse::REJEU, $this->refus($this->json(), 202612060000), 'ancien catalogue resservi');
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus('pas du JSON'));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['format' => 2])));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['sequence' => '12'])));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['composants' => ['Stock!' => ['version' => '1.0.0']]])));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['composants' => ['stock' => ['version' => 'v2']]])));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['composants' => ['stock' => ['version' => '1.0.0', 'archive' => 'http://non-chiffre.org/a.zip']]])));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['composants' => ['stock' => ['version' => '1.0.0', 'noyau' => 'n\'importe quoi']]])));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['composants' => ['stock' => ['version' => '1.0.0', 'sha256' => 'pas-une-empreinte']]])));
        self::assertSame(CatalogueRefuse::FORMAT, $this->refus($this->json(['composants' => ['stock' => ['version' => '1.0.0', 'taille' => -1]]])));
    }

    public function testChampsDInstallation(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-05T10:30:00Z');
        $c = CatalogueVersions::lire($this->json(['composants' => [
            'core' => ['version' => '1.18.0', 'archive' => 'https://exemple.org/blobora-1.18.0.zip', 'sha256' => str_repeat('a', 64), 'taille' => 1234],
            'stock' => ['version' => '1.10.0', 'officiel' => true, 'nom' => 'Stock', 'archive' => 'https://exemple.org/blobora-stock-1.10.0.zip'],
        ]]), $maintenant, null);
        self::assertTrue($c->installable('core'));
        self::assertFalse($c->installable('stock'), 'sans empreinte, annoncé mais pas installable');
        self::assertFalse($c->installable('caisse'));
        self::assertTrue($c->composants['stock']['officiel']);
        self::assertSame('Stock', $c->composants['stock']['nom']);
    }

    public function testLeCatalogueGenereParLeDepotEstLisible(): void
    {
        $racine = \dirname(__DIR__, 3);
        $maintenant = new \DateTimeImmutable('2026-12-05T10:30:00Z');
        $json = GenerateurCatalogue::generer($racine, $maintenant, 'Essai.');
        self::assertStringNotContainsString('sha256', $json, 'sans dossier d\'archives, rien d\'installable');
        $c = CatalogueVersions::lire($json, $maintenant->modify('+29 days'), null);
        self::assertSame(202612051030, $c->sequence);
        self::assertSame('Essai.', $c->composants['core']['nouveautes']);
        foreach (glob($racine.'/src/Modules/*/module.json') ?: [] as $fichier) {
            $manifeste = json_decode((string) file_get_contents($fichier), true);
            if (false === ($manifeste['distribue'] ?? true)) {
                self::assertArrayNotHasKey($manifeste['id'], $c->composants, 'module non distribué : jamais au catalogue');
                continue;
            }
            self::assertSame($manifeste['version'], $c->composants[$manifeste['id']]['version']);
        }
        $this->expectExceptionObject(new CatalogueRefuse(CatalogueRefuse::EXPIRE));
        CatalogueVersions::lire($json, $maintenant->modify('+31 days'), null);
    }

    public function testLeCatalogueGenereAvecLesArchivesEstInstallable(): void
    {
        $racine = \dirname(__DIR__, 3);
        $archives = sys_get_temp_dir().'/archives-'.bin2hex(random_bytes(4));
        mkdir($archives);
        $noyau = json_decode((string) file_get_contents($racine.'/src/Core/noyau.json'), true);
        $stock = json_decode((string) file_get_contents($racine.'/src/Modules/Stock/module.json'), true);
        file_put_contents($archives.'/'.GenerateurCatalogue::archiveNoyau($noyau['version']), 'noyau');
        file_put_contents($archives.'/'.GenerateurCatalogue::archiveModule('stock', $stock['version']), 'stock');
        $maintenant = new \DateTimeImmutable('2026-12-05T10:30:00Z');
        $c = CatalogueVersions::lire(GenerateurCatalogue::generer($racine, $maintenant, null, $archives, 'stock-v'.$stock['version']), $maintenant, null);
        exec('rm -rf '.escapeshellarg($archives));

        self::assertTrue($c->installable('core'));
        self::assertTrue($c->installable('stock'));
        self::assertFalse($c->installable('caisse'), 'archive absente du dossier');
        self::assertSame(hash('sha256', 'stock'), $c->composants['stock']['sha256']);
        self::assertStringEndsWith('/releases/download/stock-v'.$stock['version'].'/blobora-stock-'.$stock['version'].'.zip', (string) $c->composants['stock']['archive']);
        self::assertTrue($c->composants['stock']['officiel']);
        self::assertSame('Stock', $c->composants['stock']['nom'], 'nom lisible, tiré des traductions du module');
        self::assertFalse($c->composants['core']['officiel']);
    }
}
